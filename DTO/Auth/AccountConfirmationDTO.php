<?php

namespace App\DTO\Auth;


use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Serializer\Annotation\Groups;
use OpenApi\Attributes as OA;

#[OA\Schema(
    title: 'Account Confirmation',
    description: 'Données pour confirmer un compte utilisateur',
    type: 'object'
)]
class AccountConfirmationDTO
{
    #[Assert\NotBlank(message: 'Le token de confirmation est obligatoire')]
    #[Assert\Length(
        min: 10,
        max: 255,
        minMessage: 'Le token de confirmation semble invalide (trop court)',
        maxMessage: 'Le token de confirmation semble invalide (trop long)'
    )]
    #[Groups(['account:confirmation'])]
    #[OA\Property(
        description: 'Token de confirmation envoyé par email',
        example: 'abcd1234efgh5678ijkl9012mnop3456qrst7890'
    )]
    public ?string $confirmationToken = null;
}
