<?php

namespace App\Service;

use App\DTO\Subscription\CreateSubscriptionDTO;
use App\DTO\Subscription\UpdateSubscriptionDTO;
use App\DTO\Subscription\CancelSubscriptionDTO;
use App\Entity\Clinician;
use App\Entity\Subscription;
use App\Repository\ClinicianRepository;
use App\Repository\SubscriptionRepository;
use App\Repository\SubscriptionPlanRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class SubscriptionService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SubscriptionRepository $subscriptionRepository,
        private SubscriptionPlanRepository $subscriptionPlanRepository,
        private ClinicianRepository $clinicianRepository,
        private SubscriptionStripeService $stripeService,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Crée un nouvel abonnement
     */
    public function createSubscription(CreateSubscriptionDTO $dto): Subscription
    {
        // Vérifier que la sage-femme existe
        $clinician = $this->clinicianRepository->find($dto->getClinicianId());
        if (!$clinician) {
            throw new NotFoundHttpException('Sage-femme non trouvée');
        }

        // Vérifier que le plan existe et est actif
        $plan = $this->subscriptionPlanRepository->find($dto->getSubscriptionPlanId());
        if (!$plan || !$plan->getIsActive()) {
            throw new NotFoundHttpException('Plan d\'abonnement non trouvé ou inactif');
        }

        // Vérifier qu'il n'y a pas déjà un abonnement actif
        $existingSubscription = $this->subscriptionRepository->findActiveSubscriptionForClinician($clinician);
        if ($existingSubscription) {
            throw new BadRequestHttpException('Cette sage-femme a déjà un abonnement actif');
        }

        $this->entityManager->beginTransaction();


        try {
            // Créer l'abonnement sur Stripe
            $stripeSubscription = $this->stripeService->createSubscription(
                $clinician,
                $plan
            );


            // Créer l'entité Subscription
            $subscription = new Subscription();
            $subscription->setClinician($clinician);
            $subscription->setSubscriptionPlan($plan);
            $subscription->setCurrency($dto->getCurrency());
            $subscription->setStripeSubscriptionId($stripeSubscription->id);
            $subscription->setStripeCustomerId($stripeSubscription->customer);
            $subscription->setPaymentMethod(Subscription::PAYMENT_METHOD_STRIPE);

            // Définir le montant selon le type de plan
            $amount = $plan->getPrice();
            $subscription->setAmount($amount);

            // Définir le statut selon Stripe
            $statusMapping = [
                'active' => Subscription::STATUS_ACTIVE,
                'trialing' => Subscription::STATUS_TRIALING,
                'incomplete' => Subscription::STATUS_INCOMPLETE,
            ];

            $subscription->setStatus($statusMapping[$stripeSubscription->status] ?? Subscription::STATUS_INCOMPLETE);

            // Définir les dates
            if ($stripeSubscription->trial_end) {
                $subscription->setTrialEndDate(
                    (new \DateTime())->setTimestamp($stripeSubscription->trial_end)
                );
            }

            // Calculer la date de fin selon le type d'abonnement
            $endDate = new \DateTime();
            if ($plan->getBillingInterval() === 'year') {
                $endDate->add(new \DateInterval('P1Y'));
            } else {
                $endDate->add(new \DateInterval('P1M'));
            }
            $subscription->setEndDate($endDate);

            $this->entityManager->persist($subscription);
            $this->entityManager->flush();
            $this->entityManager->commit();

            // Déclencher l'événement de création
            //$this->eventDispatcher->dispatch(new SubscriptionCreatedEvent($subscription));

            $this->logger->info('Abonnement créé avec succès', [
                'subscription_id' => $subscription->getId(),
                'clinician_id' => $clinician->getId(),
                'plan_id' => $plan->getId(),
                'stripe_subscription_id' => $stripeSubscription->id,
                'status' => $subscription->getStatus(),
            ]);

            return $subscription;

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $this->entityManager->rollback();
            $this->logger->error('Erreur Stripe lors de la création de l\'abonnement', [
                'clinician_id' => $dto->getClinicianId(),
                'plan_id' => $dto->getSubscriptionPlanId(),
                'error' => $e->getMessage(),
            ]);
            throw new BadRequestHttpException('Erreur lors de la création de l\'abonnement: ' . $e->getMessage());

        } catch (\Exception $e) {
            $this->entityManager->rollback();
            $this->logger->error('Erreur lors de la création de l\'abonnement', [
                'clinician_id' => $dto->getClinicianId(),
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }


    /**
     * Met à jour un abonnement
     */
    public function updateSubscription(int $subscriptionId, UpdateSubscriptionDTO $dto): Subscription
    {
        $subscription = $this->subscriptionRepository->find($subscriptionId);
        if (!$subscription) {
            throw new NotFoundHttpException('Abonnement non trouvé');
        }

        $this->entityManager->beginTransaction();

        try {
            $needsStripeUpdate = false;
            $newPlan = null;

            // Changement de plan
            if ($dto->getSubscriptionPlanId() && $dto->getSubscriptionPlanId() !== $subscription->getSubscriptionPlan()->getId()) {
                $newPlan = $this->subscriptionPlanRepository->find($dto->getSubscriptionPlanId());
                if (!$newPlan || !$newPlan->getIsActive()) {
                    throw new BadRequestHttpException('Plan d\'abonnement non trouvé ou inactif');
                }
                $subscription->setSubscriptionPlan($newPlan);
                $needsStripeUpdate = true;
            }

            // Changement de type de plan
            if ($dto->getSubscriptionPlanId() && $dto->getSubscriptionPlanId() !== $subscription->getSubscriptionPlan()->getId()) {
                $newPlan = $this->subscriptionPlanRepository->find($dto->getSubscriptionPlanId());
                $subscription->setSubscriptionPlan($newPlan);
                // Mettre à jour le montant
                $currentPlan = $newPlan ?? $subscription->getSubscriptionPlan();
                $amount = $currentPlan->getPrice();
                $subscription->setAmount($amount);

                $needsStripeUpdate = true;
            }

            // Changement de statut
            if ($dto->getStatus() && $dto->getStatus() !== $subscription->getStatus()) {
                $subscription->setStatus($dto->getStatus());
            }

            // Mettre à jour sur Stripe si nécessaire
            if ($needsStripeUpdate && $subscription->getStripeSubscriptionId()) {
                $this->stripeService->updateSubscription(
                    $subscription->getStripeSubscriptionId(),
                    $newPlan
                );
            }

            $this->entityManager->flush();
            $this->entityManager->commit();

            $this->logger->info('Abonnement mis à jour avec succès', [
                'subscription_id' => $subscription->getId(),
                'changes' => array_filter([
                    'plan' => $dto->getSubscriptionPlanId(),
                    'status' => $dto->getStatus(),
                    'payment_method' => $dto->getStripePaymentMethodId(),
                ]),
            ]);

            return $subscription;

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $this->entityManager->rollback();
            $this->logger->error('Erreur Stripe lors de la mise à jour de l\'abonnement', [
                'subscription_id' => $subscriptionId,
                'error' => $e->getMessage(),
            ]);
            throw new BadRequestHttpException('Erreur lors de la mise à jour de l\'abonnement: ' . $e->getMessage());

        } catch (\Exception $e) {
            $this->entityManager->rollback();
            $this->logger->error('Erreur lors de la mise à jour de l\'abonnement', [
                'subscription_id' => $subscriptionId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Annule un abonnement
     */
    public function cancelSubscription(int $subscriptionId, CancelSubscriptionDTO $dto): Subscription
    {
        $subscription = $this->subscriptionRepository->find($subscriptionId);
        if (!$subscription) {
            throw new NotFoundHttpException('Abonnement non trouvé');
        }

        if ($subscription->getStatus() === Subscription::STATUS_CANCELED) {
            throw new BadRequestHttpException('L\'abonnement est déjà annulé');
        }

        $this->entityManager->beginTransaction();


        try {
            $immediately = $dto->getCancelType() === 'immediately';

            // Annuler sur Stripe
            if ($subscription->getStripeSubscriptionId()) {
                $stripeSubscription = $this->stripeService->cancelSubscription(
                    $subscription->getStripeSubscriptionId(),
                    $immediately,
                    $dto->getCancelReason()
                );


                // Traiter un remboursement si demandé et annulation immédiate
                if ($dto->getRefund() && $immediately && $stripeSubscription->latest_invoice) {
                    $invoice = $stripeSubscription->latest_invoice;
                    if ($invoice->payment_intent) {
                        $this->stripeService->refundPayment($invoice->payment_intent);
                        $this->logger->info('Remboursement effectué', [
                            'subscription_id' => $subscription->getId(),
                            'payment_intent' => $invoice->payment_intent,
                        ]);
                    }
                }
            }

            // Mettre à jour l'entité
            if ($immediately) {
                $subscription->setStatus(Subscription::STATUS_CANCELED);
                $subscription->setCanceledAt(new \DateTime());
                $subscription->setEndDate(new \DateTime());
            } else {
                // L'annulation aura lieu à la fin de la période
                // Le statut reste actif jusqu'à la date de fin
                $this->logger->info('Abonnement programmé pour annulation en fin de période', [
                    'subscription_id' => $subscription->getId(),
                    'end_date' => $subscription->getEndDate()?->format('Y-m-d H:i:s'),
                ]);
            }

            $this->entityManager->flush();
            $this->entityManager->commit();

            /*
            // Déclencher l'événement d'annulation
            $this->eventDispatcher->dispatch(new SubscriptionCanceledEvent(
                $subscription,
                $dto->getCancelReason(),
                $immediately
            ));
            */

            $this->logger->info('Abonnement annulé avec succès', [
                'subscription_id' => $subscription->getId(),
                'cancel_type' => $dto->getCancelType(),
                'cancel_reason' => $dto->getCancelReason(),
                'refund' => $dto->getRefund(),
            ]);

            return $subscription;

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $this->entityManager->rollback();
            $this->logger->error('Erreur Stripe lors de l\'annulation de l\'abonnement', [
                'subscription_id' => $subscriptionId,
                'error' => $e->getMessage(),
            ]);
            throw new BadRequestHttpException('Erreur lors de l\'annulation de l\'abonnement: ' . $e->getMessage());

        } catch (\Exception $e) {
            $this->entityManager->rollback();
            $this->logger->error('Erreur lors de l\'annulation de l\'abonnement', [
                'subscription_id' => $subscriptionId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Récupère l'abonnement actuel d'une sage-femme
     */
    public function getClinicianCurrentSubscription(int $clinicianId): ?Subscription
    {
        $clinician = $this->clinicianRepository->find($clinicianId);
        if (!$clinician) {
            throw new NotFoundHttpException('Sage-femme non trouvée');
        }

        $subscription = $this->subscriptionRepository->findActiveSubscriptionForClinician($clinician);

        // Synchroniser avec Stripe si un abonnement est trouvé
        if ($subscription && $subscription->getStripeSubscriptionId()) {
            $subscription = $this->stripeService->syncSubscriptionStatus($subscription);
            $this->entityManager->flush();
        }

        return $subscription;
    }

    /**
     * Récupère tous les abonnements d'une sage-femme
     */
    public function getClinicianSubscriptions(int $clinicianId): array
    {
        $clinician = $this->clinicianRepository->find($clinicianId);
        if (!$clinician) {
            throw new NotFoundHttpException('Sage-femme non trouvée');
        }

        return $this->subscriptionRepository->findBy(
            ['clinician' => $clinician],
            ['createdAt' => 'DESC']
        );
    }

    /**
     * Réactive un abonnement annulé (seulement si cancel_at_period_end = true)
     */
    public function reactivateSubscription(int $subscriptionId): Subscription
    {
        $subscription = $this->subscriptionRepository->find($subscriptionId);
        if (!$subscription) {
            throw new NotFoundHttpException('Abonnement non trouvé');
        }

        if ($subscription->getStatus() !== Subscription::STATUS_ACTIVE) {
            throw new BadRequestHttpException('Seuls les abonnements actifs programmés pour annulation peuvent être réactivés');
        }

        try {
            // Réactiver sur Stripe
            if ($subscription->getStripeSubscriptionId()) {
                $this->stripeService->reactivateSubscription($subscription->getStripeSubscriptionId());
            }

            $this->logger->info('Abonnement réactivé avec succès', [
                'subscription_id' => $subscription->getId(),
            ]);

            return $subscription;

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $this->logger->error('Erreur Stripe lors de la réactivation de l\'abonnement', [
                'subscription_id' => $subscriptionId,
                'error' => $e->getMessage(),
            ]);
            throw new BadRequestHttpException('Erreur lors de la réactivation de l\'abonnement: ' . $e->getMessage());
        }
    }

    /**
     * Vérifie si une sage-femme a un abonnement actif
     */
    public function hasActiveSubscription(Clinician $clinician): bool
    {
        $subscription = $this->subscriptionRepository->findActiveSubscriptionForClinician($clinician);

        if (!$subscription) {
            return false;
        }

        // Vérifier que l'abonnement n'est pas expiré
        if ($subscription->getEndDate() && $subscription->getEndDate() < new \DateTime()) {
            return false;
        }

        return in_array($subscription->getStatus(), [
            Subscription::STATUS_ACTIVE,
            Subscription::STATUS_TRIALING
        ]);
    }

    /**
     * Synchronise tous les abonnements avec Stripe
     */
    public function syncAllSubscriptionsWithStripe(): array
    {
        $subscriptions = $this->subscriptionRepository->findActiveSubscriptions();
        $syncResults = [];

        foreach ($subscriptions as $subscription) {
            try {
                $this->stripeService->syncSubscriptionStatus($subscription);
                $syncResults[] = [
                    'subscription_id' => $subscription->getId(),
                    'status' => 'synced',
                    'new_status' => $subscription->getStatus(),
                ];
            } catch (\Exception $e) {
                $syncResults[] = [
                    'subscription_id' => $subscription->getId(),
                    'status' => 'error',
                    'error' => $e->getMessage(),
                ];
                $this->logger->error('Erreur lors de la synchronisation', [
                    'subscription_id' => $subscription->getId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->entityManager->flush();

        $this->logger->info('Synchronisation des abonnements terminée', [
            'total_subscriptions' => count($subscriptions),
            'sync_results' => $syncResults,
        ]);

        return $syncResults;
    }

    /**
     * Calcule les statistiques des abonnements
     */
    public function getSubscriptionStats(): array
    {
        $stats = $this->subscriptionRepository->getSubscriptionStatistics();

        return [
            'total_subscriptions' => $stats['total'] ?? 0,
            'active_subscriptions' => $stats['active'] ?? 0,
            'trialing_subscriptions' => $stats['trialing'] ?? 0,
            'canceled_subscriptions' => $stats['canceled'] ?? 0,
            'monthly_revenue' => $stats['monthly_revenue'] ?? 0,
            'annual_revenue' => $stats['annual_revenue'] ?? 0,
            'churn_rate' => $this->calculateChurnRate(),
        ];
    }

    /**
     * Calcule le taux de désabonnement (churn rate)
     */
    private function calculateChurnRate(): float
    {
        $startOfMonth = new \DateTime('first day of this month');
        $endOfMonth = new \DateTime('last day of this month');

        $activeAtStart = $this->subscriptionRepository->countActiveSubscriptionsAtDate($startOfMonth);
        $canceledThisMonth = $this->subscriptionRepository->countCanceledSubscriptionsBetween($startOfMonth, $endOfMonth);

        if ($activeAtStart === 0) {
            return 0.0;
        }

        return ($canceledThisMonth / $activeAtStart) * 100;
    }

    /**
     * Gère l'expiration des périodes d'essai
     */
    public function handleTrialExpirations(): array
    {
        $expiredTrials = $this->subscriptionRepository->findExpiredTrials();
        $results = [];

        foreach ($expiredTrials as $subscription) {
            try {
                // Synchroniser avec Stripe pour obtenir le statut actuel
                $this->stripeService->syncSubscriptionStatus($subscription);

                $results[] = [
                    'subscription_id' => $subscription->getId(),
                    'clinician_id' => $subscription->getClinician()->getId(),
                    'new_status' => $subscription->getStatus(),
                ];

                $this->logger->info('Période d\'essai expirée traitée', [
                    'subscription_id' => $subscription->getId(),
                    'new_status' => $subscription->getStatus(),
                ]);

            } catch (\Exception $e) {
                $this->logger->error('Erreur lors du traitement de l\'expiration d\'essai', [
                    'subscription_id' => $subscription->getId(),
                    'error' => $e->getMessage(),
                ]);

                $results[] = [
                    'subscription_id' => $subscription->getId(),
                    'status' => 'error',
                    'error' => $e->getMessage(),
                ];
            }
        }

        $this->entityManager->flush();

        return $results;
    }

    /**
     * Récupère les abonnements qui expirent bientôt
     */
    public function getExpiringSubscriptions(int $daysBeforeExpiration = 7): array
    {
        return $this->subscriptionRepository->findExpiringSubscriptions($daysBeforeExpiration);
    }

    /**
     * Récupère les abonnements qui se renouvellent bientôt
     */
    public function getRenewingSubscriptions(int $daysBeforeRenewal = 3): array
    {
        return $this->subscriptionRepository->findRenewingSubscriptions($daysBeforeRenewal);
    }

    /**
     * Récupère les abonnements en échec de paiement
     */
    public function getFailedSubscriptions(): array
    {
        return $this->subscriptionRepository->findFailedSubscriptions();
    }

    /**
     * Récupère les revenus par mois pour une année donnée
     */
    public function getMonthlyRevenue(int $year): array
    {
        return $this->subscriptionRepository->getMonthlyRevenue($year);
    }

    /**
     * Recherche d'abonnements avec filtres
     */
    public function searchSubscriptions(array $filters = [], int $page = 1, int $limit = 20): array
    {
        $offset = ($page - 1) * $limit;
        $subscriptions = $this->subscriptionRepository->findWithFilters($filters, $offset, $limit);
        $total = $this->subscriptionRepository->countWithFilters($filters);

        return [
            'subscriptions' => $subscriptions,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => ceil($total / $limit),
            ]
        ];
    }

    /**
     * Vérifie l'éligibilité d'une sage-femme pour un nouvel abonnement
     */
    public function checkSubscriptionEligibility(Clinician $clinician): array
    {
        $eligibility = [
            'eligible' => true,
            'reasons' => [],
        ];

        // Vérifier s'il y a déjà un abonnement actif
        $activeSubscription = $this->subscriptionRepository->findActiveSubscriptionForClinician($clinician);
        if ($activeSubscription) {
            $eligibility['eligible'] = false;
            $eligibility['reasons'][] = 'Un abonnement actif existe déjà';
            $eligibility['existing_subscription'] = $activeSubscription->getId();
        }

        // Vérifier si le profil est complet
        if (!$clinician->getInamiNumber()) {
            $eligibility['eligible'] = false;
            $eligibility['reasons'][] = 'Numéro INAMI manquant';
        }

        // Vérifier si l'utilisateur est vérifié
        $user = $clinician->getUser();
        if (!$user->getIsVerified()) {
            $eligibility['eligible'] = false;
            $eligibility['reasons'][] = 'Compte utilisateur non vérifié';
        }

        return $eligibility;
    }

    /**
     * Synchronise le statut d'un abonnement depuis Stripe
     */
    public function syncSubscriptionStatus(Subscription $subscription): Subscription
    {
        if (!$subscription->getStripeSubscriptionId()) {
            $this->logger->warning('Tentative de synchronisation d\'un abonnement sans ID Stripe', [
                'subscription_id' => $subscription->getId()
            ]);
            return $subscription;
        }

        try {
            $stripeSubscription = $this->stripeService->getSubscription($subscription->getStripeSubscriptionId());

            $this->logger->info('Synchronisation avec Stripe en cours', [
                'subscription_id' => $subscription->getId(),
                'stripe_subscription_id' => $subscription->getStripeSubscriptionId(),
                'current_status' => $subscription->getStatus(),
                'stripe_status' => $stripeSubscription->status
            ]);

            // Sauvegarder l'ancien statut pour comparaison
            $oldStatus = $subscription->getStatus();
            $oldTrialEndDate = $subscription->getTrialEndDate();
            $oldCanceledAt = $subscription->getCanceledAt();
            $oldEndDate = $subscription->getEndDate();

            // Mapper les statuts Stripe vers nos statuts
            $statusMapping = [
                'active' => Subscription::STATUS_ACTIVE,
                'past_due' => Subscription::STATUS_PAST_DUE,
                'unpaid' => Subscription::STATUS_UNPAID,
                'canceled' => Subscription::STATUS_CANCELED,
                'incomplete' => Subscription::STATUS_INCOMPLETE,
                'incomplete_expired' => Subscription::STATUS_CANCELED,
                'trialing' => Subscription::STATUS_TRIALING,
                'paused' => Subscription::STATUS_ACTIVE, // Traiter comme actif
            ];

            $newStatus = $statusMapping[$stripeSubscription->status] ?? $subscription->getStatus();

            // Mettre à jour le statut seulement s'il a changé
            if ($newStatus !== $oldStatus) {
                $subscription->setStatus($newStatus);
                $this->logger->info('Statut d\'abonnement mis à jour', [
                    'subscription_id' => $subscription->getId(),
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus
                ]);
            }

            // Mettre à jour la date de fin de période d'essai
            if ($stripeSubscription->trial_end) {
                $trialEndDate = (new \DateTime())->setTimestamp($stripeSubscription->trial_end);
                if (!$oldTrialEndDate || $trialEndDate != $oldTrialEndDate) {
                    $subscription->setTrialEndDate($trialEndDate);
                    $this->logger->info('Date de fin d\'essai mise à jour', [
                        'subscription_id' => $subscription->getId(),
                        'trial_end_date' => $trialEndDate->format('Y-m-d H:i:s')
                    ]);
                }
            } elseif ($oldTrialEndDate) {
                // Supprimer la date d'essai si elle n'existe plus sur Stripe
                $subscription->setTrialEndDate(null);
            }

            // Mettre à jour la date d'annulation
            if ($stripeSubscription->canceled_at) {
                $canceledAt = (new \DateTime())->setTimestamp($stripeSubscription->canceled_at);
                if (!$oldCanceledAt || $canceledAt != $oldCanceledAt) {
                    $subscription->setCanceledAt($canceledAt);
                    $this->logger->info('Date d\'annulation mise à jour', [
                        'subscription_id' => $subscription->getId(),
                        'canceled_at' => $canceledAt->format('Y-m-d H:i:s')
                    ]);
                }
            } elseif ($oldCanceledAt && $stripeSubscription->status !== 'canceled') {
                // Supprimer la date d'annulation si l'abonnement n'est plus annulé
                $subscription->setCanceledAt(null);
            }

            // Mettre à jour la date de fin d'abonnement
            $this->updateSubscriptionEndDate($subscription, $stripeSubscription);

            // Mettre à jour les métadonnées Stripe si disponibles
            if ($stripeSubscription->metadata) {
                $currentMetadata = $subscription->getSubscriptionPlan()->getStripeMetadata() ?? [];
                $updatedMetadata = array_merge($currentMetadata, [
                    'last_sync' => (new \DateTime())->format('Y-m-d H:i:s'),
                    'stripe_status' => $stripeSubscription->status,
                    'stripe_current_period_start' => $stripeSubscription->current_period_start,
                    'stripe_current_period_end' => $stripeSubscription->current_period_end,
                ]);
                $subscription->getSubscriptionPlan()->setStripeMetadata($updatedMetadata);
            }

            // Mettre à jour le montant si nécessaire (en cas de changement de prix)
            if (isset($stripeSubscription->items->data[0]->price->unit_amount)) {
                $stripeAmount = $stripeSubscription->items->data[0]->price->unit_amount;
                $stripeCurrency = $stripeSubscription->items->data[0]->price->currency;

                // Convertir depuis les centimes de Stripe
                $amount = $this->convertFromStripeAmount($stripeAmount, $stripeCurrency);

                if ((float)$subscription->getAmount() !== $amount) {
                    $subscription->setAmount((string)$amount);
                    $this->logger->info('Montant d\'abonnement mis à jour depuis Stripe', [
                        'subscription_id' => $subscription->getId(),
                        'old_amount' => $subscription->getAmount(),
                        'new_amount' => $amount
                    ]);
                }
            }

            // Vérifier les changements de plan (si le price_id a changé)
            if (isset($stripeSubscription->items->data[0]->price->id)) {
                $currentPriceId = $stripeSubscription->items->data[0]->price->id;
                if ($subscription->getSubscriptionPlan()->getStripePriceId() !== $currentPriceId) {
                    $this->logger->warning('Détection d\'un changement de plan sur Stripe', [
                        'subscription_id' => $subscription->getId(),
                        'current_price_id' => $subscription->getSubscriptionPlan()->getStripePriceId(),
                        'stripe_price_id' => $currentPriceId
                    ]);
                    // Note: Ici on pourrait automatiquement mettre à jour le plan,
                    // mais c'est plus sûr de logger et traiter manuellement
                }
            }

            // Gérer les cas spéciaux de statut
            $this->handleSpecialStatusCases($subscription, $stripeSubscription, $oldStatus);

            $this->logger->info('Synchronisation terminée avec succès', [
                'subscription_id' => $subscription->getId(),
                'changes_detected' => [
                    'status_changed' => $newStatus !== $oldStatus,
                    'trial_end_changed' => $subscription->getTrialEndDate() != $oldTrialEndDate,
                    'canceled_at_changed' => $subscription->getCanceledAt() != $oldCanceledAt,
                    'end_date_changed' => $subscription->getEndDate() != $oldEndDate,
                ]
            ]);

        } catch (\Stripe\Exception\InvalidRequestException $e) {
            // L'abonnement n'existe plus sur Stripe
            $this->logger->error('Abonnement introuvable sur Stripe', [
                'subscription_id' => $subscription->getId(),
                'stripe_subscription_id' => $subscription->getStripeSubscriptionId(),
                'error' => $e->getMessage()
            ]);

            // Marquer comme annulé si pas déjà fait
            if ($subscription->getStatus() !== Subscription::STATUS_CANCELED) {
                $subscription->setStatus(Subscription::STATUS_CANCELED);
                $subscription->setCanceledAt(new \DateTime());
                $subscription->setEndDate(new \DateTime());
            }

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $this->logger->error('Erreur API Stripe lors de la synchronisation', [
                'subscription_id' => $subscription->getId(),
                'stripe_subscription_id' => $subscription->getStripeSubscriptionId(),
                'error_type' => get_class($e),
                'error_message' => $e->getMessage(),
                'error_code' => $e->getStripeCode()
            ]);

            // Ne pas modifier l'abonnement en cas d'erreur API temporaire

        } catch (\Exception $e) {
            $this->logger->error('Erreur inattendue lors de la synchronisation', [
                'subscription_id' => $subscription->getId(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }

        return $subscription;
    }

    /**
     * Met à jour la date de fin d'abonnement basée sur les données Stripe
     */
    private function updateSubscriptionEndDate(Subscription $subscription, \Stripe\Subscription $stripeSubscription): void
    {
        $currentEndDate = $subscription->getEndDate();
        $newEndDate = null;

        // Si l'abonnement est configuré pour s'annuler à une date précise
        if ($stripeSubscription->cancel_at) {
            $newEndDate = (new \DateTime())->setTimestamp($stripeSubscription->cancel_at);
        }
        // Sinon, utiliser la fin de la période actuelle
        elseif ($stripeSubscription->current_period_end) {
            $newEndDate = (new \DateTime())->setTimestamp($stripeSubscription->current_period_end);
        }
        // Si l'abonnement est annulé, utiliser la date d'annulation
        elseif ($stripeSubscription->status === 'canceled' && $stripeSubscription->canceled_at) {
            $newEndDate = (new \DateTime())->setTimestamp($stripeSubscription->canceled_at);
        }

        // Mettre à jour seulement si la date a changé
        if ($newEndDate && (!$currentEndDate || $newEndDate != $currentEndDate)) {
            $subscription->setEndDate($newEndDate);
            $this->logger->info('Date de fin d\'abonnement mise à jour', [
                'subscription_id' => $subscription->getId(),
                'old_end_date' => $currentEndDate?->format('Y-m-d H:i:s'),
                'new_end_date' => $newEndDate->format('Y-m-d H:i:s')
            ]);
        }
    }

    /**
     * Gère les cas spéciaux de statut lors de la synchronisation
     */
    private function handleSpecialStatusCases(
        Subscription $subscription,
        \Stripe\Subscription $stripeSubscription,
        string $oldStatus
    ): void {
        $newStatus = $subscription->getStatus();

        // Transition de trialing vers active
        if ($oldStatus === Subscription::STATUS_TRIALING && $newStatus === Subscription::STATUS_ACTIVE) {
            $this->logger->info('Fin de période d\'essai détectée', [
                'subscription_id' => $subscription->getId(),
                'trial_ended_at' => $subscription->getTrialEndDate()?->format('Y-m-d H:i:s')
            ]);
        }

        // Détection d'un échec de paiement
        if (in_array($newStatus, [Subscription::STATUS_PAST_DUE, Subscription::STATUS_UNPAID]) &&
            !in_array($oldStatus, [Subscription::STATUS_PAST_DUE, Subscription::STATUS_UNPAID])) {

            $this->logger->warning('Échec de paiement détecté', [
                'subscription_id' => $subscription->getId(),
                'old_status' => $oldStatus,
                'new_status' => $newStatus
            ]);
        }

        // Récupération après échec de paiement
        if ($newStatus === Subscription::STATUS_ACTIVE &&
            in_array($oldStatus, [Subscription::STATUS_PAST_DUE, Subscription::STATUS_UNPAID])) {

            $this->logger->info('Récupération après échec de paiement', [
                'subscription_id' => $subscription->getId(),
                'recovered_from' => $oldStatus
            ]);
        }

        // Annulation détectée
        if ($newStatus === Subscription::STATUS_CANCELED && $oldStatus !== Subscription::STATUS_CANCELED) {
            $this->logger->info('Annulation d\'abonnement détectée', [
                'subscription_id' => $subscription->getId(),
                'canceled_at' => $subscription->getCanceledAt()?->format('Y-m-d H:i:s')
            ]);
        }

        // Abonnement incomplet qui expire
        if ($oldStatus === Subscription::STATUS_INCOMPLETE && $newStatus === Subscription::STATUS_CANCELED) {
            $this->logger->info('Abonnement incomplet expiré', [
                'subscription_id' => $subscription->getId()
            ]);
        }
    }

    /**
     * Convertit un montant depuis les centimes de Stripe
     */
    private function convertFromStripeAmount(int $stripeAmount, string $currency): float
    {
        // Devises sans décimales (Stripe les traite différemment)
        $zeroDecimalCurrencies = [
            'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA',
            'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'
        ];

        if (in_array(strtoupper($currency), $zeroDecimalCurrencies)) {
            return (float) $stripeAmount;
        }

        return $stripeAmount / 100.0;
    }

    /**
     * Valide la cohérence entre l'abonnement local et Stripe
     */
    public function validateSubscriptionConsistency(Subscription $subscription): array
    {
        $issues = [];

        if (!$subscription->getStripeSubscriptionId()) {
            $issues[] = 'Aucun ID Stripe associé';
            return ['valid' => false, 'issues' => $issues];
        }

        try {
            $stripeSubscription = $this->stripeService->getSubscription($subscription->getStripeSubscriptionId());

            // Vérifier la cohérence du statut
            $statusMapping = [
                'active' => Subscription::STATUS_ACTIVE,
                'past_due' => Subscription::STATUS_PAST_DUE,
                'unpaid' => Subscription::STATUS_UNPAID,
                'canceled' => Subscription::STATUS_CANCELED,
                'incomplete' => Subscription::STATUS_INCOMPLETE,
                'trialing' => Subscription::STATUS_TRIALING,
            ];

            $expectedStatus = $statusMapping[$stripeSubscription->status] ?? null;
            if ($expectedStatus && $subscription->getStatus() !== $expectedStatus) {
                $issues[] = "Statut incohérent: local={$subscription->getStatus()}, Stripe={$stripeSubscription->status}";
            }

            // Vérifier la cohérence du client
            if ($subscription->getStripeCustomerId() !== $stripeSubscription->customer) {
                $issues[] = "ID client Stripe incohérent";
            }

            // Vérifier la cohérence du plan/prix
            if (isset($stripeSubscription->items->data[0]->price->id)) {
                $stripePriceId = $stripeSubscription->items->data[0]->price->id;
                if ($subscription->getSubscriptionPlan()->getStripePriceId() !== $stripePriceId) {
                    $issues[] = "Prix Stripe incohérent";
                }
            }

            // Vérifier les dates
            if ($stripeSubscription->trial_end) {
                $stripeTrialEnd = (new \DateTime())->setTimestamp($stripeSubscription->trial_end);
                $localTrialEnd = $subscription->getTrialEndDate();
                if (!$localTrialEnd || abs($stripeTrialEnd->getTimestamp() - $localTrialEnd->getTimestamp()) > 3600) {
                    $issues[] = "Date de fin d'essai incohérente";
                }
            }

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $issues[] = "Erreur lors de la vérification Stripe: " . $e->getMessage();
        }

        return [
            'valid' => empty($issues),
            'issues' => $issues,
            'subscription_id' => $subscription->getId(),
            'checked_at' => (new \DateTime())->format('Y-m-d H:i:s')
        ];
    }
}
