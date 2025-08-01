<?php

namespace App\DTO\Payment;

class StripeWebhookDTO
{
    public ?string $eventType = null;
    public ?string $paymentIntentId = null;
    public ?string $status = null;
    public ?float $amount = null;
    public ?string $currency = null;
    public ?string $failureReason = null;
    public array $metadata = [];

    public function __construct(array $data = [])
    {
        $this->eventType = $data['type'] ?? null;
        $this->paymentIntentId = $data['data']['object']['id'] ?? null;
        $this->status = $data['data']['object']['status'] ?? null;
        $this->amount = isset($data['data']['object']['amount'])
            ? (float) ($data['data']['object']['amount'] / 100)
            : null;
        $this->currency = strtoupper($data['data']['object']['currency'] ?? '');
        $this->failureReason = $data['data']['object']['last_payment_error']['message'] ?? null;
        $this->metadata = $data['data']['object']['metadata'] ?? [];
    }

    public function isPaymentSucceeded(): bool
    {
        return $this->eventType === 'payment_intent.succeeded';
    }

    public function isPaymentFailed(): bool
    {
        return $this->eventType === 'payment_intent.payment_failed';
    }

    public function isPaymentCanceled(): bool
    {
        return $this->eventType === 'payment_intent.canceled';
    }
}
