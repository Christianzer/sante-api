<?php

namespace App\Controller;

use App\DTO\Subscription\UpdateStripePlanDTO;
use App\Repository\SubscriptionPlanRepository;
use App\Service\StripeService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/admin/plans', name: 'admin_subscription_plans_')]
#[IsGranted('ROLE_ADMIN')]
class SubscriptionPlanController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SubscriptionPlanRepository $subscriptionPlanRepository,
        private StripeService $stripeService,
        private SerializerInterface $serializer,
        private ValidatorInterface $validator,
        private LoggerInterface $logger
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 10);
        $isActive = $request->query->get('is_active');
        $isPublic = $request->query->get('is_public');

        $criteria = [];
        if ($isActive !== null) {
            $criteria['isActive'] = filter_var($isActive, FILTER_VALIDATE_BOOLEAN);
        }
        if ($isPublic !== null) {
            $criteria['isPublic'] = filter_var($isPublic, FILTER_VALIDATE_BOOLEAN);
        }

        $offset = ($page - 1) * $limit;

        $plans = $this->subscriptionPlanRepository->findBy(
            $criteria,
            ['displayOrder' => 'ASC', 'createdAt' => 'DESC'],
            $limit,
            $offset
        );

        $total = $this->subscriptionPlanRepository->count($criteria);

        $data = $this->serializer->serialize($plans, 'json', [
            'groups' => ['subscription_plan:read']
        ]);

        return new JsonResponse([
            'plans' => json_decode($data),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => ceil($total / $limit),
            ]
        ]);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $plan = $this->subscriptionPlanRepository->find($id);

        if (!$plan) {
            throw new NotFoundHttpException('Plan d\'abonnement non trouvé');
        }

        $data = $this->serializer->serialize($plan, 'json', [
            'groups' => ['subscription_plan:read']
        ]);

        return new JsonResponse(json_decode($data));
    }

    #[Route('/{id}', name: 'update', methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $plan = $this->subscriptionPlanRepository->find($id);

        if (!$plan) {
            throw new NotFoundHttpException('Plan d\'abonnement non trouvé');
        }

        try {
            $updateDto = $this->serializer->deserialize(
                $request->getContent(),
                UpdateStripePlanDTO::class,
                'json'
            );

            $errors = $this->validator->validate($updateDto);
            if (count($errors) > 0) {
                $errorMessages = [];
                foreach ($errors as $error) {
                    $errorMessages[] = $error->getMessage();
                }
                throw new BadRequestHttpException('Données invalides: ' . implode(', ', $errorMessages));
            }

            $needsNewPrice = false;
            $oldPriceId = $plan->getStripePriceId();

            // Mettre à jour les propriétés
            if ($updateDto->getName() !== null) {
                $plan->setName($updateDto->getName());
            }
            if ($updateDto->getDescription() !== null) {
                $plan->setDescription($updateDto->getDescription());
            }
            if ($updateDto->getPrice() !== null) {
                $plan->setPrice($updateDto->getPrice());
                $needsNewPrice = true;
            }

            if ($updateDto->getBillingInterval() !== null) {
                $plan->setBillingInterval($updateDto->getBillingInterval());
                $needsNewPrice = true;
            }
            if ($updateDto->getCurrency() !== null) {
                $plan->setCurrency($updateDto->getCurrency());
                $needsNewPrice = true;
            }
            if ($updateDto->getTrialPeriodDays() !== null) {
                $plan->setTrialPeriodDays($updateDto->getTrialPeriodDays());
                $needsNewPrice = true;
            }
            if ($updateDto->isActive() !== null) {
                $plan->setIsActive($updateDto->isActive());
            }
            if ($updateDto->isPublic() !== null) {
                $plan->setIsPublic($updateDto->isPublic());
            }


            // Mettre à jour le produit Stripe
            if ($plan->getStripeProductId()) {
                $this->stripeService->updateProduct($plan->getStripeProductId(), $plan);
            }

            // Si le prix a changé, créer un nouveau prix et désactiver l'ancien
            if ($needsNewPrice && $plan->getStripeProductId()) {
                $newPriceId = $this->stripeService->createPrice($plan, $plan->getStripeProductId());
                $plan->setStripePriceId($newPriceId);

                // Désactiver l'ancien prix
                if ($oldPriceId) {
                    $this->stripeService->deactivatePrice($oldPriceId);
                }
            }

            $this->entityManager->flush();

            $this->logger->info('Plan d\'abonnement mis à jour', [
                'plan_id' => $plan->getId(),
                'updated_fields' => array_keys(array_filter([
                    'name' => $updateDto->getName(),
                    'description' => $updateDto->getDescription(),
                    'price' => $updateDto->getPrice(),
                    'billingInterval' => $updateDto->getBillingInterval(),
                    'currency' => $updateDto->getCurrency(),
                    'trialPeriodDays' => $updateDto->getTrialPeriodDays(),
                    'isActive' => $updateDto->isActive(),
                    'isPublic' => $updateDto->isPublic(),
                ], fn($value) => $value !== null))
            ]);

            $data = $this->serializer->serialize($plan, 'json', [
                'groups' => ['subscription_plan:read']
            ]);

            return new JsonResponse(json_decode($data));

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $this->logger->error('Erreur Stripe lors de la mise à jour du plan', [
                'plan_id' => $id,
                'error' => $e->getMessage(),
            ]);

            throw new BadRequestHttpException('Erreur lors de la mise à jour sur Stripe: ' . $e->getMessage());

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la mise à jour du plan', [
                'plan_id' => $id,
                'error' => $e->getMessage(),
            ]);

            throw new BadRequestHttpException('Erreur lors de la mise à jour: ' . $e->getMessage());
        }
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $plan = $this->subscriptionPlanRepository->find($id);

        if (!$plan) {
            throw new NotFoundHttpException('Plan d\'abonnement non trouvé');
        }

        try {
            // Vérifier s'il y a des abonnements actifs
            if ($plan->getSubscriptions()->count() > 0) {
                // Au lieu de supprimer complètement, on désactive le plan
                $plan->setIsActive(false);
                $plan->setIsPublic(false);

                // Désactiver sur Stripe
                if ($plan->getStripeProductId()) {
                    $this->stripeService->deactivateProduct($plan->getStripeProductId());
                }
                if ($plan->getStripePriceId()) {
                    $this->stripeService->deactivatePrice($plan->getStripePriceId());
                }

                $this->entityManager->flush();

                $this->logger->info('Plan d\'abonnement désactivé (abonnements existants)', [
                    'plan_id' => $plan->getId(),
                    'subscriptions_count' => $plan->getSubscriptions()->count(),
                ]);

                return new JsonResponse([
                    'message' => 'Plan désactivé car des abonnements existent encore',
                    'deactivated' => true
                ]);
            }

            // Supprimer de Stripe
            if ($plan->getStripeProductId()) {
                $this->stripeService->deactivateProduct($plan->getStripeProductId());
            }
            if ($plan->getStripePriceId()) {
                $this->stripeService->deactivatePrice($plan->getStripePriceId());
            }

            // Supprimer de la base de données
            $this->entityManager->remove($plan);
            $this->entityManager->flush();

            $this->logger->info('Plan d\'abonnement supprimé', [
                'plan_id' => $plan->getId(),
            ]);

            return new JsonResponse([
                'message' => 'Plan d\'abonnement supprimé avec succès',
                'deleted' => true
            ]);

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $this->logger->error('Erreur Stripe lors de la suppression du plan', [
                'plan_id' => $id,
                'error' => $e->getMessage(),
            ]);

            throw new BadRequestHttpException('Erreur lors de la suppression sur Stripe: ' . $e->getMessage());

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la suppression du plan', [
                'plan_id' => $id,
                'error' => $e->getMessage(),
            ]);

            throw new BadRequestHttpException('Erreur lors de la suppression: ' . $e->getMessage());
        }
    }

    #[Route('/{id}/activate', name: 'activate', methods: ['PATCH'])]
    public function activate(int $id): JsonResponse
    {
        $plan = $this->subscriptionPlanRepository->find($id);

        if (!$plan) {
            throw new NotFoundHttpException('Plan d\'abonnement non trouvé');
        }

        try {
            $plan->setIsActive(true);

            // Réactiver sur Stripe si nécessaire
            if ($plan->getStripeProductId()) {
                $this->stripeService->updateProduct($plan->getStripeProductId(), $plan);
            }

            $this->entityManager->flush();

            $this->logger->info('Plan d\'abonnement activé', [
                'plan_id' => $plan->getId(),
            ]);

            $data = $this->serializer->serialize($plan, 'json', [
                'groups' => ['subscription_plan:read']
            ]);

            return new JsonResponse(json_decode($data));

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de l\'activation du plan', [
                'plan_id' => $id,
                'error' => $e->getMessage(),
            ]);

            throw new BadRequestHttpException('Erreur lors de l\'activation: ' . $e->getMessage());
        }
    }

    #[Route('/{id}/deactivate', name: 'deactivate', methods: ['PATCH'])]
    public function deactivate(int $id): JsonResponse
    {
        $plan = $this->subscriptionPlanRepository->find($id);

        if (!$plan) {
            throw new NotFoundHttpException('Plan d\'abonnement non trouvé');
        }

        try {
            $plan->setIsActive(false);

            // Désactiver sur Stripe
            if ($plan->getStripeProductId()) {
                $this->stripeService->updateProduct($plan->getStripeProductId(), $plan);
            }

            $this->entityManager->flush();

            $this->logger->info('Plan d\'abonnement désactivé', [
                'plan_id' => $plan->getId(),
            ]);

            $data = $this->serializer->serialize($plan, 'json', [
                'groups' => ['subscription_plan:read']
            ]);

            return new JsonResponse(json_decode($data));

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la désactivation du plan', [
                'plan_id' => $id,
                'error' => $e->getMessage(),
            ]);

            throw new BadRequestHttpException('Erreur lors de la désactivation: ' . $e->getMessage());
        }
    }

    #[Route('/reorder', name: 'reorder', methods: ['POST'])]
    public function reorder(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            if (!isset($data['plans']) || !is_array($data['plans'])) {
                throw new BadRequestHttpException('Format de données invalide');
            }

            foreach ($data['plans'] as $planData) {
                if (!isset($planData['id']) || !isset($planData['displayOrder'])) {
                    throw new BadRequestHttpException('ID et displayOrder requis pour chaque plan');
                }

                $plan = $this->subscriptionPlanRepository->find($planData['id']);
                if ($plan) {
                    $plan->setDisplayOrder($planData['displayOrder']);
                }
            }

            $this->entityManager->flush();

            $this->logger->info('Ordre des plans mis à jour', [
                'plans_count' => count($data['plans']),
            ]);

            return new JsonResponse([
                'message' => 'Ordre des plans mis à jour avec succès'
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la réorganisation des plans', [
                'error' => $e->getMessage(),
            ]);

            throw new BadRequestHttpException('Erreur lors de la réorganisation: ' . $e->getMessage());
        }
    }
}
