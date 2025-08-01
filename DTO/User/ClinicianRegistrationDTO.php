<?php

namespace App\DTO\User;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use App\State\Users\HealthcareProviderRegistrationProcessor;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Serializer\Annotation\Groups;
use OpenApi\Attributes as OA;

#[ApiResource(
    shortName: 'HealthcareProviderRegistration',
    operations: [
        new Post(
            uriTemplate: '/auth/register/midwife',
            status: 201,
            description: 'Inscription d\'un professionnel de santé (sage-femme)',
            output: false,
            processor: HealthcareProviderRegistrationProcessor::class
        )
    ],
    normalizationContext: ['groups' => ['user:read', 'midwife:read']],
    denormalizationContext: ['groups' => ['clinician:registration']]
)]
#[OA\Schema(
    title: 'Healthcare Provider Registration',
    description: 'Données d\'inscription pour un professionnel de santé',
    type: 'object'
)]
class ClinicianRegistrationDTO
{
    #[Assert\NotBlank(message: 'L\'adresse email est obligatoire')]
    #[Assert\Email(message: 'Veuillez saisir une adresse email valide')]
    #[Assert\Length(
        max: 180,
        maxMessage: 'L\'adresse email ne peut pas dépasser {{ limit }} caractères'
    )]
    #[Groups(['clinician:registration'])]
    #[OA\Property(
        description: 'Adresse email professionnelle',
        example: 'professionnel@exemple.com'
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
    #[Groups(['clinician:registration'])]
    #[OA\Property(
        description: 'Mot de passe sécurisé',
        example: 'MotDePasse123'
    )]
    public ?string $password = null;

    #[Assert\NotBlank(message: 'La confirmation du mot de passe est obligatoire')]
    #[Groups(['clinician:registration'])]
    #[OA\Property(
        description: 'Confirmation du mot de passe',
        example: 'MotDePasse123'
    )]
    public ?string $confirmPassword = null;

    #[Assert\NotBlank(message: 'Le prénom est obligatoire')]
    #[Assert\Length(min: 2, max: 100)]
    #[Assert\Regex(
        pattern: '/^[a-zA-ZÀ-ÿ\s\-\']+$/',
        message: 'Le prénom ne peut contenir que des lettres, espaces, tirets et apostrophes'
    )]
    #[Groups(['clinician:registration'])]
    #[OA\Property(description: 'Prénom du professionnel', example: 'Sophie')]
    public ?string $firstName = null;

    #[Assert\NotBlank(message: 'Le nom de famille est obligatoire')]
    #[Assert\Length(min: 2, max: 100)]
    #[Assert\Regex(
        pattern: '/^[a-zA-ZÀ-ÿ\s\-\']+$/',
        message: 'Le nom de famille ne peut contenir que des lettres, espaces, tirets et apostrophes'
    )]
    #[Groups(['clinician:registration'])]
    #[OA\Property(description: 'Nom de famille du professionnel', example: 'Martin')]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'Le numéro de téléphone est obligatoire')]
    #[Assert\Regex(
        pattern: '/^(\+\d{1,3}[- ]?)?\d{8,14}$/',
        message: 'Veuillez saisir un numéro de téléphone valide (exemple: +32123456789)'
    )]
    #[Groups(['clinician:registration'])]
    #[OA\Property(description: 'Numéro de téléphone professionnel', example: '+32123456789')]
    public ?string $phone = null;

    #[Assert\NotBlank(message: 'L\'adresse du cabinet/lieu d\'exercice est obligatoire')]
    #[Assert\Length(max: 500)]
    #[Groups(['clinician:registration'])]
    #[OA\Property(description: 'Adresse du cabinet ou lieu d\'exercice', example: '456 Avenue des Tilleuls')]
    public ?string $address = null;

    #[Assert\NotBlank(message: 'Le code postal est obligatoire')]
    #[Assert\Length(min: 4, max: 20)]
    #[Assert\Regex(
        pattern: '/^[0-9A-Za-z\s\-]+$/',
        message: 'Le code postal contient des caractères non valides'
    )]
    #[Groups(['clinician:registration'])]
    #[OA\Property(description: 'Code postal du lieu d\'exercice', example: '1050')]
    public ?string $postalCode = null;

    #[Assert\Type(type: 'integer')]
    #[Groups(['clinician:registration'])]
    #[OA\Property(description: 'ID de la ville d\'exercice', example: 2)]
    public ?int $cityId = null;

    #[Assert\NotBlank(message: 'Le numéro d\'identification professionnelle est obligatoire')]
    #[Assert\Length(
        min: 5,
        max: 50,
        minMessage: 'Le numéro d\'identification doit contenir au moins {{ limit }} caractères',
        maxMessage: 'Le numéro d\'identification ne peut pas dépasser {{ limit }} caractères'
    )]
    #[Groups(['clinician:registration'])]
    #[OA\Property(
        description: 'Numéro d\'identification professionnelle (INAMI, RPPS, etc.)',
        example: '12345678901'
    )]
    public ?string $professionalId = null;

    #[Assert\NotBlank(message: 'Veuillez spécifier au moins une langue parlée')]
    #[Assert\Count(min: 1, minMessage: 'Vous devez parler au moins une langue')]
    #[Assert\All([
        new Assert\Choice(
            choices: ['fr', 'en', 'nl', 'de', 'es'],
            message: 'Langue non supportée'
        )
    ])]
    #[Groups(['clinician:registration'])]
    #[OA\Property(
        description: 'Langues parlées',
        type: 'array',
        items: new OA\Items(type: 'string', enum: ['fr', 'en', 'nl', 'de', 'es']),
        example: ['fr', 'en']
    )]
    public array $languages = ['fr'];

    #[Assert\All([
        new Assert\Choice(
            choices: [
                'postnatal', 'prenatal', 'breastfeeding', 'birth_preparation',
                'baby_care', 'postpartum_depression', 'high_risk_pregnancy',
                'home_birth', 'water_birth', 'perinatal_psychology'
            ],
            message: 'Spécialité non reconnue'
        )
    ])]
    #[Groups(['clinician:registration'])]
    #[OA\Property(
        description: 'Spécialités du professionnel',
        type: 'array',
        items: new OA\Items(type: 'string'),
        example: ['postnatal', 'breastfeeding']
    )]
    public array $specialties = [];

    #[Assert\Choice(
        choices: ['fr', 'en', 'nl', 'de', 'es'],
        message: 'Langue non supportée'
    )]
    #[Groups(['clinician:registration'])]
    #[OA\Property(description: 'Langue préférée pour l\'interface', example: 'fr')]
    public string $preferredLanguage = 'fr';
}
