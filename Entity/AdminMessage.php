<?php

namespace App\Entity;

use App\Controller\AdminMessageController;
use App\Repository\AdminMessageRepository;
use App\State\AdminMessage\AdminMessageStateProcessor;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Delete;

#[ORM\Entity(repositoryClass: AdminMessageRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/admin/messages',
            description: 'Liste des messages d\'annonce',
            normalizationContext: ['groups' => ['admin_message:read', 'admin_message:list']],
            security: "is_granted('ROLE_ADMIN')"
        ),
        new Get(
            uriTemplate: '/admin/messages/{id}',
            description: 'Détails d\'un message d\'annonce',
            normalizationContext: ['groups' => ['admin_message:read', 'admin_message:detail']],
            security: "is_granted('ROLE_ADMIN')"
        ),
        new Post(
            uriTemplate: '/admin/messages',
            description: 'Créer un message d\'annonce',
            normalizationContext: ['groups' => ['admin_message:read', 'admin_message:detail']],
            denormalizationContext: ['groups' => ['admin_message:write']],
            security: "is_granted('ROLE_ADMIN')",
            processor: AdminMessageStateProcessor::class
        ),
        new Put(
            uriTemplate: '/admin/messages/{id}',
            description: 'Modifier un message d\'annonce',
            normalizationContext: ['groups' => ['admin_message:read', 'admin_message:detail']],
            denormalizationContext: ['groups' => ['admin_message:write']],
            security: "is_granted('ROLE_ADMIN')",
            processor: AdminMessageStateProcessor::class
        ),
        new Post(
            uriTemplate: '/admin/messages/{id}/send',
            controller: AdminMessageController::class . '::send',
            description: 'Envoyer le message aux utilisateurs',
            normalizationContext: ['groups' => ['admin_message:read', 'admin_message:detail']],
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            validate: false
        ),
        new Delete(
            uriTemplate: '/admin/messages/{id}',
            description: 'Supprimer un message d\'annonce',
            security: "is_granted('ROLE_ADMIN')"
        )
    ],
    paginationItemsPerPage: 20
)]
class AdminMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['admin_message:read'])]
    private ?int $id = null;


    #[ORM\Column(length: 255)]
    #[Groups(['admin_message:read', 'admin_message:write'])]
    #[Assert\NotBlank(message: 'Le titre est requis')]
    #[Assert\Length(
        min: 5,
        max: 255,
        minMessage: 'Le titre doit contenir au moins {{ limit }} caractères',
        maxMessage: 'Le titre ne peut dépasser {{ limit }} caractères'
    )]
    private ?string $title = null;


    #[ORM\Column(type: Types::TEXT)]
    #[Groups(['admin_message:read', 'admin_message:write'])]
    #[Assert\NotBlank(message: 'Le contenu est requis')]
    #[Assert\Length(
        min: 10,
        max: 5000,
        minMessage: 'Le contenu doit contenir au moins {{ limit }} caractères',
        maxMessage: 'Le contenu ne peut dépasser {{ limit }} caractères'
    )]
    private ?string $content = null;


    #[ORM\Column(length: 20)]
    #[Groups(['admin_message:read', 'admin_message:write'])]
    #[Assert\NotBlank(message: 'Le type de cible est requis')]
    #[Assert\Choice(
        choices: ['all', 'patients', 'clinician'],
        message: 'Le type de cible doit être: all, patients ou midwives'
    )]
    private ?string $targetType = 'all';


    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['admin_message:read', 'admin_message:detail'])]
    private ?User $createdBy = null;


    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['admin_message:read'])]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['admin_message:read'])]
    private ?\DateTimeInterface $updatedAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['admin_message:read'])]
    private ?\DateTimeInterface $sentAt = null;

    #[ORM\Column]
    #[Groups(['admin_message:read'])]
    private ?bool $isActive = true;


    #[ORM\Column]
    #[Groups(['admin_message:read'])]
    private ?bool $isSent = false;

    #[ORM\Column(nullable: true)]
    #[Groups(['admin_message:detail'])]
    private ?int $recipientsCount = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['admin_message:detail'])]
    private ?int $sentCount = null;

    #[ORM\Column(length: 20)]
    #[Groups(['admin_message:read', 'admin_message:write'])]
    #[Assert\Choice(
        choices: ['info', 'warning', 'success', 'error'],
        message: 'La priorité doit être: info, warning, success ou error'
    )]
    private ?string $priority = 'info';

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['admin_message:read', 'admin_message:write'])]
    private ?\DateTimeInterface $scheduledAt = null;




    public function __construct()
    {
        $this->createdAt = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return string|null
     */
    public function getTitle(): ?string
    {
        return $this->title;
    }

    /**
     * @param string|null $title
     */
    public function setTitle(?string $title): void
    {
        $this->title = $title;
    }


    public function isIsSent(): ?bool
    {
        return $this->isSent;
    }

    public function isIsActive(): ?bool
    {
        return $this->isActive;
    }

    /**
     * @return string|null
     */
    public function getContent(): ?string
    {
        return $this->content;
    }

    /**
     * @param string|null $content
     */
    public function setContent(?string $content): void
    {
        $this->content = $content;
    }

    /**
     * @return string|null
     */
    public function getTargetType(): ?string
    {
        return $this->targetType;
    }

    /**
     * @param string|null $targetType
     */
    public function setTargetType(?string $targetType): void
    {
        $this->targetType = $targetType;
    }

    /**
     * @return User|null
     */
    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    /**
     * @param User|null $createdBy
     */
    public function setCreatedBy(?User $createdBy): void
    {
        $this->createdBy = $createdBy;
    }

    /**
     * @return \DateTimeInterface|null
     */
    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    /**
     * @param \DateTimeInterface|null $createdAt
     */
    public function setCreatedAt(?\DateTimeInterface $createdAt): void
    {
        $this->createdAt = $createdAt;
    }

    /**
     * @return \DateTimeInterface|null
     */
    public function getUpdatedAt(): ?\DateTimeInterface
    {
        return $this->updatedAt;
    }

    /**
     * @param \DateTimeInterface|null $updatedAt
     */
    public function setUpdatedAt(?\DateTimeInterface $updatedAt): void
    {
        $this->updatedAt = $updatedAt;
    }

    /**
     * @return \DateTimeInterface|null
     */
    public function getSentAt(): ?\DateTimeInterface
    {
        return $this->sentAt;
    }

    /**
     * @param \DateTimeInterface|null $sentAt
     */
    public function setSentAt(?\DateTimeInterface $sentAt): void
    {
        $this->sentAt = $sentAt;
    }

    /**
     * @return bool|null
     */
    public function getIsActive(): ?bool
    {
        return $this->isActive;
    }

    /**
     * @param bool|null $isActive
     */
    public function setIsActive(?bool $isActive): void
    {
        $this->isActive = $isActive;
    }

    /**
     * @return bool|null
     */
    public function getIsSent(): ?bool
    {
        return $this->isSent;
    }

    /**
     * @param bool|null $isSent
     */
    public function setIsSent(?bool $isSent): void
    {
        $this->isSent = $isSent;
    }

    /**
     * @return int|null
     */
    public function getRecipientsCount(): ?int
    {
        return $this->recipientsCount;
    }

    /**
     * @param int|null $recipientsCount
     */
    public function setRecipientsCount(?int $recipientsCount): void
    {
        $this->recipientsCount = $recipientsCount;
    }

    /**
     * @return int|null
     */
    public function getSentCount(): ?int
    {
        return $this->sentCount;
    }

    /**
     * @param int|null $sentCount
     */
    public function setSentCount(?int $sentCount): void
    {
        $this->sentCount = $sentCount;
    }

    /**
     * @return string|null
     */
    public function getPriority(): ?string
    {
        return $this->priority;
    }

    /**
     * @param string|null $priority
     */
    public function setPriority(?string $priority): void
    {
        $this->priority = $priority;
    }

    /**
     * @return \DateTimeInterface|null
     */
    public function getScheduledAt(): ?\DateTimeInterface
    {
        return $this->scheduledAt;
    }

    /**
     * @param \DateTimeInterface|null $scheduledAt
     */
    public function setScheduledAt(?\DateTimeInterface $scheduledAt): void
    {
        $this->scheduledAt = $scheduledAt;
    }

    // Propriétés calculées pour l'API
    #[Groups(['admin_message:read'])]
    public function getStatus(): string
    {
        if ($this->isSent) {
            return 'sent';
        }

        if ($this->scheduledAt && $this->scheduledAt > new \DateTime()) {
            return 'scheduled';
        }

        return 'draft';
    }

    #[Groups(['admin_message:read'])]
    public function getCreatedByName(): string
    {
        return $this->createdBy ?
            sprintf('%s %s', $this->createdBy->getFirstName(), $this->createdBy->getLastName()) :
            'Inconnu';
    }

    #[Groups(['admin_message:detail'])]
    public function getDeliveryRate(): ?float
    {
        if (!$this->recipientsCount || !$this->sentCount) {
            return null;
        }

        return round(($this->sentCount / $this->recipientsCount) * 100, 2);
    }


    public function canBeModified(): bool
    {
        return !$this->isSent;
    }

    public function canBeSent(): bool
    {
        return !$this->isSent && $this->isActive;
    }

    public function markAsSent(int $recipientsCount, int $sentCount): void
    {
        $this->isSent = true;
        $this->sentAt = new \DateTime();
        $this->recipientsCount = $recipientsCount;
        $this->sentCount = $sentCount;
        $this->updatedAt = new \DateTime();
    }
}
