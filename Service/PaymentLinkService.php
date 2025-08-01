<?php

namespace App\Service;

use App\DTO\Payment\CreatePaymentLinkDTO;
use App\Entity\Payment;
use App\Entity\Subscription;
use App\Repository\SubscriptionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Stripe\StripeClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class PaymentLinkService
{
    private StripeClient $stripe;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private SubscriptionRepository $subscriptionRepository,
        private LoggerInterface $logger,
        #[Autowire('%env(STRIPE_SECRET_KEY)%')] string $stripeSecretKey,
        #[Autowire('%env(APP_URL)%')] private string $appUrl
    ) {
        $this->stripe = new StripeClient($stripeSecretKey);
    }

    /**
     * Crée un Payment Link pour un abonnement
     */
    public function createPaymentLink(CreatePaymentLinkDTO $dto): array
    {
        // Vérifier que l'abonnement existe
        $subscription = $this->subscriptionRepository->find($dto->getSubscriptionId());
        if (!$subscription) {
            throw new NotFoundHttpException('Abonnement non trouvé');
        }

        // Vérifier que l'abonnement nécessite un paiement
        if ($subscription->getStatus() === Subscription::STATUS_ACTIVE) {
            throw new BadRequestHttpException('L\'abonnement est déjà actif');
        }

        $this->entityManager->beginTransaction();

        try {
            // Créer l'entité Payment
            $payment = new Payment();
            $payment->setSubscription($subscription);
            $payment->setAmount($subscription->getAmount());
            $payment->setCurrency($subscription->getCurrency());
            $payment->setStatus(Payment::STATUS_PENDING);

            $this->entityManager->persist($payment);
            $this->entityManager->flush();

            // Créer le Payment Link sur Stripe
            $paymentLinkData = $this->buildStripePaymentLinkData($dto, $subscription, $payment);


            $stripePaymentLink = $this->stripe->paymentLinks->create($paymentLinkData);


            // Mettre à jour l'entité Payment avec l'ID Stripe
            $payment->setStripePaymentLinkId($stripePaymentLink->id);
            $this->entityManager->flush();

            $this->entityManager->commit();

            $this->logger->info('Payment Link créé avec succès', [
                'payment_id' => $payment->getId(),
                'subscription_id' => $subscription->getId(),
                'stripe_payment_link_id' => $stripePaymentLink->id,
                'amount' => $subscription->getAmount(),
                'currency' => $subscription->getCurrency(),
            ]);

            return [
                'payment' => $payment,
                'payment_link_url' => $stripePaymentLink->url,
                'stripe_payment_link_id' => $stripePaymentLink->id,
                'expires_at' => $stripePaymentLink->after_completion?->expires_at
                    ? (new \DateTime())->setTimestamp($stripePaymentLink->after_completion->expires_at)
                    : null,
            ];

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $this->entityManager->rollback();
            $this->logger->error('Erreur Stripe lors de la création du Payment Link', [
                'subscription_id' => $dto->getSubscriptionId(),
                'error' => $e->getMessage(),
                'stripe_error_code' => $e->getStripeCode(),
            ]);
            throw new BadRequestHttpException('Erreur lors de la création du lien de paiement: ' . $e->getMessage());

        } catch (\Exception $e) {
            $this->entityManager->rollback();
            $this->logger->error('Erreur lors de la création du Payment Link', [
                'subscription_id' => $dto->getSubscriptionId(),
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Récupère le statut d'un Payment Link depuis Stripe
     */
    public function getPaymentLinkStatus(string $stripePaymentLinkId): array
    {
        try {
            $stripePaymentLink = $this->stripe->paymentLinks->retrieve($stripePaymentLinkId);

            return [
                'id' => $stripePaymentLink->id,
                'url' => $stripePaymentLink->url,
                'active' => $stripePaymentLink->active,
                'metadata' => $stripePaymentLink->metadata->toArray(),
            ];

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $this->logger->error('Erreur lors de la récupération du Payment Link', [
                'stripe_payment_link_id' => $stripePaymentLinkId,
                'error' => $e->getMessage(),
            ]);
            throw new BadRequestHttpException('Erreur lors de la récupération du lien de paiement: ' . $e->getMessage());
        }
    }

    /**
     * Désactive un Payment Link
     */
    public function deactivatePaymentLink(string $stripePaymentLinkId): bool
    {
        try {
            $this->stripe->paymentLinks->update($stripePaymentLinkId, [
                'active' => false,
            ]);

            $this->logger->info('Payment Link désactivé', [
                'stripe_payment_link_id' => $stripePaymentLinkId,
            ]);

            return true;

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $this->logger->error('Erreur lors de la désactivation du Payment Link', [
                'stripe_payment_link_id' => $stripePaymentLinkId,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Construit les données pour créer le Payment Link Stripe
     */
    private function buildStripePaymentLinkData(
        CreatePaymentLinkDTO $dto,
        Subscription $subscription,
        Payment $payment
    ): array {
        $clinician = $subscription->getClinician();
        $user = $clinician->getUser();

        $data = [
            'line_items' => [
                [
                    'price_data' => [
                        'currency' => strtolower($subscription->getCurrency()),
                        'product_data' => [
                            'name' => 'Paiement abonnement NalaCare',
                            'description' => sprintf(
                                'Paiement pour l\'abonnement %s - %s %s',
                                $subscription->getSubscriptionPlan()->getBillingInterval(),
                                $subscription->getAmount(),
                                $subscription->getCurrency()
                            ),
                            'metadata' => [
                                'app_name' => 'NalaCare',
                                'payment_type' => 'subscription_payment',
                                'payment_id' => $payment->getId(),
                                'subscription_id' => $subscription->getId(),
                            ],
                        ],
                        'unit_amount' => $dto->getAmountInCents($subscription->getAmount()),
                    ],
                    'quantity' => 1,
                ],
            ],
            'after_completion' => [
                'type' => 'redirect',
                'redirect' => [
                    'url' => $dto->getSuccessUrl() ?: $this->appUrl . '/payments/success?payment_id=' . $payment->getId(),
                ],
            ],
            'automatic_tax' => [
                'enabled' => false,
            ],
            'billing_address_collection' => 'auto',
            'customer_creation' => 'if_required',
            'payment_intent_data' => [
                'metadata' => [
                    'app_name' => 'NalaCare',
                    'payment_id' => $payment->getId(),
                    'subscription_id' => $subscription->getId(),
                    'clinician_id' => $clinician->getId(),
                    'user_email' => $user->getEmail(),
                ],
            ],
            'phone_number_collection' => [
                'enabled' => true,
            ],
            'shipping_address_collection' => [
                'allowed_countries' => ['BE', 'FR', 'NL', 'DE', 'LU'],
            ],
        ];

        // Ajouter l'URL d'annulation si fournie
        if ($dto->getCancelUrl()) {
            $data['after_completion']['redirect']['url'] = $dto->getCancelUrl();
        }


        return $data;
    }

    /**
     * Traite le succès d'un paiement (appelé par webhook)
     */
    public function handlePaymentSuccess(string $stripePaymentIntentId): ?Payment
    {
        try {
            // Récupérer le Payment Intent depuis Stripe
            $paymentIntent = $this->stripe->paymentIntents->retrieve($stripePaymentIntentId);

            $this->logger->warning('Payment métadonnées du Payment Intent', [
                'Payment métadonnées du Payment Intent' => $paymentIntent,
            ]);

            // Trouver le paiement associé via les métadonnées
            $paymentId = $paymentIntent->metadata['payment_id'] ?? null;
            if (!$paymentId) {
                $this->logger->warning('Payment ID non trouvé dans les métadonnées du Payment Intent', [
                    'stripe_payment_intent_id' => $stripePaymentIntentId,
                ]);
                return null;
            }

            /** @var Payment $payment */
            $payment = $this->entityManager->getRepository(Payment::class)->find($paymentId);
            if (!$payment) {
                $this->logger->warning('Paiement non trouvé en base', [
                    'payment_id' => $paymentId,
                    'stripe_payment_intent_id' => $stripePaymentIntentId,
                ]);
                return null;
            }

            // Mettre à jour le paiement
            $payment->setStatus(Payment::STATUS_SUCCEEDED);
            $payment->setStripePaymentIntentId($stripePaymentIntentId);
            $payment->setPaymentDate(new \DateTime());

            // Mettre à jour l'abonnement
            $subscription = $payment->getSubscription();
            if ($subscription && $subscription->getStatus() !== Subscription::STATUS_ACTIVE) {
                $subscription->setStatus(Subscription::STATUS_ACTIVE);

                // Définir la date de fin selon le type d'abonnement
                $endDate = new \DateTime();
                if ($subscription->getSubscriptionPlan()->getBillingInterval() === Subscription::PLAN_TYPE_ANNUAL) {
                    $endDate->add(new \DateInterval('P1Y'));
                } else {
                    $endDate->add(new \DateInterval('P1M'));
                }
                $subscription->setEndDate($endDate);
            }

            $this->entityManager->flush();

            $this->logger->info('Paiement traité avec succès', [
                'payment_id' => $payment->getId(),
                'subscription_id' => $subscription?->getId(),
                'amount' => $payment->getAmount(),
                'currency' => $payment->getCurrency(),
            ]);

            return $payment;

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors du traitement du succès de paiement', [
                'stripe_payment_intent_id' => $stripePaymentIntentId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Traite l'échec d'un paiement (appelé par webhook)
     */
    public function handlePaymentFailure(string $stripePaymentIntentId, string $failureReason = ''): ?Payment
    {
        try {
            // Récupérer le Payment Intent depuis Stripe
            $paymentIntent = $this->stripe->paymentIntents->retrieve($stripePaymentIntentId);

            // Trouver le paiement associé
            $paymentId = $paymentIntent->metadata['payment_id'] ?? null;
            if (!$paymentId) {
                return null;
            }

            /** @var Payment $payment */
            $payment = $this->entityManager->getRepository(Payment::class)->find($paymentId);
            if (!$payment) {
                return null;
            }

            // Mettre à jour le paiement
            $payment->setStatus(Payment::STATUS_FAILED);
            $payment->setStripePaymentIntentId($stripePaymentIntentId);
            $payment->setFailureReason($failureReason);

            $this->entityManager->flush();

            $this->logger->info('Échec de paiement traité', [
                'payment_id' => $payment->getId(),
                'failure_reason' => $failureReason,
            ]);

            return $payment;

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors du traitement de l\'échec de paiement', [
                'stripe_payment_intent_id' => $stripePaymentIntentId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }
}
