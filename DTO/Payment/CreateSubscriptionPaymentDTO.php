<?php

namespace App\DTO\Payment;
use Symfony\Component\Validator\Constraints as Assert;

class CreateSubscriptionPaymentDTO
{
    #[Assert\NotBlank(message: "Le subscription_id est requis")]
    #[Assert\Type(type: "integer", message: "Le subscription_id doit être un entier")]
    #[Assert\Positive(message: "Le subscription_id doit être positif")]
    public int $subscriptionId;

    public function __construct(array $data)
    {
        $this->subscriptionId = $data['subscription_id'] ?? 0;
    }
}
