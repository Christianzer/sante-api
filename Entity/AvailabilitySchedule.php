<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Delete;
use App\Repository\AvailabilityScheduleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use OpenApi\Attributes as OA;

#[ORM\Entity(repositoryClass: AvailabilityScheduleRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(
            description: 'Récupère les plannings de disponibilité',
            security: "is_granted('ROLE_PROVIDER') or is_granted('ROLE_ADMIN')"
        ),
        new Get(
            description: 'Récupère un planning spécifique',
            security: "is_granted('ROLE_ADMIN') or (is_granted('ROLE_PROVIDER') and user === object.getProvider())"
        ),
        new Post(
            description: 'Créer un nouveau planning',
            security: "is_granted('ROLE_PROVIDER')"
        ),
        new Put(
            description: 'Modifier un planning',
            security: "is_granted('ROLE_ADMIN') or (is_granted('ROLE_PROVIDER') and user === object.getProvider())"
        ),
        new Delete(
            description: 'Supprimer un planning',
            security: "is_granted('ROLE_ADMIN') or (is_granted('ROLE_PROVIDER') and user === object.getProvider())"
        )
    ],
    normalizationContext: ['groups' => ['schedule:read']],
    denormalizationContext: ['groups' => ['schedule:write']]
)]
#[OA\Schema(
    title: 'AvailabilitySchedule',
    description: 'Planning de disponibilité d\'un prestataire de soins',
    type: 'object'
)]
class AvailabilitySchedule
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['schedule:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'availabilitySchedules')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['schedule:read', 'schedule:write'])]
    private ?User $provider = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Le nom du planning est obligatoire')]
    #[Groups(['schedule:read', 'schedule:write'])]
    private ?string $name = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['schedule:read', 'schedule:write'])]
    private ?string $description = null;

    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\Range(notInRangeMessage: 'Le jour de la semaine doit être entre 1 (lundi) et 7 (dimanche)', min: 1, max: 7)]
    #[Groups(['schedule:read', 'schedule:write'])]
    private ?int $dayOfWeek = null; // 1=Lundi, 7=Dimanche

    #[ORM\Column(type: Types::TIME_MUTABLE)]
    #[Assert\NotBlank(message: 'L\'heure de début est obligatoire')]
    #[Groups(['schedule:read', 'schedule:write'])]
    private ?\DateTimeInterface $startTime = null;

    #[ORM\Column(type: Types::TIME_MUTABLE)]
    #[Assert\NotBlank(message: 'L\'heure de fin est obligatoire')]
    #[Groups(['schedule:read', 'schedule:write'])]
    private ?\DateTimeInterface $endTime = null;

    #[ORM\Column(type: Types::TIME_MUTABLE, nullable: true)]
    #[Groups(['schedule:read', 'schedule:write'])]
    private ?\DateTimeInterface $breakStartTime = null;

    #[ORM\Column(type: Types::TIME_MUTABLE, nullable: true)]
    #[Groups(['schedule:read', 'schedule:write'])]
    private ?\DateTimeInterface $breakEndTime = null;

    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\PositiveOrZero(message: 'La durée des créneaux doit être positive')]
    #[Groups(['schedule:read', 'schedule:write'])]
    private ?int $slotDuration = 30; // en minutes

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Assert\PositiveOrZero]
    #[Groups(['schedule:read', 'schedule:write'])]
    private ?int $bufferTime = null; // minutes entre les créneaux

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['schedule:read', 'schedule:write'])]
    private bool $isActive = true;

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['schedule:read', 'schedule:write'])]
    private bool $autoGenerateSlots = true;

    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\PositiveOrZero]
    #[Groups(['schedule:read', 'schedule:write'])]
    private int $advanceBookingDays = 30; // Combien de jours à l'avance générer les créneaux

    #[ORM\Column(type: Types::JSON)]
    #[Groups(['schedule:read', 'schedule:write'])]
    private array $appointmentTypes = []; // Types de rendez-vous autorisés

    #[ORM\Column(type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    #[Groups(['schedule:read', 'schedule:write'])]
    private ?string $defaultPrice = null;

    #[ORM\Column(length: 3)]
    #[Groups(['schedule:read', 'schedule:write'])]
    private string $currency = 'EUR';

    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\PositiveOrZero]
    #[Groups(['schedule:read', 'schedule:write'])]
    private int $maxSlotsPerDay = 20;

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['schedule:read', 'schedule:write'])]
    private bool $allowOnlineBooking = true;

    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\PositiveOrZero]
    #[Groups(['schedule:read', 'schedule:write'])]
    private int $minAdvanceHours = 2; // Nombre d'heures minimum avant de pouvoir réserver

    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\PositiveOrZero]
    #[Groups(['schedule:read', 'schedule:write'])]
    private int $maxAdvanceDays = 60; // Nombre de jours maximum à l'avance pour réserver

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['schedule:read', 'schedule:write'])]
    private ?\DateTimeInterface $validFrom = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['schedule:read', 'schedule:write'])]
    private ?\DateTimeInterface $validUntil = null;

    #[ORM\Column(type: Types::INTEGER)]
    #[Groups(['schedule:read', 'schedule:write'])]
    private int $priority = 1; // Priorité du planning (si plusieurs plannings se chevauchent)

    public function __construct()
    {
        $this->appointmentTypes = ['consultation', 'home_visit'];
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

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        return $this;
    }

    public function getDayOfWeek(): ?int
    {
        return $this->dayOfWeek;
    }

    public function setDayOfWeek(int $dayOfWeek): static
    {
        $this->dayOfWeek = $dayOfWeek;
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

    public function getBreakStartTime(): ?\DateTimeInterface
    {
        return $this->breakStartTime;
    }

    public function setBreakStartTime(?\DateTimeInterface $breakStartTime): static
    {
        $this->breakStartTime = $breakStartTime;
        return $this;
    }

    public function getBreakEndTime(): ?\DateTimeInterface
    {
        return $this->breakEndTime;
    }

    public function setBreakEndTime(?\DateTimeInterface $breakEndTime): static
    {
        $this->breakEndTime = $breakEndTime;
        return $this;
    }

    public function getSlotDuration(): ?int
    {
        return $this->slotDuration;
    }

    public function setSlotDuration(int $slotDuration): static
    {
        $this->slotDuration = $slotDuration;
        return $this;
    }

    public function getBufferTime(): ?int
    {
        return $this->bufferTime;
    }

    public function setBufferTime(?int $bufferTime): static
    {
        $this->bufferTime = $bufferTime;
        return $this;
    }

    public function getIsActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;
        return $this;
    }

    public function getAutoGenerateSlots(): bool
    {
        return $this->autoGenerateSlots;
    }

    public function setAutoGenerateSlots(bool $autoGenerateSlots): static
    {
        $this->autoGenerateSlots = $autoGenerateSlots;
        return $this;
    }

    public function getAdvanceBookingDays(): int
    {
        return $this->advanceBookingDays;
    }

    public function setAdvanceBookingDays(int $advanceBookingDays): static
    {
        $this->advanceBookingDays = $advanceBookingDays;
        return $this;
    }

    public function getAppointmentTypes(): array
    {
        return $this->appointmentTypes;
    }

    public function setAppointmentTypes(array $appointmentTypes): static
    {
        $this->appointmentTypes = $appointmentTypes;
        return $this;
    }

    public function getDefaultPrice(): ?string
    {
        return $this->defaultPrice;
    }

    public function setDefaultPrice(?string $defaultPrice): static
    {
        $this->defaultPrice = $defaultPrice;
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

    public function getMaxSlotsPerDay(): int
    {
        return $this->maxSlotsPerDay;
    }

    public function setMaxSlotsPerDay(int $maxSlotsPerDay): static
    {
        $this->maxSlotsPerDay = $maxSlotsPerDay;
        return $this;
    }

    public function getAllowOnlineBooking(): bool
    {
        return $this->allowOnlineBooking;
    }

    public function setAllowOnlineBooking(bool $allowOnlineBooking): static
    {
        $this->allowOnlineBooking = $allowOnlineBooking;
        return $this;
    }

    public function getMinAdvanceHours(): int
    {
        return $this->minAdvanceHours;
    }

    public function setMinAdvanceHours(int $minAdvanceHours): static
    {
        $this->minAdvanceHours = $minAdvanceHours;
        return $this;
    }

    public function getMaxAdvanceDays(): int
    {
        return $this->maxAdvanceDays;
    }

    public function setMaxAdvanceDays(int $maxAdvanceDays): static
    {
        $this->maxAdvanceDays = $maxAdvanceDays;
        return $this;
    }

    public function getValidFrom(): ?\DateTimeInterface
    {
        return $this->validFrom;
    }

    public function setValidFrom(?\DateTimeInterface $validFrom): static
    {
        $this->validFrom = $validFrom;
        return $this;
    }

    public function getValidUntil(): ?\DateTimeInterface
    {
        return $this->validUntil;
    }

    public function setValidUntil(?\DateTimeInterface $validUntil): static
    {
        $this->validUntil = $validUntil;
        return $this;
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function setPriority(int $priority): static
    {
        $this->priority = $priority;
        return $this;
    }
}
