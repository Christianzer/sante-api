<?php

namespace App\DTO\Subscription;
use Symfony\Component\Validator\Constraints as Assert;
class CreateSubscriptionDTO
{
    #[Assert\NotBlank(message: 'L\'ID de la sage-femme est obligatoire')]
    #[Assert\Positive(message: 'L\'ID de la sage-femme doit être positif')]
    public ?int $clinicianId = null;

    #[Assert\NotBlank(message: 'L\'ID du plan d\'abonnement est obligatoire')]
    #[Assert\Positive(message: 'L\'ID du plan doit être positif')]
    public ?int $subscriptionPlanId = null;


    #[Assert\Choice(
        choices: ['EUR', 'USD'],
        message: 'La devise doit être EUR ou USD'
    )]
    public string $currency = 'EUR';

    public ?string $stripePaymentMethodId = null;

    public ?string $couponCode = null;

    public bool $useTrialPeriod = true;

    public function getClinicianId(): ?int
    {
        return $this->clinicianId;
    }

    public function setClinicianId(?int $clinicianId): self
    {
        $this->clinicianId = $clinicianId;
        return $this;
    }

    public function getSubscriptionPlanId(): ?int
    {
        return $this->subscriptionPlanId;
    }

    public function setSubscriptionPlanId(?int $subscriptionPlanId): self
    {
        $this->subscriptionPlanId = $subscriptionPlanId;
        return $this;
    }


    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): self
    {
        $this->currency = strtoupper($currency);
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

    public function getCouponCode(): ?string
    {
        return $this->couponCode;
    }

    public function setCouponCode(?string $couponCode): self
    {
        $this->couponCode = $couponCode;
        return $this;
    }

    public function getUseTrialPeriod(): bool
    {
        return $this->useTrialPeriod;
    }

    public function setUseTrialPeriod(bool $useTrialPeriod): self
    {
        $this->useTrialPeriod = $useTrialPeriod;
        return $this;
    }
}
