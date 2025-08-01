<?php

namespace App\DTO\Payment;
use Symfony\Component\Validator\Constraints as Assert;
class UpdatePaymentDTO
{
    #[Assert\NotBlank(message: 'Le statut est requis')]
    #[Assert\Choice(
        choices: ['pending', 'succeeded', 'failed', 'cancelled', 'refunded'],
        message: 'Statut invalide'
    )]
    public ?string $status = null;

    public ?string $failureReason = null;

    public ?string $stripePaymentIntentId = null;

    public function __construct(
        ?string $status = null,
        ?string $failureReason = null,
        ?string $stripePaymentIntentId = null
    ) {
        $this->status = $status;
        $this->failureReason = $failureReason;
        $this->stripePaymentIntentId = $stripePaymentIntentId;
    }
}
