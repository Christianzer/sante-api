<?php

namespace App\DTO\Subscription;


use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use OpenApi\Attributes as OA;
class UpdateStripePlanDTO
{

    #[Assert\Length(
        min: 3,
        max: 100,
        minMessage: 'Le nom du plan doit contenir au moins {{ limit }} caractères',
        maxMessage: 'Le nom du plan ne peut pas dépasser {{ limit }} caractères'
    )]
    public ?string $name = null;

    #[Assert\Length(
        max: 500,
        maxMessage: 'La description ne peut pas dépasser {{ limit }} caractères'
    )]

    public ?string $description = null;

    #[Assert\Type(type: 'numeric', message: 'Le prix doit être un montant valide')]
    #[Assert\Range(
        notInRangeMessage: 'Le prix doit être entre {{ min }}€ et {{ max }}€',
        min: 0.50,
        max: 999.99
    )]

    public ?float $price = null;

    #[Assert\Choice(
        choices: ['EUR', 'USD', 'GBP'],
        message: 'La devise doit être EUR, USD ou GBP'
    )]
    public string $currency = 'EUR';


    #[Assert\Choice(
        choices: ['month', 'year'],
        message: 'L\'intervalle doit être mensuel ou annuel'
    )]
    public ?string $billingInterval = null;

    #[Assert\Type(type: 'integer', message: 'La période d\'essai doit être un nombre entier')]
    #[Assert\Range(
        notInRangeMessage: 'La période d\'essai doit être entre {{ min }} et {{ max }} jours',
        min: 0,
        max: 365
    )]
    #[Groups(['subscription_plan:write'])]
    #[OA\Property(description: 'Période d\'essai gratuite en jours', example: 60)]
    public int $trialPeriodDays = 60;

    #[Assert\Type(type: 'boolean', message: 'L\'état actif doit être vrai ou faux')]
    #[Groups(['subscription_plan:write'])]
    #[OA\Property(description: 'Le plan est-il actif pour de nouveaux abonnements ?', example: true)]
    public bool $isActive = true;

    public bool $isPublic = true;

    /**
     * @return string|null
     */
    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * @param string|null $name
     */
    public function setName(?string $name): void
    {
        $this->name = $name;
    }

    /**
     * @return string|null
     */
    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * @param string|null $description
     */
    public function setDescription(?string $description): void
    {
        $this->description = $description;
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

    /**
     * @return string
     */
    public function getCurrency(): string
    {
        return $this->currency;
    }

    /**
     * @param string $currency
     */
    public function setCurrency(string $currency): void
    {
        $this->currency = $currency;
    }

    /**
     * @return string|null
     */
    public function getBillingInterval(): ?string
    {
        return $this->billingInterval;
    }

    /**
     * @param string|null $billingInterval
     */
    public function setBillingInterval(?string $billingInterval): void
    {
        $this->billingInterval = $billingInterval;
    }

    /**
     * @return int
     */
    public function getTrialPeriodDays(): int
    {
        return $this->trialPeriodDays;
    }

    /**
     * @param int $trialPeriodDays
     */
    public function setTrialPeriodDays(int $trialPeriodDays): void
    {
        $this->trialPeriodDays = $trialPeriodDays;
    }

    /**
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->isActive;
    }

    /**
     * @param bool $isActive
     */
    public function setIsActive(bool $isActive): void
    {
        $this->isActive = $isActive;
    }

    /**
     * @return bool
     */
    public function isPublic(): bool
    {
        return $this->isPublic;
    }

    /**
     * @param bool $isPublic
     */
    public function setIsPublic(bool $isPublic): void
    {
        $this->isPublic = $isPublic;
    }


}
