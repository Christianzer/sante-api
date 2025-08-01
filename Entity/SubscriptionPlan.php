<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use App\DTO\Subscription\CreateStripePlanDTO;
use App\State\Subscriptions\CreateStripePlanProcessor;
use App\Repository\SubscriptionPlanRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use OpenApi\Attributes as OA;

#[ORM\Entity(repositoryClass: SubscriptionPlanRepository::class)]
#[ApiResource(
    operations: [
        new Post(
            uriTemplate: '/admin/plans',
            description: 'Créer un nouveau plan d\'abonnement via Stripe',
            denormalizationContext: ['groups' => ['subscription_plan:write']],
            security: "is_granted('ROLE_ADMIN')",
            securityMessage: 'Seuls les administrateurs peuvent créer des plans d\'abonnement.',
            input: CreateStripePlanDTO::class,
            processor: CreateStripePlanProcessor::class
        )
    ],
    normalizationContext: ['groups' => ['subscription_plan:read']]
)]
#[OA\Schema(
    title: 'SubscriptionPlan',
    description: 'Plan d\'abonnement mensuel pour les sage-femmes',
    type: 'object'
)]
class SubscriptionPlan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['subscription_plan:read','subscription:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Groups(['subscription_plan:read','subscription:read','subscription:admin','payment:read', 'payment:list'])]
    private ?string $name = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['subscription_plan:read','subscription:read'])]
    private ?string $description = null;


    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    #[Groups(['subscription_plan:read','subscription:read'])]
    private ?float $price = null;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: ['month', 'year'])]
    #[Groups(['subscription_plan:read','subscription:read'])]
    private string $billingInterval = 'month';

    #[ORM\Column(length: 3)]
    #[Assert\Choice(choices: ['EUR', 'USD', 'GBP'])]
    #[Groups(['subscription_plan:read'])]
    private string $currency = 'EUR';


    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\PositiveOrZero]
    #[Groups(['subscription_plan:read'])]
    private int $trialPeriodDays = 60;

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['subscription_plan:read'])]
    private bool $isActive = true;

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['subscription_plan:read'])]
    private bool $isPublic = true;

    #[ORM\Column(type: Types::INTEGER)]
    #[Groups(['subscription_plan:read'])]
    private int $displayOrder = 0;

    #[ORM\Column(length: 255, unique: true)]
    #[Groups(['subscription_plan:read'])]
    private ?string $stripeProductId = null;

    #[ORM\Column(length: 255, unique: true)]
    #[Groups(['subscription_plan:read'])]
    private ?string $stripePriceId = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $stripeMetadata = [];

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['subscription_plan:read'])]
    private ?\DateTimeInterface $createdAt;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['subscription_plan:read'])]
    private ?\DateTimeInterface $updatedAt;

    #[ORM\OneToMany(mappedBy: 'subscriptionPlan', targetEntity: Subscription::class, orphanRemoval: true)]
    private Collection $subscriptions;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
        $this->subscriptions = new ArrayCollection();
        $this->stripeMetadata = [];
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getBillingInterval(): string
    {
        return $this->billingInterval;
    }

    public function setBillingInterval(string $billingInterval): static
    {
        $this->billingInterval = $billingInterval;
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


    public function getTrialPeriodDays(): int
    {
        return $this->trialPeriodDays;
    }

    public function setTrialPeriodDays(int $trialPeriodDays): static
    {
        $this->trialPeriodDays = $trialPeriodDays;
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

    public function getIsPublic(): bool
    {
        return $this->isPublic;
    }

    public function setIsPublic(bool $isPublic): static
    {
        $this->isPublic = $isPublic;
        return $this;
    }

    public function getDisplayOrder(): int
    {
        return $this->displayOrder;
    }

    public function setDisplayOrder(int $displayOrder): static
    {
        $this->displayOrder = $displayOrder;
        return $this;
    }

    public function getStripeProductId(): ?string
    {
        return $this->stripeProductId;
    }

    public function setStripeProductId(string $stripeProductId): static
    {
        $this->stripeProductId = $stripeProductId;
        return $this;
    }

    public function getStripePriceId(): ?string
    {
        return $this->stripePriceId;
    }

    public function setStripePriceId(string $stripePriceId): static
    {
        $this->stripePriceId = $stripePriceId;
        return $this;
    }

    public function getStripeMetadata(): ?array
    {
        return $this->stripeMetadata;
    }

    public function setStripeMetadata(?array $stripeMetadata): static
    {
        $this->stripeMetadata = $stripeMetadata;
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
            $subscription->setSubscriptionPlan($this);
        }

        return $this;
    }

    public function removeSubscription(Subscription $subscription): static
    {
        if ($this->subscriptions->removeElement($subscription)) {
            if ($subscription->getSubscriptionPlan() === $this) {
                $subscription->setSubscriptionPlan(null);
            }
        }

        return $this;
    }

    /**
     * @return float|null
     */
    public function getPrice(): ?float
    {
        return $this->price;
    }

    /**
     * @param float|null $price
     */
    public function setPrice(?float $price): void
    {
        $this->price = $price;
    }




    public function isAnnual(): bool
    {
        return $this->billingInterval === 'year';
    }
}
