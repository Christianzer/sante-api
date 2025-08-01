<?php

namespace App\Controller;
use App\DTO\Subscription\CreateSubscriptionDTO;
use App\DTO\Subscription\UpdateSubscriptionDTO;
use App\DTO\Subscription\CancelSubscriptionDTO;
use App\Repository\SubscriptionPlanRepository;
use App\Repository\SubscriptionRepository;
use App\Service\SubscriptionService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;


#[Route('/api/provider', name: 'provider_subscription_')]
#[IsGranted('ROLE_PROVIDER')]
class SubscriptionController extends AbstractController
{
    public function __construct(
        private SubscriptionService $subscriptionService,
        private SubscriptionRepository $subscriptionRepository,
        private SubscriptionPlanRepository $subscriptionPlanRepository,
        private SerializerInterface $serializer,
        private ValidatorInterface $validator,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Liste les plans d'abonnement disponibles (publics et actifs)
     */
    #[Route('/subscription-plans', name: 'plans_list', methods: ['GET'])]
    public function listSubscriptionPlans(Request $request): JsonResponse
    {
        $includeInactive = $request->query->getBoolean('include_inactive', false);
        $currency = $request->query->get('currency');

        $criteria = ['isPublic' => true];
        if (!$includeInactive) {
            $criteria['isActive'] = true;
        }
        if ($currency) {
            $criteria['currency'] = strtoupper($currency);
        }

        $plans = $this->subscriptionPlanRepository->findBy(
            $criteria,
            ['displayOrder' => 'ASC', 'createdAt' => 'ASC']
        );

        $data = $this->serializer->serialize($plans, 'json', [
            'groups' => ['subscription_plan:read']
        ]);

        return new JsonResponse([
            'plans' => json_decode($data),
            'count' => count($plans)
        ]);
    }

    /**
     * Crée un nouvel abonnement
     */
    #[Route('/subscriptions', name: 'create', methods: ['POST'])]
    #[IsGranted('ROLE_PROVIDER')]
    public function createSubscription(Request $request): JsonResponse
    {
        try {
            $dto = $this->serializer->deserialize(
                $request->getContent(),
                CreateSubscriptionDTO::class,
                'json'
            );

            $errors = $this->validator->validate($dto);
            if (count($errors) > 0) {
                $errorMessages = [];
                foreach ($errors as $error) {
                    $errorMessages[] = $error->getMessage();
                }
                return new JsonResponse([
                    'error' => 'Données invalides',
                    'details' => $errorMessages
                ], Response::HTTP_BAD_REQUEST);
            }

            $subscription = $this->subscriptionService->createSubscription($dto);

            $data = $this->serializer->serialize($subscription, 'json', [
                'groups' => ['subscription:read']
            ]);

            return new JsonResponse([
                'message' => 'Abonnement créé avec succès',
                'subscription' => json_decode($data)
            ], Response::HTTP_CREATED);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la création de l\'abonnement', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la création de l\'abonnement',
                'message' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Récupère l'abonnement actuel d'une sage-femme
     */
    #[Route('/subscriptions/{clinicianId}', name: 'get_by_clinician', methods: ['GET'], requirements: ['clinicianId' => '\d+'])]
    #[IsGranted('ROLE_PROVIDER')]
    public function getClinicianSubscription(int $clinicianId): JsonResponse
    {
        try {
            // Vérifier que l'utilisateur peut accéder à ces données
            $user = $this->getUser();
            if (!$this->isGranted('ROLE_ADMIN') &&
                (!$user->getClinician() || $user->getClinician()->getId() !== $clinicianId)) {
                return new JsonResponse([
                    'error' => 'Accès non autorisé'
                ], Response::HTTP_FORBIDDEN);
            }

            $subscription = $this->subscriptionService->getClinicianCurrentSubscription($clinicianId);

            if (!$subscription) {
                return new JsonResponse([
                    'message' => 'Aucun abonnement actif trouvé',
                    'subscription' => null
                ]);
            }

            $data = $this->serializer->serialize($subscription, 'json', [
                'groups' => ['subscription:read']
            ]);

            return new JsonResponse([
                'subscription' => json_decode($data)
            ]);

        } catch (NotFoundHttpException $e) {
            return new JsonResponse([
                'error' => $e->getMessage()
            ], Response::HTTP_NOT_FOUND);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération de l\'abonnement', [
                'clinician_id' => $clinicianId,
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération de l\'abonnement'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Récupère tous les abonnements d'une sage-femme
     */
    #[Route('/subscriptions/{clinicianId}/history', name: 'get_history', methods: ['GET'], requirements: ['clinicianId' => '\d+'])]
    #[IsGranted('ROLE_PROVIDER')]
    public function getClinicianSubscriptionHistory(int $clinicianId): JsonResponse
    {
        try {
            // Vérifier que l'utilisateur peut accéder à ces données
            $user = $this->getUser();
            if (!$this->isGranted('ROLE_ADMIN') &&
                (!$user->getClinician() || $user->getClinician()->getId() !== $clinicianId)) {
                return new JsonResponse([
                    'error' => 'Accès non autorisé'
                ], Response::HTTP_FORBIDDEN);
            }

            $subscriptions = $this->subscriptionService->getClinicianSubscriptions($clinicianId);

            $data = $this->serializer->serialize($subscriptions, 'json', [
                'groups' => ['subscription:read']
            ]);

            return new JsonResponse([
                'subscriptions' => json_decode($data),
                'count' => count($subscriptions)
            ]);

        } catch (NotFoundHttpException $e) {
            return new JsonResponse([
                'error' => $e->getMessage()
            ], Response::HTTP_NOT_FOUND);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération de l\'historique', [
                'clinician_id' => $clinicianId,
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération de l\'historique'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Met à jour un abonnement
     */
    #[Route('/subscriptions/{subscriptionId}', name: 'update', methods: ['PUT'], requirements: ['subscriptionId' => '\d+'])]
    #[IsGranted('ROLE_PROVIDER')]
    public function updateSubscription(int $subscriptionId, Request $request): JsonResponse
    {
        try {
            $subscription = $this->subscriptionRepository->find($subscriptionId);
            if (!$subscription) {
                throw new NotFoundHttpException('Abonnement non trouvé');
            }

            // Vérifier que l'utilisateur peut modifier cet abonnement
            $user = $this->getUser();
            if (!$this->isGranted('ROLE_PROVIDER') &&
                (!$user->getClinician() || $subscription->getClinician()->getId() !== $user->getClinician()->getId())) {
                return new JsonResponse([
                    'error' => 'Accès non autorisé'
                ], Response::HTTP_FORBIDDEN);
            }

            $dto = $this->serializer->deserialize(
                $request->getContent(),
                UpdateSubscriptionDTO::class,
                'json'
            );

            $errors = $this->validator->validate($dto);
            if (count($errors) > 0) {
                $errorMessages = [];
                foreach ($errors as $error) {
                    $errorMessages[] = $error->getMessage();
                }
                return new JsonResponse([
                    'error' => 'Données invalides',
                    'details' => $errorMessages
                ], Response::HTTP_BAD_REQUEST);
            }

            $updatedSubscription = $this->subscriptionService->updateSubscription($subscriptionId, $dto);

            $data = $this->serializer->serialize($updatedSubscription, 'json', [
                'groups' => ['subscription:read']
            ]);

            return new JsonResponse([
                'message' => 'Abonnement mis à jour avec succès',
                'subscription' => json_decode($data)
            ]);

        } catch (NotFoundHttpException $e) {
            return new JsonResponse([
                'error' => $e->getMessage()
            ], Response::HTTP_NOT_FOUND);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la mise à jour de l\'abonnement', [
                'subscription_id' => $subscriptionId,
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la mise à jour de l\'abonnement',
                'message' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Annule un abonnement
     */
    #[Route('/subscriptions/{subscriptionId}', name: 'cancel', methods: ['DELETE'], requirements: ['subscriptionId' => '\d+'])]
    #[IsGranted('ROLE_PROVIDER')]
    public function cancelSubscription(int $subscriptionId, Request $request): JsonResponse
    {

        try {
            $subscription = $this->subscriptionRepository->find($subscriptionId);
            if (!$subscription) {
                throw new NotFoundHttpException('Abonnement non trouvé');
            }

            // Vérifier que l'utilisateur peut annuler cet abonnement
            $user = $this->getUser();
            if (!$this->isGranted('ROLE_PROVIDER') &&
                (!$user->getClinician() || $subscription->getClinician()->getId() !== $user->getClinician()->getId())) {
                return new JsonResponse([
                    'error' => 'Accès non autorisé'
                ], Response::HTTP_FORBIDDEN);
            }

            if ($request->getContent()) {
                $dto = $this->serializer->deserialize(
                    $request->getContent(),
                    CancelSubscriptionDTO::class,
                    'json'
                );
            }





            $errors = $this->validator->validate($dto);




            if (count($errors) > 0) {
                $errorMessages = [];
                foreach ($errors as $error) {
                    $errorMessages[] = $error->getMessage();
                }
                return new JsonResponse([
                    'error' => 'Données invalides',
                    'details' => $errorMessages
                ], Response::HTTP_BAD_REQUEST);
            }

            $canceledSubscription = $this->subscriptionService->cancelSubscription($subscriptionId, $dto);



            $data = $this->serializer->serialize($canceledSubscription, 'json', [
                'groups' => ['subscription:read']
            ]);

            return new JsonResponse([
                'message' => 'Abonnement annulé avec succès',
                'subscription' => json_decode($data)
            ]);

        } catch (NotFoundHttpException $e) {
            return new JsonResponse([
                'error' => $e->getMessage()
            ], Response::HTTP_NOT_FOUND);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de l\'annulation de l\'abonnement', [
                'subscription_id' => $subscriptionId,
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de l\'annulation de l\'abonnement',
                'message' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Réactive un abonnement annulé
     */
    #[Route('/subscriptions/{subscriptionId}/reactivate', name: 'reactivate', methods: ['POST'], requirements: ['subscriptionId' => '\d+'])]
    #[IsGranted('ROLE_PROVIDER')]
    public function reactivateSubscription(int $subscriptionId): JsonResponse
    {
        try {
            $subscription = $this->subscriptionRepository->find($subscriptionId);
            if (!$subscription) {
                throw new NotFoundHttpException('Abonnement non trouvé');
            }

            // Vérifier que l'utilisateur peut réactiver cet abonnement
            $user = $this->getUser();
            if (!$this->isGranted('ROLE_PROVIDER') &&
                (!$user->getClinician() || $subscription->getClinician()->getId() !== $user->getClinician()->getId())) {
                return new JsonResponse([
                    'error' => 'Accès non autorisé'
                ], Response::HTTP_FORBIDDEN);
            }

            $reactivatedSubscription = $this->subscriptionService->reactivateSubscription($subscriptionId);

            $data = $this->serializer->serialize($reactivatedSubscription, 'json', [
                'groups' => ['subscription:read']
            ]);

            return new JsonResponse([
                'message' => 'Abonnement réactivé avec succès',
                'subscription' => json_decode($data)
            ]);

        } catch (NotFoundHttpException $e) {
            return new JsonResponse([
                'error' => $e->getMessage()
            ], Response::HTTP_NOT_FOUND);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la réactivation de l\'abonnement', [
                'subscription_id' => $subscriptionId,
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la réactivation de l\'abonnement',
                'message' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Vérifie l'éligibilité d'une sage-femme pour un abonnement
     */
    #[Route('/subscriptions/eligibility/{clinicianId}', name: 'check_eligibility', methods: ['GET'], requirements: ['clinicianId' => '\d+'])]
    #[IsGranted('ROLE_PROVIDER')]
    public function checkEligibility(int $clinicianId): JsonResponse
    {
        try {
            // Vérifier que l'utilisateur peut vérifier cette éligibilité
            $user = $this->getUser();
            if (!$this->isGranted('ROLE_ADMIN') &&
                (!$user->getClinician() || $user->getClinician()->getId() !== $clinicianId)) {
                return new JsonResponse([
                    'error' => 'Accès non autorisé'
                ], Response::HTTP_FORBIDDEN);
            }

            $clinician = $user->getClinician();
            $eligibility = $this->subscriptionService->checkSubscriptionEligibility($clinician);

            return new JsonResponse([
                'eligibility' => $eligibility
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la vérification d\'éligibilité', [
                'clinician_id' => $clinicianId,
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la vérification d\'éligibilité'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }




    /**
     * Récupère les détails d'un abonnement spécifique
     */
    #[Route('/subscriptions/details/{subscriptionId}', name: 'get_details', methods: ['GET'], requirements: ['subscriptionId' => '\d+'])]
    #[IsGranted('ROLE_PROVIDER')]
    public function getSubscriptionDetails(int $subscriptionId): JsonResponse
    {
        try {
            $subscription = $this->subscriptionRepository->find($subscriptionId);
            if (!$subscription) {
                throw new NotFoundHttpException('Abonnement non trouvé');
            }

            // Vérifier que l'utilisateur peut accéder à cet abonnement
            $user = $this->getUser();
            if (!$this->isGranted('ROLE_ADMIN') &&
                (!$user->getClinician() || $subscription->getClinician()->getId() !== $user->getClinician()->getId())) {
                return new JsonResponse([
                    'error' => 'Accès non autorisé'
                ], Response::HTTP_FORBIDDEN);
            }

            // Synchroniser avec Stripe pour avoir les dernières informations
            if ($subscription->getStripeSubscriptionId()) {
                $this->subscriptionService->syncSubscriptionStatus($subscription);
            }

            $data = $this->serializer->serialize($subscription, 'json', [
                'groups' => ['subscription:read', 'subscription:details']
            ]);

            // Ajouter des informations calculées
            $subscriptionData = json_decode($data, true);
            $subscriptionData['days_remaining'] = $subscription->getDaysRemaining();
            $subscriptionData['is_in_trial'] = $subscription->isInTrial();
            $subscriptionData['is_expired'] = $subscription->isExpired();
            $subscriptionData['formatted_amount'] = $subscription->getFormattedAmount();

            return new JsonResponse([
                'subscription' => $subscriptionData
            ]);

        } catch (NotFoundHttpException $e) {
            return new JsonResponse([
                'error' => $e->getMessage()
            ], Response::HTTP_NOT_FOUND);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des détails', [
                'subscription_id' => $subscriptionId,
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération des détails'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}

