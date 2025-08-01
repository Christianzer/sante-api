<?php

namespace App\Service;

use App\Entity\Clinician;
use App\Entity\Subscription;
use App\Entity\SubscriptionPlan;
use Stripe\StripeClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class SubscriptionStripeService
{
    private StripeClient $stripe;

    public function __construct(
        #[Autowire('%env(STRIPE_SECRET_KEY)%')] string $stripeSecretKey
    ) {
        $this->stripe = new StripeClient($stripeSecretKey);
    }



    /**
     * Crée un client Stripe pour une sage-femme
     */
    public function createOrGetCustomer(Clinician $clinician): \Stripe\Customer
    {
        $user = $clinician->getUser();

        // Chercher un client existant par email
        $customers = $this->stripe->customers->search([
            'query' => "email:'{$user->getEmail()}'",
        ]);

        if ($customers->data) {
            return $customers->data[0];
        }

        // Créer un nouveau client
        return $this->stripe->customers->create([
            'email' => $user->getEmail(),
            'name' => $user->getFirstName() . ' ' . $user->getLastName(),
            'phone' => $user->getPhone(),
            'metadata' => [
                'clinician_id' => $clinician->getId(),
                'user_id' => $user->getId(),
                'inami_number' => $clinician->getInamiNumber(),
            ],
        ]);
    }

    /**
     * Crée un abonnement Stripe
     */
    public function createSubscription(
        Clinician $clinician,
        SubscriptionPlan $plan,
        bool $useTrialPeriod = true
    ): \Stripe\Subscription {

        $customer = $this->createOrGetCustomer($clinician);



        $subscriptionData = [
            'customer' => $customer->id,
            'items' => [
                [
                    'price' => $plan->getStripePriceId(),
                ],
            ],
            'metadata' => [
                'clinician_id' => $clinician->getId(),
                'plan_id' => $plan->getId(),
                'plan_type' => $plan->getBillingInterval(),
            ],
            'expand' => ['latest_invoice.payment_intent'],
        ];


        // Ajouter la période d'essai si demandée et disponible
        if ($useTrialPeriod && $plan->getTrialPeriodDays() > 0) {
            $trialEnd = new \DateTime();
            $trialEnd->add(new \DateInterval('P' . $plan->getTrialPeriodDays() . 'D'));
            $subscriptionData['trial_end'] = $trialEnd->getTimestamp();
        }




        return $this->stripe->subscriptions->create($subscriptionData);
    }

    /**
     * Met à jour un abonnement Stripe
     */
    public function updateSubscription(
        string $stripeSubscriptionId,
        ?SubscriptionPlan $newPlan = null
    ): \Stripe\Subscription {
        $updateData = [];

        // Changer de plan
        if ($newPlan) {
            $subscription = $this->stripe->subscriptions->retrieve($stripeSubscriptionId);
            $updateData['items'] = [
                [
                    'id' => $subscription->items->data[0]->id,
                    'price' => $newPlan->getStripePriceId(),
                ],
            ];
            $updateData['proration_behavior'] = 'create_prorations';
        }

        return $this->stripe->subscriptions->update($stripeSubscriptionId, $updateData);
    }

    /**
     * Annule un abonnement Stripe
     */
    public function cancelSubscription(
        string $stripeSubscriptionId,
        bool $immediately = false,
        ?string $cancelReason = null
    ): \Stripe\Subscription {
        if ($immediately) {
            return $this->stripe->subscriptions->cancel($stripeSubscriptionId, [
                'cancellation_details' => [
                    'comment' => $cancelReason,
                ],
            ]);
        } else {
            return $this->stripe->subscriptions->update($stripeSubscriptionId, [
                'cancel_at_period_end' => true,
                'cancellation_details' => [
                    'comment' => $cancelReason,
                ],
            ]);
        }
    }

    /**
     * Réactive un abonnement annulé (seulement si cancel_at_period_end = true)
     */
    public function reactivateSubscription(string $stripeSubscriptionId): \Stripe\Subscription
    {
        return $this->stripe->subscriptions->update($stripeSubscriptionId, [
            'cancel_at_period_end' => false,
        ]);
    }

    /**
     * Attache une méthode de paiement à un client
     */
    public function attachPaymentMethod(string $customerId, string $paymentMethodId): \Stripe\PaymentMethod
    {
        return $this->stripe->paymentMethods->attach($paymentMethodId, [
            'customer' => $customerId,
        ]);
    }

    /**
     * Récupère les méthodes de paiement d'un client
     */
    public function getCustomerPaymentMethods(string $customerId): array
    {
        $paymentMethods = $this->stripe->paymentMethods->all([
            'customer' => $customerId,
            'type' => 'card',
        ]);

        return $paymentMethods->data;
    }

    /**
     * Récupère un abonnement depuis Stripe
     */
    public function getSubscription(string $stripeSubscriptionId): \Stripe\Subscription
    {
        return $this->stripe->subscriptions->retrieve($stripeSubscriptionId, [
            'expand' => ['latest_invoice', 'customer', 'default_payment_method'],
        ]);
    }

    /**
     * Récupère les factures d'un abonnement
     */
    public function getSubscriptionInvoices(string $stripeSubscriptionId, int $limit = 10): array
    {
        $invoices = $this->stripe->invoices->all([
            'subscription' => $stripeSubscriptionId,
            'limit' => $limit,
        ]);

        return $invoices->data;
    }

    /**
     * Crée une facture immédiate (utile pour les changements de plan)
     */
    public function createInvoice(string $customerId): \Stripe\Invoice
    {
        return $this->stripe->invoices->create([
            'customer' => $customerId,
            'auto_advance' => true,
        ]);
    }

    /**
     * Applique un remboursement
     */
    public function refundPayment(string $paymentIntentId, ?int $amount = null): \Stripe\Refund
    {
        $refundData = [
            'payment_intent' => $paymentIntentId,
        ];

        if ($amount) {
            $refundData['amount'] = $amount;
        }

        return $this->stripe->refunds->create($refundData);
    }

    /**
     * Valide un coupon
     */
    public function validateCoupon(string $couponCode): ?\Stripe\Coupon
    {
        try {
            $coupon = $this->stripe->coupons->retrieve($couponCode);
            return $coupon->valid ? $coupon : null;
        } catch (\Stripe\Exception\InvalidRequestException $e) {
            return null;
        }
    }

    /**
     * Synchronise le statut d'un abonnement depuis Stripe
     */
    public function syncSubscriptionStatus(Subscription $subscription): Subscription
    {
        if (!$subscription->getStripeSubscriptionId()) {
            return $subscription;
        }

        try {
            $stripeSubscription = $this->getSubscription($subscription->getStripeSubscriptionId());

            // Mapper les statuts Stripe vers nos statuts
            $statusMapping = [
                'active' => Subscription::STATUS_ACTIVE,
                'past_due' => Subscription::STATUS_PAST_DUE,
                'unpaid' => Subscription::STATUS_UNPAID,
                'canceled' => Subscription::STATUS_CANCELED,
                'incomplete' => Subscription::STATUS_INCOMPLETE,
                'trialing' => Subscription::STATUS_TRIALING,
            ];

            $newStatus = $statusMapping[$stripeSubscription->status] ?? $subscription->getStatus();
            $subscription->setStatus($newStatus);

            // Mettre à jour les dates
            if ($stripeSubscription->trial_end) {
                $subscription->setTrialEndDate(
                    (new \DateTime())->setTimestamp($stripeSubscription->trial_end)
                );
            }

            if ($stripeSubscription->canceled_at) {
                $subscription->setCanceledAt(
                    (new \DateTime())->setTimestamp($stripeSubscription->canceled_at)
                );
            }

            // Mettre à jour la date de fin si l'abonnement est configuré pour s'annuler
            if ($stripeSubscription->cancel_at) {
                $subscription->setEndDate(
                    (new \DateTime())->setTimestamp($stripeSubscription->cancel_at)
                );
            }

        } catch (\Stripe\Exception\ApiErrorException $e) {
            // Log l'erreur mais ne pas faire planter l'application
            error_log('Erreur lors de la synchronisation Stripe: ' . $e->getMessage());
        }

        return $subscription;
    }
}
