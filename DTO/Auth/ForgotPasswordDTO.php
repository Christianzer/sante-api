<?php

namespace App\DTO\Auth;

use Symfony\Component\Validator\Constraints as Assert;
use OpenApi\Attributes as OA;

#[OA\Schema(
    title: 'Forgot Password',
    description: 'Demande de réinitialisation de mot de passe',
    type: 'object'
)]
class ForgotPasswordDTO
{
    #[Assert\NotBlank(message: 'L\'adresse email est obligatoire', groups: ['forgot_password'])]
    #[Assert\Email(message: 'Veuillez saisir une adresse email valide', groups: ['forgot_password'])]
    #[OA\Property(
        description: 'Adresse email du compte à récupérer',
        example: 'utilisateur@exemple.com'
    )]
    public ?string $email = null;

}
