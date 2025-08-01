<?php

namespace App\DTO\Auth;

use Symfony\Component\Validator\Constraints as Assert;
use OpenApi\Attributes as OA;

#[OA\Schema(
    title: 'User Login',
    description: 'Données de connexion utilisateur',
    type: 'object'
)]
class LoginDTO
{
    #[Assert\NotBlank(message: 'L\'adresse email est obligatoire', groups: ['login'])]
    #[Assert\Email(message: 'Veuillez saisir une adresse email valide', groups: ['login'])]
    #[OA\Property(
        description: 'Adresse email de l\'utilisateur',
        example: 'utilisateur@exemple.com'
    )]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'Le mot de passe est obligatoire', groups: ['login'])]
    #[OA\Property(
        description: 'Mot de passe de l\'utilisateur',
        example: 'MotDePasse123'
    )]
    public ?string $password = null;

    public function __construct(
        ?string $email = null,
        ?string $password = null,
    )
    {
        $this->email = $email;
        $this->password = $password;
    }
}
