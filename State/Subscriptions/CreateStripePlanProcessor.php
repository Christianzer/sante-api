<?php

namespace App\State\Subscriptions;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\DTO\Subscription\CreateStripePlanDTO;
use App\Entity\SubscriptionPlan;
use App\Service\StripeService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class CreateStripePlanProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StripeService $stripeService,
        private LoggerInterface $logger
    ) {
    }

    /**
     * @param CreateStripePlanDTO $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): SubscriptionPlan
    {
        if (!$data instanceof CreateStripePlanDTO) {
            throw new BadRequestHttpException('Invalid data type');
        }




        try {



            $stripeData = $this->stripeService->createProductAndPrice($data);


            // Créer l'entité SubscriptionPlan
            $subscriptionPlan = new SubscriptionPlan();
            $subscriptionPlan->setName($data->getName());
            $subscriptionPlan->setDescription($data->getDescription());
            $subscriptionPlan->setPrice($data->getPrice());
            $subscriptionPlan->setBillingInterval($data->getBillingInterval());
            $subscriptionPlan->setCurrency($data->getCurrency());
            $subscriptionPlan->setTrialPeriodDays($data->getTrialPeriodDays());
            $subscriptionPlan->setIsActive($data->isActive());
            $subscriptionPlan->setIsPublic($data->isPublic());

            $subscriptionPlan->setStripeProductId($stripeData['product_id']);
            $subscriptionPlan->setStripePriceId($stripeData['price_id']);
            $subscriptionPlan->setStripeMetadata([
                'created_at'         => (new \DateTime())->format('Y-m-d H:i:s'),
                'billing_interval'   => $data->getBillingInterval(),
                'trial_period_days'  => $data->getTrialPeriodDays(),
            ]);

            // Persister temporairement pour obtenir l'ID
            $this->entityManager->persist($subscriptionPlan);
            $this->entityManager->flush();



            $this->logger->info('Plan d\'abonnement créé avec succès', [
                'plan_id' => $subscriptionPlan->getId(),
                'stripe_product_id' => $stripeData['product_id'],
                'stripe_price_id' => $stripeData['price_id'],
            ]);


            return $subscriptionPlan;

        } catch (\Stripe\Exception\ApiErrorException $e) {
            $this->logger->error('Erreur Stripe lors de la création du plan', [
                'error' => $e->getMessage(),
                'stripe_error_code' => $e->getStripeCode(),
            ]);

            // Si une erreur Stripe survient après la création en base, on supprime l'entité
            if (isset($subscriptionPlan) && $subscriptionPlan->getId()) {
                $this->entityManager->remove($subscriptionPlan);
                $this->entityManager->flush();
            }

            throw new BadRequestHttpException('Erreur lors de la création du plan sur Stripe: ' . $e->getMessage());

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la création du plan d\'abonnement', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw new BadRequestHttpException('Erreur lors de la création du plan: ' . $e->getMessage());
        }
    }
}
