<?php

namespace App\Entity;
use App\Repository\SubscriptionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;


#[ORM\Entity(repositoryClass: SubscriptionRepository::class)]
#[ORM\Table(name: 'subscriptions')]
#[ORM\HasLifecycleCallbacks]
class Subscription
{
    public const PLAN_TYPE_MONTHLY = 'month';
    public const PLAN_TYPE_ANNUAL = 'year';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_PAST_DUE = 'past_due';
    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_INCOMPLETE = 'incomplete';
    public const STATUS_TRIALING = 'trialing';

    public const PAYMENT_METHOD_STRIPE = 'stripe';

    public const CURRENCY_EUR = 'EUR';
    public const CURRENCY_USD = 'USD';


    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['subscription:read','clinician:detail'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Clinician::class, inversedBy: 'subscriptions')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'La sage-femme est obligatoire')]
    #[Groups(['subscription:read', 'subscription:admin','clinician:detail','clinician:read'])]
    private ?Clinician $clinician = null;


    #[ORM\ManyToOne(targetEntity: SubscriptionPlan::class, inversedBy: 'subscriptions')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Le plan d\'abonnement est obligatoire')]
    #[Groups(['subscription:read', 'subscription:admin','payment:read', 'payment:list'])]
    private ?SubscriptionPlan $subscriptionPlan = null;

    #[Assert\NotBlank(message: 'La devise est obligatoire')]
    #[ORM\Column(type: 'string', length: 3)]
    #[Assert\Choice(
        choices: [self::CURRENCY_EUR, self::CURRENCY_USD],
        message: 'La devise doit être EUR ou USD'
    )]
    #[Groups(['subscription:read', 'subscription:write', 'subscription:admin'])]
    private ?string $currency = self::CURRENCY_EUR;


    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\NotBlank(message: 'Le montant est obligatoire')]
    #[Assert\PositiveOrZero(message: 'Le montant doit être positif')]
    #[Groups(['subscription:read', 'subscription:write', 'subscription:admin'])]
    private ?string $amount = null;


    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Assert\NotNull(message: 'La date de début est obligatoire')]
    #[Groups(['subscription:read', 'subscription:admin'])]
    private ?\DateTimeInterface $startDate = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['subscription:read', 'subscription:admin'])]
    private ?\DateTimeInterface $endDate = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank(message: 'Le statut est obligatoire')]
    #[Assert\Choice(
        choices: [
            self::STATUS_ACTIVE,
            self::STATUS_CANCELED,
            self::STATUS_PAST_DUE,
            self::STATUS_UNPAID,
            self::STATUS_INCOMPLETE,
            self::STATUS_TRIALING
        ],
        message: 'Statut d\'abonnement invalide'
    )]
    #[Groups(['subscription:read', 'subscription:admin'])]
    private ?string $status = self::STATUS_ACTIVE;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank(message: 'La méthode de paiement est obligatoire')]
    #[Assert\Choice(
        choices: [self::PAYMENT_METHOD_STRIPE],
        message: 'Seule la méthode Stripe est supportée'
    )]
    #[Groups(['subscription:read', 'subscription:admin'])]
    private ?string $paymentMethod = self::PAYMENT_METHOD_STRIPE;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['subscription:admin'])]
    private ?string $stripeSubscriptionId = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['subscription:admin'])]
    private ?string $stripeCustomerId = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['subscription:read', 'subscription:admin'])]
    private ?\DateTimeInterface $trialEndDate = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['subscription:read', 'subscription:admin'])]
    private ?\DateTimeInterface $canceledAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['subscription:read', 'subscription:admin'])]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['subscription:read', 'subscription:admin'])]
    private ?\DateTimeInterface $updatedAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
        $this->startDate = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return Clinician|null
     */
    public function getClinician(): ?Clinician
    {
        return $this->clinician;
    }

    /**
     * @param Clinician|null $clinician
     */
    public function setClinician(?Clinician $clinician): void
    {
        $this->clinician = $clinician;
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

    public function getStripeSubscriptionId(): ?string
    {
        return $this->stripeSubscriptionId;
    }

    public function setStripeSubscriptionId(string $stripeSubscriptionId): static
    {
        $this->stripeSubscriptionId = $stripeSubscriptionId;
        return $this;
    }

    public function getStripeCustomerId(): ?string
    {
        return $this->stripeCustomerId;
    }

    public function setStripeCustomerId(?string $stripeCustomerId): static
    {
        $this->stripeCustomerId = $stripeCustomerId;
        return $this;
    }

    public function getStartDate(): ?\DateTimeInterface
    {
        return $this->startDate;
    }

    public function setStartDate(\DateTimeInterface $startDate): static
    {
        $this->startDate = $startDate;
        return $this;
    }

    public function getEndDate(): ?\DateTimeInterface
    {
        return $this->endDate;
    }

    public function setEndDate(?\DateTimeInterface $endDate): static
    {
        $this->endDate = $endDate;
        return $this;
    }

    public function getTrialEndDate(): ?\DateTimeInterface
    {
        return $this->trialEndDate;
    }

    public function setTrialEndDate(?\DateTimeInterface $trialEndDate): static
    {
        $this->trialEndDate = $trialEndDate;
        return $this;
    }

    public function getCanceledAt(): ?\DateTimeInterface
    {
        return $this->canceledAt;
    }

    public function setCanceledAt(?\DateTimeInterface $canceledAt): static
    {
        $this->canceledAt = $canceledAt;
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


    public function isInTrial(): bool
    {
        return $this->status === 'trialing' &&
               $this->trialEndDate &&
               $this->trialEndDate > new \DateTime();
    }

    /**
     * @return string|null
     */
    public function getAmount(): ?string
    {
        return $this->amount;
    }

    /**
     * @param string|null $amount
     */
    public function setAmount(?string $amount): void
    {
        $this->amount = $amount;
    }

    /**
     * @return string|null
     */
    public function getPaymentMethod(): ?string
    {
        return $this->paymentMethod;
    }

    /**
     * @param string|null $paymentMethod
     */
    public function setPaymentMethod(?string $paymentMethod): void
    {
        $this->paymentMethod = $paymentMethod;
    }


    #[ORM\PreUpdate]
    public function setUpdatedAtValue(): void
    {
        $this->updatedAt = new \DateTime();
    }

    // Méthodes utilitaires

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isCanceled(): bool
    {
        return $this->status === self::STATUS_CANCELED;
    }

    public function isTrialing(): bool
    {
        return $this->status === self::STATUS_TRIALING;
    }

    public function isExpired(): bool
    {
        return $this->endDate && $this->endDate < new \DateTime();
    }

    public function isMonthly(): bool
    {
        return $this->planType === self::PLAN_TYPE_MONTHLY;
    }

    public function isAnnual(): bool
    {
        return $this->planType === self::PLAN_TYPE_ANNUAL;
    }

    public function getDaysRemaining(): ?int
    {
        if (!$this->endDate) {
            return null;
        }

        $now = new \DateTime();
        if ($this->endDate <= $now) {
            return 0;
        }

        return $now->diff($this->endDate)->days;
    }

    public function getFormattedAmount(): string
    {
        return number_format((float) $this->amount, 2) . ' ' . $this->currency;
    }

    public function __toString(): string
    {
        return sprintf(
            '%s - %s (%s)',
            $this->clinician?->getUser()->getFirstName() ?? 'N/A',
            $this->status
        );
    }

    /**
     * @return SubscriptionPlan|null
     */
    public function getSubscriptionPlan(): ?SubscriptionPlan
    {
        return $this->subscriptionPlan;
    }

    /**
     * @param SubscriptionPlan|null $subscriptionPlan
     */
    public function setSubscriptionPlan(?SubscriptionPlan $subscriptionPlan): void
    {
        $this->subscriptionPlan = $subscriptionPlan;
    }


}
