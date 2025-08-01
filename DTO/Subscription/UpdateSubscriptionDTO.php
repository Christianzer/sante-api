<?php

namespace App\DTO\Subscription;
use Symfony\Component\Validator\Constraints as Assert;
class UpdateSubscriptionDTO
{
    #[Assert\Positive(message: 'L\'ID du plan doit être positif')]
    public ?int $subscriptionPlanId = null;

    public ?string $stripePaymentMethodId = null;

    #[Assert\Choice(
        choices: ['active', 'canceled', 'past_due', 'unpaid', 'incomplete', 'trialing'],
        message: 'Statut invalide'
    )]
    public ?string $status = null;

    public ?string $couponCode = null;

    public function getSubscriptionPlanId(): ?int
    {
        return $this->subscriptionPlanId;
    }

    public function setSubscriptionPlanId(?int $subscriptionPlanId): self
    {
        $this->subscriptionPlanId = $subscriptionPlanId;
        return $this;
    }

    public function getStripePaymentMethodId(): ?string
    {
        return $this->stripePaymentMethodId;
    }

    public function setStripePaymentMethodId(?string $stripePaymentMethodId): self
    {
        $this->stripePaymentMethodId = $stripePaymentMethodId;
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(?string $status): self
    {
        $this->status = $status;
        return $this;
    }

    public function getCouponCode(): ?string
    {
        return $this->couponCode;
    }

    public function setCouponCode(?string $couponCode): self
    {
        $this->couponCode = $couponCode;
        return $this;
    }
}

