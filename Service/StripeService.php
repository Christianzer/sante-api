<?php

namespace App\Service;

use App\DTO\Subscription\CreateStripePlanDTO;
use App\Entity\SubscriptionPlan;
use Stripe\StripeClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class StripeService
{
    private StripeClient $stripe;

    public function __construct(
        #[Autowire('%env(STRIPE_SECRET_KEY)%')] string $stripeSecretKey
    ) {
        $this->stripe = new StripeClient($stripeSecretKey);
    }

    /**
     * Crée un produit et un prix sur Stripe
     */
    public function createProductAndPrice(CreateStripePlanDTO $createStripePlanDTO): array
    {
        // Créer le produit
        $product = $this->stripe->products->create([
            'name' => $createStripePlanDTO->getName(),
            'description' => $createStripePlanDTO->getDescription(),
            'metadata' => [
                'plan_name' => $createStripePlanDTO->getName(),
                'plan_description' => $createStripePlanDTO->getDescription(),
                'trial_period_days' => $createStripePlanDTO->getTrialPeriodDays(),
            ],
        ]);

        // Créer le prix
        $priceData = [
            'product' => $product->id,
            'unit_amount' => $this->convertToStripeAmount($createStripePlanDTO->getPrice(), $createStripePlanDTO->getCurrency()),
            'currency' => strtolower($createStripePlanDTO->getCurrency()),
            'recurring' => [
                'interval' => $createStripePlanDTO->getBillingInterval(),
            ],
            'metadata' => [
                'plan_name' => $createStripePlanDTO->getName(),
                'plan_description' => $createStripePlanDTO->getDescription(),
            ],
        ];

        // Ajouter la période d'essai si configurée
        if ($createStripePlanDTO->getTrialPeriodDays() > 0) {
            $priceData['recurring']['trial_period_days'] = $createStripePlanDTO->getTrialPeriodDays();
        }

        $price = $this->stripe->prices->create($priceData);

        return [
            'product_id' => $product->id,
            'price_id' => $price->id,
        ];
    }

    /**
     * Met à jour un produit sur Stripe
     */
    public function updateProduct(string $productId, SubscriptionPlan $plan): void
    {
        $this->stripe->products->update($productId, [
            'name' => $plan->getName(),
            'description' => $plan->getDescription(),
            'active' => $plan->getIsActive(),
            'metadata' => [
                'plan_id' => $plan->getId(),
                'trial_period_days' => $plan->getTrialPeriodDays(),
            ],
        ]);
    }

    /**
     * Désactive un prix sur Stripe (on ne peut pas supprimer un prix utilisé)
     */
    public function deactivatePrice(string $priceId): void
    {
        $this->stripe->prices->update($priceId, [
            'active' => false,
        ]);
    }

    /**
     * Désactive un produit sur Stripe
     */
    public function deactivateProduct(string $productId): void
    {
        $this->stripe->products->update($productId, [
            'active' => false,
        ]);
    }

    /**
     * Crée un nouveau prix pour un produit existant
     */
    public function createPrice(SubscriptionPlan $plan, string $productId): string
    {
        $priceData = [
            'product' => $productId,
            'unit_amount' => $this->convertToStripeAmount($plan->getPrice(), $plan->getCurrency()),
            'currency' => strtolower($plan->getCurrency()),
            'recurring' => [
                'interval' => $plan->getBillingInterval(),
            ],
            'metadata' => [
                'plan_id' => $plan->getId(),
            ],
        ];

        if ($plan->getTrialPeriodDays() > 0) {
            $priceData['recurring']['trial_period_days'] = $plan->getTrialPeriodDays();
        }

        $price = $this->stripe->prices->create($priceData);

        return $price->id;
    }

    /**
     * Convertit un montant en centimes pour Stripe
     */
    private function convertToStripeAmount(string $amount, string $currency): int
    {
        $floatAmount = (float) $amount;

        // Stripe utilise les centimes pour la plupart des devises
        // Certaines devises comme JPY n'utilisent pas de décimales
        $zeroDecimalCurrencies = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

        if (in_array(strtoupper($currency), $zeroDecimalCurrencies)) {
            return (int) $floatAmount;
        }

        return (int) ($floatAmount * 100);
    }

    /**
     * Récupère les informations d'un produit depuis Stripe
     */
    public function getProduct(string $productId): \Stripe\Product
    {
        return $this->stripe->products->retrieve($productId);
    }

    /**
     * Récupère les informations d'un prix depuis Stripe
     */
    public function getPrice(string $priceId): \Stripe\Price
    {
        return $this->stripe->prices->retrieve($priceId);
    }
}
