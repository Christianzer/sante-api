<?php

namespace App\Entity;

use App\Repository\PatientRepository;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;

#[ORM\Entity(repositoryClass: PatientRepository::class)]
#[ORM\Table(name: 'patient')]
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/admin/patients',
            description: 'Liste des patientes',
            normalizationContext: ['groups' => ['patient:read', 'patient:list']],
            security: "is_granted('ROLE_ADMIN')"
        ),
        new Get(
            uriTemplate: '/admin/patients/{id}',
            description: 'Profil détaillé d\'une patiente',
            normalizationContext: ['groups' => ['patient:read', 'patient:detail']],
            security: "is_granted('ROLE_ADMIN')"
        )
    ],
    paginationItemsPerPage: 20
)]
class Patient
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['patient:read'])]
    private ?int $id = null;

    #[ORM\OneToOne(inversedBy: 'patient', cascade: ['persist', 'remove'])]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?User $user = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?DateTimeInterface $birthDate = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 6, nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $latitude = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 6, nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $longitude = null;

    #[ORM\Column]
    #[Groups(['patient:read', 'patient:write'])]
    private ?bool $hasMutuelle = false;


    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $mutuelleName = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $bio = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['patient:read', 'patient:write'])]
    private ?string $allergies = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    #[Groups(['patient:read', 'patient:write'])]
    private ?int $numberOfChildren = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['patient:read'])]
    private ?DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['patient:read'])]
    private ?DateTimeInterface $updatedAt = null;

    #[ORM\OneToMany(targetEntity: Appointment::class, mappedBy: 'patient')]
    #[Groups(['patient:detail'])]
    private Collection $appointments;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
        $this->appointments = new ArrayCollection();
    }

    /**
     * @return bool|null
     */
    public function getHasMutuelle(): ?bool
    {
        return $this->hasMutuelle;
    }

    /**
     * @param bool|null $hasMutuelle
     */
    public function setHasMutuelle(?bool $hasMutuelle): void
    {
        $this->hasMutuelle = $hasMutuelle;
    }

    /**
     * @return string|null
     */
    public function getMutuelleName(): ?string
    {
        return $this->mutuelleName;
    }

    /**
     * @param string|null $mutuelleName
     */
    public function setMutuelleName(?string $mutuelleName): void
    {
        $this->mutuelleName = $mutuelleName;
    }

    /**
     * @return Collection
     */
    public function getAppointments(): Collection
    {
        return $this->appointments;
    }

    /**
     * @param Collection $appointments
     */
    public function setAppointments(Collection $appointments): void
    {
        $this->appointments = $appointments;
    }

    public function addAppointment(Appointment $appointment): static
    {
        if (!$this->appointments->contains($appointment)) {
            $this->appointments->add($appointment);
            $appointment->setPatient($this->getUser());
        }
        return $this;
    }

    public function removeAppointment(Appointment $appointment): static
    {
        if ($this->appointments->removeElement($appointment)) {
            if ($appointment->getPatient() === $this) {
                $appointment->setPatient(null);
            }
        }
        return $this;
    }


    #[Groups(['patient:read'])]
    public function getAge(): ?int
    {
        if (!$this->birthDate) {
            return null;
        }

        return $this->birthDate->diff(new \DateTime())->y;
    }

    #[Groups(['patient:read'])]
    public function getAppointmentsCount(): int
    {
        return $this->appointments->count();
    }

    #[Groups(['patient:read'])]
    public function getFullName(): string
    {
        return sprintf(
            '%s %s',
            $this->user?->getFirstName() ?? '',
            $this->user?->getLastName() ?? ''
        );
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;
        return $this;
    }

    public function getBirthDate(): ?DateTimeInterface
    {
        return $this->birthDate;
    }

    public function setBirthDate(?DateTimeInterface $birthDate): static
    {
        $this->birthDate = $birthDate;
        return $this;
    }

    public function getLatitude(): ?string
    {
        return $this->latitude;
    }

    public function setLatitude(?string $latitude): static
    {
        $this->latitude = $latitude;
        return $this;
    }

    public function getLongitude(): ?string
    {
        return $this->longitude;
    }

    public function setLongitude(?string $longitude): static
    {
        $this->longitude = $longitude;
        return $this;
    }

    public function getBio(): ?string
    {
        return $this->bio;
    }

    public function setBio(?string $bio): static
    {
        $this->bio = $bio;
        return $this;
    }

    public function getAllergies(): ?string
    {
        return $this->allergies;
    }

    public function setAllergies(?string $allergies): static
    {
        $this->allergies = $allergies;
        return $this;
    }

    public function getNumberOfChildren(): ?int
    {
        return $this->numberOfChildren;
    }

    public function setNumberOfChildren(?int $numberOfChildren): static
    {
        $this->numberOfChildren = $numberOfChildren;
        return $this;
    }

    public function getCreatedAt(): ?DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(?DateTimeInterface $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getUpdatedAt(): ?DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?DateTimeInterface $updatedAt): static
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    #[ORM\PreUpdate]
    public function setUpdatedAtOnUpdate(): void
    {
        $this->updatedAt = new \DateTime();
    }
}
