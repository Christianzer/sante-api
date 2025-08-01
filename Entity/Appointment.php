<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Repository\AppointmentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: AppointmentRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(
            description: 'Récupère la liste des rendez-vous',
            security: "is_granted('ROLE_USER')"
        ),
        new Get(
            description: 'Récupère un rendez-vous spécifique',
            security: "is_granted('ROLE_ADMIN') or (is_granted('ROLE_USER') and (user === object.getPatient() or user === object.getProvider()))"
        ),
        new Post(
            description: 'Crée un nouveau rendez-vous',
            security: "is_granted('ROLE_PATIENT')",
            processor: \App\State\Appointments\CreateAppointmentProcessor::class
        ),
        new Put(
            description: 'Met à jour un rendez-vous',
            security: "is_granted('ROLE_ADMIN') or (is_granted('ROLE_USER') and (user === object.getPatient() or user === object.getProvider()))",
            processor: \App\State\Appointments\UpdateAppointmentProcessor::class
        ),
        new Delete(
            description: 'Supprime un rendez-vous',
            security: "is_granted('ROLE_ADMIN') or (is_granted('ROLE_USER') and (user === object.getPatient() or user === object.getProvider()))"
        )
    ],
    normalizationContext: ['groups' => ['appointment:read']],
    denormalizationContext: ['groups' => ['appointment:write']]
)]
class Appointment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['appointment:read'])]
    private ?int $id = null;


    #[ORM\ManyToOne(targetEntity: Patient::class, inversedBy: 'patientAppointments')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['appointment:read', 'appointment:write'])]
    private ?Patient $patient = null;

    #[ORM\ManyToOne(inversedBy: 'providerAppointments')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['appointment:read', 'appointment:write'])]
    private ?User $provider = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Assert\NotBlank]
    #[Assert\GreaterThan('now')]
    #[Groups(['appointment:read', 'appointment:write','patient:read'])]
    private ?\DateTimeInterface $appointmentDate = null;

    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: [30, 45, 60])]
    #[Groups(['appointment:read', 'appointment:write','patient:read'])]
    private ?int $duration = 60;

    #[ORM\Column(length: 50)]
    #[Assert\Choice(choices: ['scheduled', 'confirmed', 'cancelled', 'completed', 'no_show'])]
    #[Groups(['appointment:read', 'appointment:write','patient:read'])]
    private string $status = 'scheduled';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['appointment:read', 'appointment:write','patient:read'])]
    private ?string $notes = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['appointment:read', 'appointment:write'])]
    private bool $isAdditional = false;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['appointment:read'])]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['appointment:read'])]
    private ?\DateTimeInterface $updatedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['appointment:read'])]
    private ?string $googleEventId = null;

    public function getGoogleEventId(): ?string
    {
        return $this->googleEventId;
    }

    public function setGoogleEventId(?string $googleEventId): static
    {
        $this->googleEventId = $googleEventId;
        return $this;
    }

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPatient(): ?Patient
    {
        return $this->patient;
    }

    public function setPatient(?Patient $patient): static
    {
        $this->patient = $patient;
        return $this;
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

    public function getAppointmentDate(): ?\DateTimeInterface
    {
        return $this->appointmentDate;
    }

    public function setAppointmentDate(\DateTimeInterface $appointmentDate): static
    {
        $this->appointmentDate = $appointmentDate;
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

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;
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

    public function getIsAdditional(): bool
    {
        return $this->isAdditional;
    }

    public function setIsAdditional(bool $isAdditional): static
    {
        $this->isAdditional = $isAdditional;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeInterface $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeInterface $updatedAt): static
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }
}
