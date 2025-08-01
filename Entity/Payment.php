<?php

namespace App\Entity;

use App\Repository\PaymentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PaymentRepository::class)]
#[ORM\Table(name: 'payments')]
#[ORM\HasLifecycleCallbacks]
class Payment
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCEEDED = 'succeeded';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_REFUNDED = 'refunded';

    public const CURRENCY_EUR = 'EUR';
    public const CURRENCY_USD = 'USD';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['payment:read', 'payment:list'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Subscription::class, inversedBy: 'payments')]
    #[ORM\JoinColumn(name: 'subscription_id', referencedColumnName: 'id')]
    #[Groups(['payment:read', 'payment:list'])]
    private ?Subscription $subscription = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\Positive]
    #[Groups(['payment:read', 'payment:list'])]
    private ?string $amount = null;

    #[ORM\Column(length: 3)]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: [self::CURRENCY_EUR, self::CURRENCY_USD])]
    #[Groups(['payment:read', 'payment:list'])]
    private ?string $currency = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: [
        self::STATUS_PENDING,
        self::STATUS_SUCCEEDED,
        self::STATUS_FAILED,
        self::STATUS_CANCELLED,
        self::STATUS_REFUNDED
    ])]
    #[Groups(['payment:read', 'payment:list'])]
    private ?string $status = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['payment:read', 'payment:list'])]
    private ?\DateTimeInterface $paymentDate = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['payment:read'])]
    private ?string $stripePaymentIntentId = null;


    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $stripePaymentLinkId = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['payment:read','payment:list'])]
    private ?string $failureReason = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['payment:read'])]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['payment:read'])]
    private ?\DateTimeInterface $updatedAt = null;

    public function __construct()
    {
        $this->status = self::STATUS_PENDING;
        $this->currency = self::CURRENCY_EUR;
        $this->paymentDate = new \DateTime();
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
    }

    /**
     * @return string|null
     */
    public function getStripePaymentLinkId(): ?string
    {
        return $this->stripePaymentLinkId;
    }

    /**
     * @param string|null $stripePaymentLinkId
     */
    public function setStripePaymentLinkId(?string $stripePaymentLinkId): void
    {
        $this->stripePaymentLinkId = $stripePaymentLinkId;
    }



    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSubscription(): ?Subscription
    {
        return $this->subscription;
    }

    public function setSubscription(?Subscription $subscription): static
    {
        $this->subscription = $subscription;
        return $this;
    }

    public function getAmount(): ?string
    {
        return $this->amount;
    }

    public function setAmount(string $amount): static
    {
        $this->amount = $amount;
        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $this->currency = $currency;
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

    public function getPaymentDate(): ?\DateTimeInterface
    {
        return $this->paymentDate;
    }

    public function setPaymentDate(\DateTimeInterface $paymentDate): static
    {
        $this->paymentDate = $paymentDate;
        return $this;
    }

    public function getStripePaymentIntentId(): ?string
    {
        return $this->stripePaymentIntentId;
    }

    public function setStripePaymentIntentId(?string $stripePaymentIntentId): static
    {
        $this->stripePaymentIntentId = $stripePaymentIntentId;
        return $this;
    }

    public function getFailureReason(): ?string
    {
        return $this->failureReason;
    }

    public function setFailureReason(?string $failureReason): static
    {
        $this->failureReason = $failureReason;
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

    #[ORM\PreUpdate]
    public function setUpdatedAtValue(): void
    {
        $this->updatedAt = new \DateTime();
    }

    /**
     * Méthodes utilitaires
     */
    public function isSucceeded(): bool
    {
        return $this->status === self::STATUS_SUCCEEDED;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function getAmountInCents(): int
    {
        return (int) ($this->amount * 100);
    }

    public function getFormattedAmount(): string
    {
        return number_format((float) $this->amount, 2, ',', ' ') . ' ' . $this->currency;
    }

    public static function getStatusChoices(): array
    {
        return [
            'En attente' => self::STATUS_PENDING,
            'Réussi' => self::STATUS_SUCCEEDED,
            'Échoué' => self::STATUS_FAILED,
            'Annulé' => self::STATUS_CANCELLED,
            'Remboursé' => self::STATUS_REFUNDED,
        ];
    }

    public static function getCurrencyChoices(): array
    {
        return [
            'Euro' => self::CURRENCY_EUR,
            'Dollar US' => self::CURRENCY_USD,
        ];
    }

    /**
     * Récupère le clinicien associé à ce paiement
     */
    public function getClinician(): ?Clinician
    {
        return $this->subscription?->getClinician();
    }

    /**
     * Récupère l'utilisateur (sage-femme) associé à ce paiement
     */
    public function getUser(): ?User
    {
        return $this->subscription?->getClinician()?->getUser();
    }

    /**
     * Récupère le nom complet de la sage-femme
     */
    public function getClinicianFullName(): ?string
    {
        $user = $this->getUser();
        if (!$user) {
            return null;
        }
        return trim($user->getFirstName() . ' ' . $user->getLastName());
    }

    /**
     * Récupère l'email de la sage-femme
     */
    public function getClinicianEmail(): ?string
    {
        return $this->getUser()?->getEmail();
    }

    /**
     * Vérifie si le paiement appartient à un utilisateur donné
     */
    public function belongsToUser(User $user): bool
    {
        return $this->getUser()?->getId() === $user->getId();
    }


    /**
     * Pour la sérialisation dans les réponses API
     */
    #[Groups(['payment:read', 'payment:list'])]
    public function getClinicianData(): ?array
    {
        $user = $this->getUser();
        if (!$user) {
            return null;
        }

        return [
            'id' => $this->getClinician()?->getId(),
            'fullName' => $this->getClinicianFullName(),
            'email' => $this->getClinicianEmail(),
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName()
        ];
    }


}
