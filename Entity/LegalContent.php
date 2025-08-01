<?php

namespace App\Entity;

use App\Repository\LegalContentRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: LegalContentRepository::class)]
#[ORM\Table(name: 'legal_content')]
#[ORM\Index(columns: ['content_type'], name: 'idx_content_type')]
#[ORM\Index(columns: ['is_active'], name: 'idx_is_active')]
class LegalContent
{
    public const TYPE_TERMS = 'terms';
    public const TYPE_PRIVACY = 'privacy';
    public const TYPE_ABOUT = 'about';

    public const TYPES = [
        self::TYPE_TERMS,
        self::TYPE_PRIVACY,
        self::TYPE_ABOUT
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 50)]
    #[Assert\NotBlank(message: 'Le type de contenu est obligatoire')]
    #[Assert\Choice(
        choices: self::TYPES,
        message: 'Le type de contenu doit être: {{ choices }}'
    )]
    private string $contentType;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotBlank(message: 'Le titre est obligatoire')]
    #[Assert\Length(
        min: 3,
        max: 255,
        minMessage: 'Le titre doit faire au moins {{ limit }} caractères',
        maxMessage: 'Le titre ne peut pas dépasser {{ limit }} caractères'
    )]
    private string $title;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'Le contenu est obligatoire')]
    #[Assert\Length(
        min: 10,
        minMessage: 'Le contenu doit faire au moins {{ limit }} caractères'
    )]
    private string $content;

    #[ORM\Column(type: 'string', length: 20)]
    #[Assert\NotBlank(message: 'La version est obligatoire')]
    #[Assert\Regex(
        pattern: '/^\d+\.\d+(\.\d+)?$/',
        message: 'La version doit être au format x.y ou x.y.z (ex: 1.0 ou 1.0.1)'
    )]
    private string $version;

    #[ORM\Column(type: 'boolean')]
    private bool $isActive = false;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getContentType(): string
    {
        return $this->contentType;
    }

    public function setContentType(string $contentType): static
    {
        $this->contentType = $contentType;
        $this->updateTimestamp();
        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        $this->updateTimestamp();
        return $this;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): static
    {
        $this->content = $content;
        $this->updateTimestamp();
        return $this;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function setVersion(string $version): static
    {
        $this->version = $version;
        $this->updateTimestamp();
        return $this;
    }



    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;
        $this->updateTimestamp();
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function updateTimestamp(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * Retourne le libellé français du type de contenu
     */
    public function getContentTypeLabel(): string
    {
        return match ($this->contentType) {
            self::TYPE_TERMS => 'Conditions générales d\'utilisation',
            self::TYPE_PRIVACY => 'Politique de confidentialité',
            self::TYPE_ABOUT => 'À propos de l\'application',
            default => $this->contentType
        };
    }

    /**
     * Vérifie si le contenu peut être publié
     */
    public function canBePublished(): bool
    {
        return !empty($this->title) &&
            !empty($this->content) &&
            !empty($this->version);
    }
}
