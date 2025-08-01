<?php

namespace App\DTO\Search;

use Symfony\Component\Validator\Constraints as Assert;
use OpenApi\Attributes as OA;

#[OA\Schema(
    title: 'Search Healthcare Providers',
    description: 'Critères de recherche pour les professionnels de santé',
    type: 'object'
)]
class SearchHealthcareProvidersDTO
{
    #[Assert\Length(min: 2, max: 100, groups: ['search:write'])]
    #[OA\Property(
        description: 'Adresse ou ville de recherche',
        example: 'Bruxelles, Belgique'
    )]
    public ?string $location = null;

    #[Assert\Type(type: 'float', groups: ['search:write'])]
    #[Assert\Range(min: -90, max: 90, groups: ['search:write'])]
    #[OA\Property(
        description: 'Latitude du point de recherche',
        example: 50.8503
    )]
    public ?float $latitude = null;

    #[Assert\Type(type: 'float', groups: ['search:write'])]
    #[Assert\Range(min: -180, max: 180, groups: ['search:write'])]
    #[OA\Property(
        description: 'Longitude du point de recherche',
        example: 4.3517
    )]
    public ?float $longitude = null;

    #[Assert\Type(type: 'integer', groups: ['search:write'])]
    #[Assert\Range(min: 1, max: 200, groups: ['search:write'])]
    #[OA\Property(
        description: 'Rayon de recherche en kilomètres',
        example: 25
    )]
    public ?int $radius = 25;

    #[Assert\Type(type: 'array')]
    #[Assert\All([
        new Assert\Choice(choices: [
            'prenatal_care',
            'birth_assistance',
            'postpartum_care',
            'breastfeeding_support',
            'preparation_courses',
            'home_visits',
            'emergency_care',
            'pregnancy_monitoring',
            'contraception_advice',
            'gynecological_care'
        ])
    ])]
    #[OA\Property(
        description: 'Spécialités recherchées',
        type: 'array',
        items: new OA\Items(type: 'string'),
        example: ['prenatal_care', 'birth_assistance']
    )]
    public array $specialties = [];

    #[Assert\Type(type: 'array')]
    #[Assert\All([
        new Assert\Choice(choices: ['fr', 'nl', 'de', 'en', 'es', 'it', 'ar'])
    ])]
    #[OA\Property(
        description: 'Langues parlées',
        type: 'array',
        items: new OA\Items(type: 'string'),
        example: ['fr', 'nl']
    )]
    public array $languages = [];

    #[Assert\Choice(choices: ['consultation', 'home_visit', 'both'])]
    #[OA\Property(
        description: 'Type de service souhaité',
        enum: ['consultation', 'home_visit', 'both'],
        example: 'both'
    )]
    public ?string $serviceType = 'both';

    #[Assert\Type(type: 'boolean')]
    #[OA\Property(
        description: 'Disponible immédiatement (dans les 24h)',
        example: false
    )]
    public bool $availableNow = false;

    #[Assert\Type(type: 'string')]
    #[Assert\DateTime]
    #[OA\Property(
        description: 'Date souhaitée pour le rendez-vous (format ISO 8601)',
        example: '2024-01-15T14:30:00+01:00'
    )]
    public ?string $preferredDate = null;

    #[Assert\Choice(choices: ['morning', 'afternoon', 'evening', 'any'])]
    #[OA\Property(
        description: 'Créneau horaire préféré',
        enum: ['morning', 'afternoon', 'evening', 'any'],
        example: 'afternoon'
    )]
    public ?string $timeSlot = 'any';

    #[Assert\Type(type: 'float')]
    #[Assert\Range(min: 0, max: 500)]
    #[OA\Property(
        description: 'Budget maximum par consultation',
        example: 80.00
    )]
    public ?float $maxPrice = null;

    #[Assert\Type(type: 'boolean')]
    #[OA\Property(
        description: 'Accepte les nouveaux patients',
        example: true
    )]
    public bool $acceptingNewPatients = true;

    #[Assert\Type(type: 'boolean')]
    #[OA\Property(
        description: 'Possède un abonnement actif',
        example: true
    )]
    public bool $activeSubscription = true;

    #[Assert\Choice(choices: ['rating', 'distance', 'price', 'availability'])]
    #[OA\Property(
        description: 'Critère de tri des résultats',
        enum: ['rating', 'distance', 'price', 'availability'],
        example: 'distance'
    )]
    public ?string $sortBy = 'distance';

    #[Assert\Choice(choices: ['asc', 'desc'])]
    #[OA\Property(
        description: 'Ordre de tri',
        enum: ['asc', 'desc'],
        example: 'asc'
    )]
    public ?string $sortOrder = 'asc';

    #[Assert\Type(type: 'integer')]
    #[Assert\Range(min: 1, max: 100)]
    #[OA\Property(
        description: 'Nombre de résultats par page',
        example: 20
    )]
    public int $limit = 20;

    #[Assert\Type(type: 'integer')]
    #[Assert\PositiveOrZero]
    #[OA\Property(
        description: 'Décalage pour la pagination',
        example: 0
    )]
    public int $offset = 0;

    #[Assert\Type(type: 'boolean')]
    #[OA\Property(
        description: 'Inclure les détails des créneaux disponibles',
        example: true
    )]
    public bool $includeTimeSlots = false;

    #[Assert\Type(type: 'boolean')]
    #[OA\Property(
        description: 'Inclure les avis et évaluations',
        example: true
    )]
    public bool $includeReviews = false;

    public function __construct()
    {
        $this->specialties = [];
        $this->languages = [];
    }

    public function hasLocationCriteria(): bool
    {
        return $this->location !== null ||
            ($this->latitude !== null && $this->longitude !== null);
    }

    public function getCoordinates(): ?array
    {
        if ($this->latitude !== null && $this->longitude !== null) {
            return ['lat' => $this->latitude, 'lng' => $this->longitude];
        }
        return null;
    }

    public function getPreferredDateTime(): ?\DateTime
    {
        if ($this->preferredDate) {
            try {
                return new \DateTime($this->preferredDate);
            } catch (\Exception $e) {
                return null;
            }
        }
        return null;
    }

    public function getTimeSlotHours(): ?array
    {
        return match ($this->timeSlot) {
            'morning' => ['start' => 6, 'end' => 12],
            'afternoon' => ['start' => 12, 'end' => 18],
            'evening' => ['start' => 18, 'end' => 22],
            default => null
        };
    }

    public function isEmergencySearch(): bool
    {
        return $this->availableNow &&
            in_array('emergency_care', $this->specialties);
    }
}
