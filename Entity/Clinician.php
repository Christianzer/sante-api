<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use App\Controller\AdminClinicianController;
use App\Repository\ClinicianRepository;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Serializer\Annotation\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Put;

#[ORM\Entity(repositoryClass: ClinicianRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/admin/midwives',
            description: 'Liste des sage-femmes',
            normalizationContext: [
                'groups' => ['clinician:read', 'clinician:list'],
                'skip_null_values' => false
            ],
            security: "is_granted('ROLE_ADMIN')"
        ),
        new Get(
            uriTemplate: '/admin/midwives/{id}',
            description: 'Profil détaillé d\'une sage-femme',
            normalizationContext: [
                'groups' => ['clinician:read', 'clinician:detail'],
                'skip_null_values' => false
            ],
            security: "is_granted('ROLE_ADMIN')"
        ),
        new Put(
            uriTemplate: '/admin/midwives/{id}/validate',
            controller: AdminClinicianController::class . '::validate',
            description: 'Valider une sage-femme',
            normalizationContext: [
                'groups' => ['clinician:read', 'clinician:detail'],
                'skip_null_values' => false
            ],
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            validate: false
        ),
        new Put(
            uriTemplate: '/admin/midwives/{id}/reject',
            controller: AdminClinicianController::class . '::reject',
            description: 'Rejeter une validation de sage-femme',
            normalizationContext: [
                'groups' => ['clinician:read', 'clinician:detail'],
                'skip_null_values' => false
            ],
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            validate: false
        )
    ],
)]
#[ORM\Table(name: 'clinician')]
class Clinician
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['clinician:read'])]
    private ?int $id = null;

    #[ORM\OneToOne(inversedBy: 'clinician', targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['clinician:read','subscription:admin'])]
    private ?User $user = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['clinician:read'])]
    private ?DateTimeInterface $birthDate = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 6, nullable: true)]
    #[Groups(['clinician:read'])]
    private ?string $latitude = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 6, nullable: true)]
    #[Groups(['clinician:read'])]
    private ?string $longitude = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['clinician:read'])]
    private ?string $bio = null;

    #[ORM\Column(length: 50, unique: true, nullable: true)]
    #[Groups(['clinician:read'])]
    private ?string $inamiNumber = null;

    #[ORM\Column(type: Types::JSON)]
    #[Groups(['clinician:read'])]
    private array $languages = [];

    #[ORM\ManyToMany(targetEntity: Specialty::class, inversedBy: 'midwives')]
    #[Groups(['clinician:read'])]
    #[Assert\NotBlank(message: 'Au moins une spécialité doit être sélectionnée')]
    private Collection $specialties;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    #[Groups(['clinician:read'])]
    private ?string $conventionalRates = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    #[Groups(['clinician:read'])]
    private ?int $experienceYears = null;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    #[Groups(['clinician:read'])]
    private bool $acceptingNewPatients = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    #[Groups(['clinician:read'])]
    private bool $isVerified = false;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['clinician:read'])]
    private ?DateTimeInterface $verifiedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['clinician:read'])]
    private ?string $rejectionReason = null;

    #[ORM\OneToMany(targetEntity: Subscription::class, mappedBy: 'clinician')]
    #[Groups(['clinician:detail'])]
    private Collection $subscriptions;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['clinician:read'])]
    private ?DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['clinician:read'])]
    private ?DateTimeInterface $updatedAt = null;

    public function __construct()
    {
        $this->languages = ['fr'];
        $this->specialties = new ArrayCollection();
        $this->subscriptions = new ArrayCollection();
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
    }

    // ... [tous les getters/setters restent identiques] ...

    public function getRejectionReason(): ?string
    {
        return $this->rejectionReason;
    }

    public function setRejectionReason(?string $rejectionReason): void
    {
        $this->rejectionReason = $rejectionReason;
    }

    public function getSubscriptions(): Collection
    {
        return $this->subscriptions;
    }

    public function setSubscriptions(Collection $subscriptions): void
    {
        $this->subscriptions = $subscriptions;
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

    public function getInamiNumber(): ?string
    {
        return $this->inamiNumber;
    }

    public function setInamiNumber(?string $inamiNumber): static
    {
        $this->inamiNumber = $inamiNumber;
        return $this;
    }

    public function getLanguages(): array
    {
        return $this->languages;
    }

    public function setLanguages(array $languages): static
    {
        $this->languages = $languages;
        return $this;
    }

    public function getConventionalRates(): ?string
    {
        return $this->conventionalRates;
    }

    public function setConventionalRates(?string $conventionalRates): static
    {
        $this->conventionalRates = $conventionalRates;
        return $this;
    }

    public function getExperienceYears(): ?int
    {
        return $this->experienceYears;
    }

    public function setExperienceYears(?int $experienceYears): static
    {
        $this->experienceYears = $experienceYears;
        return $this;
    }

    public function isAcceptingNewPatients(): bool
    {
        return $this->acceptingNewPatients;
    }

    public function setAcceptingNewPatients(bool $acceptingNewPatients): static
    {
        $this->acceptingNewPatients = $acceptingNewPatients;
        return $this;
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function setIsVerified(bool $isVerified): static
    {
        $this->isVerified = $isVerified;
        return $this;
    }

    public function getVerifiedAt(): ?DateTimeInterface
    {
        return $this->verifiedAt;
    }

    public function setVerifiedAt(?DateTimeInterface $verifiedAt): static
    {
        $this->verifiedAt = $verifiedAt;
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

    #[Groups(['clinician:read'])]
    public function getCoordinates(): ?array
    {
        if ($this->latitude !== null && $this->longitude !== null) {
            return ['lat' => (float)$this->latitude, 'lng' => (float)$this->longitude];
        }
        return null;
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    public function getSpecialties(): Collection
    {
        return $this->specialties;
    }

    public function addSpecialty(Specialty $specialty): static
    {
        if (!$this->specialties->contains($specialty)) {
            $this->specialties->add($specialty);
        }
        return $this;
    }

    public function removeSpecialty(Specialty $specialty): static
    {
        $this->specialties->removeElement($specialty);
        return $this;
    }

    public function addSubscription(Subscription $subscription): static
    {
        if (!$this->subscriptions->contains($subscription)) {
            $this->subscriptions->add($subscription);
            $subscription->setClinician($this);
        }
        return $this;
    }

    public function removeSubscription(Subscription $subscription): static
    {
        if ($this->subscriptions->removeElement($subscription)) {
            if ($subscription->getClinician() === $this) {
                $subscription->setClinician(null);
            }
        }
        return $this;
    }

    public function validate(): void
    {
        $this->isVerified = true;
        $this->verifiedAt = new \DateTime();
        $this->rejectionReason = null;
        $this->updatedAt = new \DateTime();
    }

    public function reject(string $reason): void
    {
        $this->isVerified = false;
        $this->verifiedAt = null;
        $this->rejectionReason = $reason;
        $this->updatedAt = new \DateTime();
    }

    #[Groups(['clinician:detail'])]
    public function getSpecialtyNames(): array
    {
        return $this->specialties->map(fn(Specialty $specialty) => $specialty->getName())->toArray();
    }

    #[Groups(['clinician:read'])]
    #[SerializedName('isVerified')]
    public function getVerificationStatus(): bool
    {
        return $this->isVerified;
    }
}
