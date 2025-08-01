<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use App\Repository\CountryTranslationRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use OpenApi\Attributes as OA;

#[ORM\Entity(repositoryClass: CountryTranslationRepository::class)]
#[ORM\UniqueConstraint(name: 'country_locale_unique', columns: ['country_id', 'locale'])]
#[ApiResource(
    normalizationContext: ['groups' => ['country_translation:read']],
)]
#[OA\Schema(
    title: 'CountryTranslation',
    description: 'Traduction des noms de pays',
    type: 'object'
)]
class CountryTranslation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['country_translation:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['country_translation:read'])]
    private ?Country $country = null;

    #[ORM\Column(length: 5)]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: ['fr', 'en', 'nl', 'de', 'es'])]
    #[Groups(['country_translation:read'])]
    private ?string $locale = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Groups(['country_translation:read'])]
    private ?string $name = null;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): static
    {
        $this->locale = $locale;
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
}
