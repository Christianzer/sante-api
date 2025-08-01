<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use App\DTO\Auth\ForgotPasswordDTO;
use App\DTO\Auth\AccountConfirmationDTO;
use App\DTO\Subscription\CancelSubscriptionDTO;
use App\DTO\Subscription\CreateSubscriptionDTO;
use App\DTO\User\ClinicianRegistrationDTO;
use App\DTO\User\PatientRegistrationDTO;
use App\State\Common\ForgotPasswordProcessor;
use App\State\Common\AccountConfirmationProcessor;
use App\State\Users\PatientRegistrationProcessor;
use App\State\Users\HealthcareProviderRegistrationProcessor;
use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Serializer\Annotation\Groups;
use OpenApi\Attributes as OA;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[ApiResource(
    operations: [
        new GetCollection(
            description: 'Récupère la liste des utilisateurs',
            security: "is_granted('ROLE_ADMIN')"
        ),
        new Get(
            description: 'Récupère un utilisateur spécifique',
            security: "is_granted('ROLE_ADMIN') or (is_granted('ROLE_USER') and user.getId() == object.getId())"
        ),
        new Post(
            uriTemplate: '/auth/forgot-password',
            description: 'Demande de réinitialisation de mot de passe',
            denormalizationContext: ['groups' => ['forgot_password']],
            input: ForgotPasswordDTO::class,
            processor: ForgotPasswordProcessor::class
        ),
        new Post(
            uriTemplate: '/auth/confirm-account',
            description: 'Confirmation de compte utilisateur',
            denormalizationContext: ['groups' => ['account:confirmation']],
            input: AccountConfirmationDTO::class,
            processor: AccountConfirmationProcessor::class
        ),
        new Post(
            uriTemplate: '/auth/register/patient',
            description: 'Inscription d\'une nouvelle patiente',
            denormalizationContext: ['groups' => ['patient:registration']],
            input: PatientRegistrationDTO::class,
            output: false,
            processor: PatientRegistrationProcessor::class
        ),
        new Post(
            uriTemplate: '/auth/register/midwife',
            description: 'Inscription d\'une sage-femme',
            denormalizationContext: ['groups' => ['clinician:registration']],
            input: ClinicianRegistrationDTO::class,
            output: false,
            processor: HealthcareProviderRegistrationProcessor::class
        ),
    ],
    normalizationContext: ['groups' => ['user:read']],
    denormalizationContext: ['groups' => ['user:write']]
)]
#[OA\Schema(
    title: 'User',
    description: 'Utilisateur de base du système',
    type: 'object'
)]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['user:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Groups(['user:read', 'user:write','subscription:admin','user_report:read'])]
    private ?string $email = null;

    #[ORM\ManyToOne(inversedBy: 'users')]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['user:read', 'user:write'])]
    private ?Role $role = null;

    #[ORM\Column]
    private ?string $password = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Groups(['user:read', 'user:write','patient:read','clinician:read','subscription:admin','user_report:read'])]
    private ?string $firstName = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Groups(['user:read', 'user:write','patient:read','clinician:read','subscription:admin','user_report:read'])]
    private ?string $lastName = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Groups(['user:read', 'user:write'])]
    private ?string $address = null;

    #[ORM\Column(length: 20)]
    #[Groups(['user:read', 'user:write'])]
    private ?string $postalCode = null;

    #[ORM\ManyToOne(inversedBy: 'users')]
    #[Groups(['user:read', 'user:write'])]
    private ?City $city = null;

    #[ORM\ManyToOne(inversedBy: 'users')]
    #[Groups(['user:read', 'user:write'])]
    private ?Country $country = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    #[Groups(['user:read', 'user:write'])]
    private ?string $phone = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['user:read'])]
    private ?string $profilePhoto = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['user:read'])]
    private bool $isActive = true;

    #[ORM\Column(length: 10)]
    #[Assert\Choice(choices: ['fr', 'en', 'nl'])]
    #[Groups(['user:read', 'user:write'])]
    private string $preferredLanguage = 'fr';

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['user:read'])]
    private ?\DateTimeInterface $createdAt;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['user:read'])]
    private ?\DateTimeInterface $updatedAt;

    #[ORM\OneToMany(targetEntity: NotificationToken::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $notificationTokens;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['user:read'])]
    private ?\DateTimeInterface $lastLoginAt = null;

    #[ORM\Column(nullable: true)]
    private ?int $passwordResetCount = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $confirmationToken = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['user:read'])]
    private ?\DateTimeInterface $confirmedAt = null;

    // Relations
    #[ORM\OneToMany(targetEntity: Subscription::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $subscriptions;

    #[ORM\OneToOne(mappedBy: 'user', cascade: ['persist', 'remove'])]
    #[Groups(['user:read', 'user:write'])]
    private ?Patient $patient = null;

    #[ORM\OneToOne(targetEntity: Clinician::class, mappedBy: 'user', cascade: ['persist', 'remove'])]
    #[Groups(['user:read', 'user:write'])]
    private ?Clinician $clinician = null;

    #[ORM\OneToMany(targetEntity: TimeSlot::class, mappedBy: 'provider', orphanRemoval: true)]
    private Collection $timeSlots;

    #[ORM\OneToMany(targetEntity: Appointment::class, mappedBy: 'patient', orphanRemoval: true)]
    private Collection $patientAppointments;

    #[ORM\OneToMany(targetEntity: Appointment::class, mappedBy: 'provider', orphanRemoval: true)]
    private Collection $providerAppointments;

    #[ORM\OneToMany(targetEntity: AvailabilitySchedule::class, mappedBy: 'provider', orphanRemoval: true)]
    private Collection $availabilitySchedules;


    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $googleAccessToken = null;


    #[ORM\Column(type: Types::BOOLEAN)]
    private bool $googleCalendarEnabled = false;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
        $this->notificationTokens = new ArrayCollection();
        $this->subscriptions = new ArrayCollection();
        $this->timeSlots = new ArrayCollection();
        $this->patientAppointments = new ArrayCollection();
        $this->providerAppointments = new ArrayCollection();
        $this->availabilitySchedules = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;
        return $this;
    }

    public function getUserIdentifier(): string
    {
        return (string)$this->email;
    }

    public function getRoles(): array
    {
        $roleName = $this->role ? $this->role->getName() : 'ROLE_USER';
        return [$roleName];
    }

    public function getRole(): ?Role
    {
        return $this->role;
    }

    public function setRole(?Role $role): static
    {
        $this->role = $role;
        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;
        return $this;
    }

    public function eraseCredentials(): void
    {
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): static
    {
        $this->firstName = $firstName;
        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): static
    {
        $this->lastName = $lastName;
        return $this;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(string $address): static
    {
        $this->address = $address;
        return $this;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    public function setPostalCode(string $postalCode): static
    {
        $this->postalCode = $postalCode;
        return $this;
    }

    public function getCity(): ?City
    {
        return $this->city;
    }

    public function setCity(?City $city): static
    {
        $this->city = $city;
        return $this;
    }

    public function getCountry(): ?Country
    {
        return $this->country;
    }

    public function setCountry(?Country $country): static
    {
        $this->country = $country;
        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(string $phone): static
    {
        $this->phone = $phone;
        return $this;
    }

    public function getProfilePhoto(): ?string
    {
        return $this->profilePhoto;
    }

    public function setProfilePhoto(?string $profilePhoto): static
    {
        $this->profilePhoto = $profilePhoto;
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

    public function getPreferredLanguage(): string
    {
        return $this->preferredLanguage;
    }

    public function setPreferredLanguage(string $preferredLanguage): static
    {
        $this->preferredLanguage = $preferredLanguage;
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

    /**
     * @return Collection<int, NotificationToken>
     */
    public function getNotificationTokens(): Collection
    {
        return $this->notificationTokens;
    }

    public function addNotificationToken(NotificationToken $notificationToken): static
    {
        if (!$this->notificationTokens->contains($notificationToken)) {
            $this->notificationTokens->add($notificationToken);
            $notificationToken->setUser($this);
        }

        return $this;
    }

    public function removeNotificationToken(NotificationToken $notificationToken): static
    {
        if ($this->notificationTokens->removeElement($notificationToken)) {
            if ($notificationToken->getUser() === $this) {
                $notificationToken->setUser(null);
            }
        }

        return $this;
    }

    public function getNotificationPreference(): ?NotificationPreference
    {
        return $this->notificationPreference;
    }

    public function setNotificationPreference(NotificationPreference $notificationPreference): static
    {
        if ($notificationPreference->getUser() !== $this) {
            $notificationPreference->setUser($this);
        }

        $this->notificationPreference = $notificationPreference;

        return $this;
    }

    public function getLastLoginAt(): ?\DateTimeInterface
    {
        return $this->lastLoginAt;
    }

    public function setLastLoginAt(?\DateTimeInterface $lastLoginAt): static
    {
        $this->lastLoginAt = $lastLoginAt;
        return $this;
    }

    public function getLoginCount(): ?int
    {
        return $this->loginCount;
    }

    public function setLoginCount(?int $loginCount): static
    {
        $this->loginCount = $loginCount;
        return $this;
    }

    public function getPasswordResetToken(): ?string
    {
        return $this->passwordResetToken;
    }

    public function setPasswordResetToken(?string $passwordResetToken): static
    {
        $this->passwordResetToken = $passwordResetToken;
        return $this;
    }


    public function getConfirmationToken(): ?string
    {
        return $this->confirmationToken;
    }

    public function setConfirmationToken(?string $confirmationToken): static
    {
        $this->confirmationToken = $confirmationToken;
        return $this;
    }

    function getConfirmedAt(): ?\DateTimeInterface
    {
        return $this->confirmedAt;
    }

    public function setConfirmedAt(?\DateTimeInterface $confirmedAt): static
    {
        $this->confirmedAt = $confirmedAt;
        return $this;
    }

    public function getUserType(): string
    {
        $roles = $this->getRoles();

        return match (true) {
            in_array('ROLE_PATIENT', $roles) => 'patient',
            in_array('ROLE_PROVIDER', $roles) => 'provider',
            in_array('ROLE_ADMIN', $roles) => 'admin',
            default => 'user'
        };
    }

    public function getPatient(): ?Patient
    {
        return $this->patient;
    }

    public function setPatient(?Patient $patient): static
    {
        if ($patient !== null && $patient->getUser() !== $this) {
            $patient->setUser($this);
        }

        $this->patient = $patient;
        return $this;
    }

    public function getClinician(): ?Clinician
    {
        return $this->clinician;
    }

    public function setClinician(?Clinician $clinician): static
    {
        if ($clinician !== null && $clinician->getUser() !== $this) {
            $clinician->setUser($this);
        }

        $this->clinician = $clinician;
        return $this;
    }


    /**
     * @return Collection<int, Subscription>
     */
    public function getSubscriptions(): Collection
    {
        return $this->subscriptions;
    }

    public function addSubscription(Subscription $subscription): static
    {
        if (!$this->subscriptions->contains($subscription)) {
            $this->subscriptions->add($subscription);
            $subscription->setUser($this);
        }

        return $this;
    }

    public function removeSubscription(Subscription $subscription): static
    {
        if ($this->subscriptions->removeElement($subscription)) {
            if ($subscription->getUser() === $this) {
                $subscription->setUser(null);
            }
        }

        return $this;
    }

    // Méthodes helper pour compatibilité - délèguent aux nouvelles entités Patient/Clinician
    public function getSpokenLanguages(): array
    {
        return $this->clinician?->getLanguages() ?? ['fr'];
    }

    public function getBio(): ?string
    {
        return $this->patient?->getBio() ?? $this->clinician?->getBio();
    }

    public function getExperienceYears(): ?int
    {
        return $this->clinician?->getExperienceYears();
    }

    public function getAcceptingNewPatients(): bool
    {
        return $this->clinician?->isAcceptingNewPatients() ?? true;
    }

    public function getSpecialties(): array
    {
        return $this->clinician?->getSpecialties()->toArray() ?? [];
    }

    public function getLanguages(): array
    {
        return $this->clinician?->getLanguages() ?? ['fr'];
    }

    public function getIsVerified(): bool
    {
        return $this->clinician?->isVerified() ?? false;
    }

    public function getLatitude(): ?string
    {
        return $this->patient?->getLatitude() ?? $this->clinician?->getLatitude();
    }

    public function getLongitude(): ?string
    {
        return $this->patient?->getLongitude() ?? $this->clinician?->getLongitude();
    }

    public function getConventionalRates(): ?string
    {
        return $this->clinician?->getConventionalRates();
    }

    public function getAllergies(): ?string
    {
        return $this->patient?->getAllergies();
    }

    public function getNumberOfChildren(): ?int
    {
        return $this->patient?->getNumberOfChildren();
    }

    public function getBirthDate(): ?\DateTimeInterface
    {
        return $this->patient?->getBirthDate() ?? $this->clinician?->getBirthDate();
    }

    public function getInamiNumber(): ?string
    {
        return $this->clinician?->getInamiNumber();
    }

    /**
     * @return Collection<int, TimeSlot>
     */
    public function getTimeSlots(): Collection
    {
        return $this->timeSlots;
    }

    public function addTimeSlot(TimeSlot $timeSlot): static
    {
        if (!$this->timeSlots->contains($timeSlot)) {
            $this->timeSlots->add($timeSlot);
            $timeSlot->setProvider($this);
        }
        return $this;
    }

    public function removeTimeSlot(TimeSlot $timeSlot): static
    {
        if ($this->timeSlots->removeElement($timeSlot)) {
            if ($timeSlot->getProvider() === $this) {
                $timeSlot->setProvider(null);
            }
        }
        return $this;
    }

    /**
     * @return Collection<int, Appointment>
     */
    public function getPatientAppointments(): Collection
    {
        return $this->patientAppointments;
    }

    public function addPatientAppointment(Appointment $appointment): static
    {
        if (!$this->patientAppointments->contains($appointment)) {
            $this->patientAppointments->add($appointment);
            $appointment->setPatient($this);
        }
        return $this;
    }

    public function removePatientAppointment(Appointment $appointment): static
    {
        if ($this->patientAppointments->removeElement($appointment)) {
            if ($appointment->getPatient() === $this) {
                $appointment->setPatient(null);
            }
        }
        return $this;
    }

    /**
     * @return Collection<int, Appointment>
     */
    public function getProviderAppointments(): Collection
    {
        return $this->providerAppointments;
    }

    public function addProviderAppointment(Appointment $appointment): static
    {
        if (!$this->providerAppointments->contains($appointment)) {
            $this->providerAppointments->add($appointment);
            $appointment->setProvider($this);
        }
        return $this;
    }

    public function removeProviderAppointment(Appointment $appointment): static
    {
        if ($this->providerAppointments->removeElement($appointment)) {
            if ($appointment->getProvider() === $this) {
                $appointment->setProvider(null);
            }
        }
        return $this;
    }

    /**
     * @return Collection<int, AvailabilitySchedule>
     */
    public function getAvailabilitySchedules(): Collection
    {
        return $this->availabilitySchedules;
    }

    public function addAvailabilitySchedule(AvailabilitySchedule $schedule): static
    {
        if (!$this->availabilitySchedules->contains($schedule)) {
            $this->availabilitySchedules->add($schedule);
            $schedule->setProvider($this);
        }
        return $this;
    }

    public function removeAvailabilitySchedule(AvailabilitySchedule $schedule): static
    {
        if ($this->availabilitySchedules->removeElement($schedule)) {
            if ($schedule->getProvider() === $this) {
                $schedule->setProvider(null);
            }
        }
        return $this;
    }


    public function getGoogleAccessToken(): ?array
    {
        return $this->googleAccessToken;
    }

    public function setGoogleAccessToken(?array $googleAccessToken): static
    {
        $this->googleAccessToken = $googleAccessToken;
        return $this;
    }

    public function isGoogleCalendarEnabled(): bool
    {
        return $this->googleCalendarEnabled;
    }

    public function setGoogleCalendarEnabled(bool $googleCalendarEnabled): static
    {
        $this->googleCalendarEnabled = $googleCalendarEnabled;
        return $this;
    }
}
