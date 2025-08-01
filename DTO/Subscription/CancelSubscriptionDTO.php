<?php

namespace App\DTO\Subscription;
use Symfony\Component\Validator\Constraints as Assert;
class CancelSubscriptionDTO
{
    #[Assert\Choice(
        choices: ['immediately', 'at_period_end'],
        message: 'Le type d\'annulation doit être "immediately" ou "at_period_end"'
    )]
    public string $cancelType = 'at_period_end';

    #[Assert\Length(max: 500, maxMessage: 'La raison ne peut pas dépasser {{ limit }} caractères')]
    public ?string $cancelReason = null;

    public bool $refund = false;

    public function getCancelType(): string
    {
        return $this->cancelType;
    }

    public function setCancelType(string $cancelType): self
    {
        $this->cancelType = $cancelType;
        return $this;
    }

    public function getCancelReason(): ?string
    {
        return $this->cancelReason;
    }

    public function setCancelReason(?string $cancelReason): self
    {
        $this->cancelReason = $cancelReason;
        return $this;
    }

    public function getRefund(): bool
    {
        return $this->refund;
    }

    public function setRefund(bool $refund): self
    {
        $this->refund = $refund;
        return $this;
    }
}
