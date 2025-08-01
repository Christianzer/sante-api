<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Delete;
use App\Repository\TimeSlotRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use OpenApi\Attributes as OA;

#[ORM\Entity(repositoryClass: TimeSlotRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(
            description: 'Récupère la liste des créneaux horaires',
            security: "is_granted('ROLE_PROVIDER') or is_granted('ROLE_ADMIN')"
        ),
        new Get(
            description: 'Récupère un créneau horaire spécifique',
            security: "is_granted('ROLE_ADMIN') or (is_granted('ROLE_PROVIDER') and user === object.getProvider())"
        ),
        new Post(
            description: 'Créer un nouveau créneau horaire',
            security: "is_granted('ROLE_PROVIDER')"
        ),
        new Put(
            description: 'Modifier un créneau horaire',
            security: "is_granted('ROLE_ADMIN') or (is_granted('ROLE_PROVIDER') and user === object.getProvider())"
        ),
        new Delete(
            description: 'Supprimer un créneau horaire',
            security: "is_granted('ROLE_ADMIN') or (is_granted('ROLE_PROVIDER') and user === object.getProvider())"
        )
    ],
    normalizationContext: ['groups' => ['timeslot:read']],
    denormalizationContext: ['groups' => ['timeslot:write']]
)]
#[OA\Schema(
    title: 'TimeSlot',
    description: 'Créneau horaire pour les rendez-vous',
    type: 'object'
)]
class TimeSlot
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['timeslot:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'timeSlots')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private ?User $provider = null;

    #[ORM\Column(type: Types::DATE_MUTABLE)]
    #[Assert\NotBlank(message: 'La date est obligatoire')]
    #[Assert\GreaterThanOrEqual('today', message: 'La date ne peut pas être dans le passé')]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private ?\DateTimeInterface $date = null;

    #[ORM\Column(type: Types::TIME_MUTABLE)]
    #[Assert\NotBlank(message: 'L\'heure de début est obligatoire')]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private ?\DateTimeInterface $startTime = null;

    #[ORM\Column(type: Types::TIME_MUTABLE)]
    #[Assert\NotBlank(message: 'L\'heure de fin est obligatoire')]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private ?\DateTimeInterface $endTime = null;

    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\NotBlank(message: 'La durée est obligatoire')]
    #[Assert\PositiveOrZero(message: 'La durée doit être positive')]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private ?int $duration = 30; // en minutes

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: ['available', 'booked', 'unavailable', 'blocked'])]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private ?string $status = 'available';

    #[ORM\Column(length: 50)]
    #[Assert\Choice(choices: ['consultation', 'home_visit', 'emergency', 'preparation_course', 'postpartum_visit', 'other'])]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private ?string $appointmentType = 'consultation';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private ?string $notes = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private ?string $price = null;

    #[ORM\Column(length: 3)]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private string $currency = 'EUR';

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private bool $isRecurring = false;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: ['daily', 'weekly', 'monthly'])]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private ?string $recurringPattern = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private ?\DateTimeInterface $recurringUntil = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private ?array $recurringDays = []; // [1,2,3,4,5] pour lundi-vendredi

    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\PositiveOrZero]
    #[Groups(['timeslot:read', 'timeslot:write'])]
    private int $maxBookings = 1;

    #[ORM\Column(type: Types::INTEGER)]
    #[Groups(['timeslot:read'])]
    private int $currentBookings = 0;

    public function __construct()
    {
        $this->recurringDays = [];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProvider(): ?User
    {
        return $this->provider;
    }

    public function setProvider(?User $provider): static
    {
        $this->provider = $provider;
        return $this;
    }

    public function getDate(): ?\DateTimeInterface
    {
        return $this->date;
    }

    public function setDate(\DateTimeInterface $date): static
    {
        $this->date = $date;
        return $this;
    }

    public function getStartTime(): ?\DateTimeInterface
    {
        return $this->startTime;
    }

    public function setStartTime(\DateTimeInterface $startTime): static
    {
        $this->startTime = $startTime;
        return $this;
    }

    public function getEndTime(): ?\DateTimeInterface
    {
        return $this->endTime;
    }

    public function setEndTime(\DateTimeInterface $endTime): static
    {
        $this->endTime = $endTime;
        return $this;
    }

    public function getDuration(): ?int
    {
        return $this->duration;
    }

    public function setDuration(int $duration): static
    {
        $this->duration = $duration;
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;
        return $this;
    }

    public function getAppointmentType(): ?string
    {
        return $this->appointmentType;
    }

    public function setAppointmentType(string $appointmentType): static
    {
        $this->appointmentType = $appointmentType;
        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;
        return $this;
    }

    public function getPrice(): ?string
    {
        return $this->price;
    }

    public function setPrice(?string $price): static
    {
        $this->price = $price;
        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $this->currency = strtoupper($currency);
        return $this;
    }

    public function getIsRecurring(): bool
    {
        return $this->isRecurring;
    }

    public function setIsRecurring(bool $isRecurring): static
    {
        $this->isRecurring = $isRecurring;
        return $this;
    }

    public function getRecurringPattern(): ?string
    {
        return $this->recurringPattern;
    }

    public function setRecurringPattern(?string $recurringPattern): static
    {
        $this->recurringPattern = $recurringPattern;
        return $this;
    }

    public function getRecurringUntil(): ?\DateTimeInterface
    {
        return $this->recurringUntil;
    }

    public function setRecurringUntil(?\DateTimeInterface $recurringUntil): static
    {
        $this->recurringUntil = $recurringUntil;
        return $this;
    }

    public function getRecurringDays(): ?array
    {
        return $this->recurringDays;
    }

    public function setRecurringDays(?array $recurringDays): static
    {
        $this->recurringDays = $recurringDays ?? [];
        return $this;
    }

    public function getMaxBookings(): int
    {
        return $this->maxBookings;
    }

    public function setMaxBookings(int $maxBookings): static
    {
        $this->maxBookings = $maxBookings;
        return $this;
    }

    public function getCurrentBookings(): int
    {
        return $this->currentBookings;
    }

    public function setCurrentBookings(int $currentBookings): static
    {
        $this->currentBookings = $currentBookings;
        return $this;
    }

    // Méthodes utilitaires

    public function isAvailable(): bool
    {
        return $this->status === 'available' && $this->currentBookings < $this->maxBookings;
    }

    public function isFullyBooked(): bool
    {
        return $this->currentBookings >= $this->maxBookings;
    }


    public function getRemainingSlots(): int
    {
        return max(0, $this->maxBookings - $this->currentBookings);
    }

    #[Assert\IsTrue(message: 'L\'heure de fin doit être après l\'heure de début')]
    public function isValidTimeRange(): bool
    {
        if (!$this->startTime || !$this->endTime) {
            return true; // Let other validators handle null values
        }

        return $this->endTime > $this->startTime;
    }

    #[Assert\IsTrue(message: 'Les paramètres de récurrence sont obligatoires pour un créneau récurrent')]
    public function hasValidRecurringSettings(): bool
    {
        if (!$this->isRecurring) {
            return true;
        }

        return $this->recurringPattern !== null && $this->recurringUntil !== null;
    }
}
