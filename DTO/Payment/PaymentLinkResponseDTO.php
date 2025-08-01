<?php

namespace App\DTO\Payment;

class PaymentLinkResponseDTO
{
    public function __construct(
        public int $id,
        public string $amount,
        public string $currency,
        public string $status,
        public string $paymentLinkUrl,
        public ?string $stripePaymentLinkId = null,
        public ?string $paymentDate = null,
        public ?string $failureReason = null
    ) {}

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'status' => $this->status,
            'payment_link_url' => $this->paymentLinkUrl,
            'stripe_payment_link_id' => $this->stripePaymentLinkId,
            'payment_date' => $this->paymentDate,
            'failure_reason' => $this->failureReason
        ];
    }
}
