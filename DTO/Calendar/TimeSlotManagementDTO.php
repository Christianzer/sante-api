<?php

namespace App\DTO\Calendar;

use Symfony\Component\Validator\Constraints as Assert;
use OpenApi\Attributes as OA;

#[OA\Schema(
    title: 'TimeSlot Management',
    description: 'Gestion des créneaux horaires',
    type: 'object'
)]
class TimeSlotManagementDTO
{
    #[Assert\NotBlank(message: 'L\'action est obligatoire')]
    #[Assert\Choice(choices: ['create', 'update', 'mark_unavailable', 'mark_available', 'delete', 'bulk_create'])]
    #[OA\Property(
        description: 'Action à effectuer',
        enum: ['create', 'update', 'mark_unavailable', 'mark_available', 'delete', 'bulk_create'],
        example: 'create'
    )]
    public ?string $action = null;

    #[Assert\Type(type: 'integer')]
    #[OA\Property(
        description: 'ID du créneau (pour update, mark_*, delete)',
        example: 123
    )]
    public ?int $timeSlotId = null;

    #[Assert\Type(type: 'array')]
    #[OA\Property(
        description: 'IDs des créneaux (pour actions en lot)',
        type: 'array',
        items: new OA\Items(type: 'integer'),
        example: [123, 124, 125]
    )]
    public array $timeSlotIds = [];

    #[Assert\Type(type: 'string')]
    #[Assert\DateTime]
    #[OA\Property(
        description: 'Date du créneau',
        example: '2024-01-15'
    )]
    public ?string $date = null;

    #[Assert\Type(type: 'string')]
    #[Assert\DateTime]
    #[OA\Property(
        description: 'Heure de début',
        example: '14:30'
    )]
    public ?string $startTime = null;

    #[Assert\Type(type: 'string')]
    #[Assert\DateTime]
    #[OA\Property(
        description: 'Heure de fin',
        example: '15:30'
    )]
    public ?string $endTime = null;

    #[Assert\Type(type: 'integer')]
    #[Assert\Range(min: 15, max: 240)]
    #[OA\Property(
        description: 'Durée en minutes',
        example: 60
    )]
    public ?int $duration = 30;

    #[Assert\Type(type: 'string')]
    #[OA\Property(
        description: 'Notes sur le créneau',
        example: 'Consultation de suivi post-natal'
    )]
    public ?string $notes = null;

    #[Assert\Type(type: 'boolean')]
    #[OA\Property(
        description: 'Autoriser la réservation en ligne',
        example: true
    )]
    public bool $allowOnlineBooking = true;

    #[Assert\Type(type: 'integer')]
    #[Assert\Range(min: 1, max: 10)]
    #[OA\Property(
        description: 'Nombre maximum de réservations',
        example: 1
    )]
    public int $maxBookings = 1;

    // Pour la création en lot
    #[Assert\Type(type: 'string')]
    #[Assert\DateTime]
    #[OA\Property(
        description: 'Date de début pour création en lot',
        example: '2024-01-15'
    )]
    public ?string $startDate = null;

    #[Assert\Type(type: 'string')]
    #[Assert\DateTime]
    #[OA\Property(
        description: 'Date de fin pour création en lot',
        example: '2024-01-31'
    )]
    public ?string $endDate = null;

    #[Assert\Type(type: 'array')]
    #[Assert\All([
        new Assert\Type(type: 'integer'),
        new Assert\Range(min: 1, max: 7)
    ])]
    #[OA\Property(
        description: 'Jours de la semaine (1=lundi, 7=dimanche)',
        type: 'array',
        items: new OA\Items(type: 'integer'),
        example: [1, 2, 3, 4, 5]
    )]
    public array $daysOfWeek = [];

    #[Assert\Type(type: 'array')]
    #[OA\Property(
        description: 'Créneaux horaires pour chaque jour',
        type: 'array',
        items: new OA\Items(
            properties: [
                new OA\Property(property: 'start', type: 'string', example: '09:00'),
                new OA\Property(property: 'end', type: 'string', example: '10:00')
            ],
            type: 'object'
        )
    )]
    public array $timeRanges = [];

    #[Assert\Type(type: 'boolean')]
    #[OA\Property(
        description: 'Créer des créneaux récurrents',
        example: false
    )]
    public bool $isRecurring = false;

    #[Assert\Choice(choices: ['daily', 'weekly', 'monthly'])]
    #[OA\Property(
        description: 'Type de récurrence',
        enum: ['daily', 'weekly', 'monthly'],
        example: 'weekly'
    )]
    public ?string $recurringPattern = null;

    #[Assert\Type(type: 'string')]
    #[Assert\DateTime]
    #[OA\Property(
        description: 'Fin de la récurrence',
        example: '2024-12-31'
    )]
    public ?string $recurringUntil = null;

    #[Assert\Type(type: 'string')]
    #[OA\Property(
        description: 'Raison de l\'indisponibilité',
        example: 'Congés personnels'
    )]
    public ?string $unavailabilityReason = null;

    #[Assert\Type(type: 'boolean')]
    #[OA\Property(
        description: 'Ignorer les conflits d\'horaires',
        example: false
    )]
    public bool $ignoreConflicts = false;

    #[Assert\Type(type: 'boolean')]
    #[OA\Property(
        description: 'Notifier les patients en cas de modification',
        example: true
    )]
    public bool $notifyPatients = true;

    public function __construct()
    {
        $this->timeSlotIds = [];
        $this->daysOfWeek = [];
        $this->timeRanges = [];
    }

    public function getDateObject(): ?\DateTime
    {
        if ($this->date) {
            try {
                return new \DateTime($this->date);
            } catch (\Exception $e) {
                return null;
            }
        }
        return null;
    }

    public function getStartTimeObject(): ?\DateTime
    {
        if ($this->startTime) {
            try {
                return \DateTime::createFromFormat('H:i', $this->startTime);
            } catch (\Exception $e) {
                return null;
            }
        }
        return null;
    }

    public function getEndTimeObject(): ?\DateTime
    {
        if ($this->endTime) {
            try {
                return \DateTime::createFromFormat('H:i', $this->endTime);
            } catch (\Exception $e) {
                return null;
            }
        }
        return null;
    }

    public function getStartDateObject(): ?\DateTime
    {
        if ($this->startDate) {
            try {
                return new \DateTime($this->startDate);
            } catch (\Exception $e) {
                return null;
            }
        }
        return null;
    }

    public function getEndDateObject(): ?\DateTime
    {
        if ($this->endDate) {
            try {
                return new \DateTime($this->endDate);
            } catch (\Exception $e) {
                return null;
            }
        }
        return null;
    }

    public function getRecurringUntilObject(): ?\DateTime
    {
        if ($this->recurringUntil) {
            try {
                return new \DateTime($this->recurringUntil);
            } catch (\Exception $e) {
                return null;
            }
        }
        return null;
    }

    public function isBulkAction(): bool
    {
        return in_array($this->action, ['bulk_create']) ||
               count($this->timeSlotIds) > 1;
    }

    public function requiresTimeSlotId(): bool
    {
        return in_array($this->action, ['update', 'mark_unavailable', 'mark_available', 'delete']);
    }

    public function isAvailabilityAction(): bool
    {
        return in_array($this->action, ['mark_unavailable', 'mark_available']);
    }

    #[Assert\IsTrue(message: 'L\'ID du créneau est requis pour cette action', groups: ['timeslot:manage'])]
    public function hasRequiredTimeSlotId(): bool
    {
        if ($this->requiresTimeSlotId()) {
            return $this->timeSlotId !== null;
        }
        return true;
    }

    #[Assert\IsTrue(message: 'Les informations de date et heure sont requises pour créer un créneau', groups: ['timeslot:manage'])]
    public function hasRequiredTimeInfo(): bool
    {
        if ($this->action === 'create') {
            return $this->date !== null && $this->startTime !== null && $this->endTime !== null;
        }
        return true;
    }

    #[Assert\IsTrue(message: 'Les informations de récurrence sont incomplètes', groups: ['timeslot:manage'])]
    public function hasValidRecurringInfo(): bool
    {
        if ($this->isRecurring) {
            return $this->recurringPattern !== null && $this->recurringUntil !== null;
        }
        return true;
    }
}
