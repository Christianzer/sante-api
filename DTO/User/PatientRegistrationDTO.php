<?php

namespace App\DTO\User;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Serializer\Annotation\Groups;
use OpenApi\Attributes as OA;

#[OA\Schema(
    title: 'Patient Registration',
    description: 'Données d\'inscription pour une patiente',
    type: 'object'
)]
class PatientRegistrationDTO
{
    #[Assert\NotBlank(message: 'L\'adresse email est obligatoire')]
    #[Assert\Email(message: 'Veuillez saisir une adresse email valide')]
    #[Assert\Length(
        max: 180,
        maxMessage: 'L\'adresse email ne peut pas dépasser {{ limit }} caractères'
    )]
    #[Groups(['patient:registration'])]
    #[OA\Property(
        description: 'Adresse email de la patiente',
        example: 'patiente@exemple.com'
    )]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'Le mot de passe est obligatoire')]
    #[Assert\Length(
        min: 8,
        max: 100,
        minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères',
        maxMessage: 'Le mot de passe ne peut pas dépasser {{ limit }} caractères'
    )]
    #[Assert\Regex(
        pattern: '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/',
        message: 'Le mot de passe doit contenir au moins une minuscule, une majuscule et un chiffre'
    )]
    #[Groups(['patient:registration'])]
    #[OA\Property(
        description: 'Mot de passe (minimum 8 caractères avec minuscule, majuscule et chiffre)',
        example: 'MotDePasse123'
    )]
    public ?string $password = null;

    #[Assert\NotBlank(message: 'La confirmation du mot de passe est obligatoire')]
    #[Groups(['patient:registration'])]
    #[OA\Property(
        description: 'Confirmation du mot de passe',
        example: 'MotDePasse123'
    )]
    public ?string $confirmPassword = null;

    #[Assert\NotBlank(message: 'Le prénom est obligatoire')]
    #[Assert\Length(
        min: 2,
        max: 100,
        minMessage: 'Le prénom doit contenir au moins {{ limit }} caractères',
        maxMessage: 'Le prénom ne peut pas dépasser {{ limit }} caractères'
    )]
    #[Assert\Regex(
        pattern: '/^[a-zA-ZÀ-ÿ\s\-\']+$/',
        message: 'Le prénom ne peut contenir que des lettres, espaces, tirets et apostrophes'
    )]
    #[Groups(['patient:registration'])]
    #[OA\Property(description: 'Prénom de la patiente', example: 'Marie')]
    public ?string $firstName = null;

    #[Assert\NotBlank(message: 'Le nom de famille est obligatoire')]
    #[Assert\Length(
        min: 2,
        max: 100,
        minMessage: 'Le nom de famille doit contenir au moins {{ limit }} caractères',
        maxMessage: 'Le nom de famille ne peut pas dépasser {{ limit }} caractères'
    )]
    #[Assert\Regex(
        pattern: '/^[a-zA-ZÀ-ÿ\s\-\']+$/',
        message: 'Le nom de famille ne peut contenir que des lettres, espaces, tirets et apostrophes'
    )]
    #[Groups(['patient:registration'])]
    #[OA\Property(description: 'Nom de famille de la patiente', example: 'Dupont')]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'Le numéro de téléphone est obligatoire')]
    #[Assert\Regex(
        pattern: '/^(\+\d{1,3}[- ]?)?\d{8,14}$/',
        message: 'Veuillez saisir un numéro de téléphone valide (exemple: +32123456789)'
    )]
    #[Groups(['patient:registration'])]
    #[OA\Property(description: 'Numéro de téléphone', example: '+32123456789')]
    public ?string $phone = null;

    #[Assert\NotBlank(message: 'L\'adresse est obligatoire')]
    #[Assert\Length(
        max: 500,
        maxMessage: 'L\'adresse ne peut pas dépasser {{ limit }} caractères'
    )]
    #[Groups(['patient:registration'])]
    #[OA\Property(description: 'Adresse complète', example: '123 Rue de la Paix')]
    public ?string $address = null;

    #[Assert\NotBlank(message: 'Le code postal est obligatoire')]
    #[Assert\Length(
        min: 4,
        max: 20,
        minMessage: 'Le code postal doit contenir au moins {{ limit }} caractères',
        maxMessage: 'Le code postal ne peut pas dépasser {{ limit }} caractères'
    )]
    #[Assert\Regex(
        pattern: '/^[0-9A-Za-z\s\-]+$/',
        message: 'Le code postal contient des caractères non valides'
    )]
    #[Groups(['patient:registration'])]
    #[OA\Property(description: 'Code postal', example: '1000')]
    public ?string $postalCode = null;

    #[Assert\Type(
        type: 'integer',
        message: 'L\'identifiant de la ville doit être un nombre'
    )]
    #[OA\Property(description: 'ID de la ville', example: 1)]
    public ?int $cityId = null;

    #[Assert\Length(
        max: 500,
        maxMessage: 'Les détails d\'adresse ne peuvent pas dépasser {{ limit }} caractères'
    )]
    #[OA\Property(description: 'Détails supplémentaires de l\'adresse', example: 'Appartement 3B')]
    public ?string $addressDetails = null;

    #[Assert\Choice(
        choices: ['fr', 'en', 'nl', 'de', 'es'],
        message: 'La langue préférée doit être l\'une des suivantes: Français, Anglais, Néerlandais, Allemand, Espagnol'
    )]
    #[OA\Property(
        description: 'Langue préférée',
        enum: ['fr', 'en', 'nl', 'de', 'es'],
        example: 'fr'
    )]
    public string $preferredLanguage = 'fr';
}
