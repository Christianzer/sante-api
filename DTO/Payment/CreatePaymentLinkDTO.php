<?php

namespace App\DTO\Payment;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * DTO pour créer un Payment Link Stripe
 */
class CreatePaymentLinkDTO
{
    #[Assert\NotBlank(message: 'L\'ID de l\'abonnement est obligatoire')]
    #[Assert\Positive(message: 'L\'ID de l\'abonnement doit être positif')]
    public ?int $subscriptionId = null;


    #[Assert\Url(message: 'L\'URL de succès doit être valide')]
    public ?string $successUrl = null;

    #[Assert\Url(message: 'L\'URL d\'annulation doit être valide')]
    public ?string $cancelUrl = null;


    public ?int $expiresInDays = 30;

    public function getSubscriptionId(): ?int
    {
        return $this->subscriptionId;
    }

    public function setSubscriptionId(?int $subscriptionId): self
    {
        $this->subscriptionId = $subscriptionId;
        return $this;
    }

    public function getSuccessUrl(): ?string
    {
        return $this->successUrl;
    }

    public function setSuccessUrl(?string $successUrl): self
    {
        $this->successUrl = $successUrl;
        return $this;
    }

    public function getCancelUrl(): ?string
    {
        return $this->cancelUrl;
    }

    public function setCancelUrl(?string $cancelUrl): self
    {
        $this->cancelUrl = $cancelUrl;
        return $this;
    }


    public function getExpiresInDays(): ?int
    {
        return $this->expiresInDays;
    }

    public function setExpiresInDays(?int $expiresInDays): self
    {
        $this->expiresInDays = $expiresInDays;
        return $this;
    }

    /**
     * Calcule le montant en centimes pour Stripe
     */
    public function getAmountInCents($amont): int
    {
        return (int) ((float) $amont * 100);
    }
}
