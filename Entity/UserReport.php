<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Put;
use App\Repository\UserReportRepository;
use App\Controller\UserReportController;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserReportRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/admin/reports',
            description: 'Liste des signalements',
            normalizationContext: ['groups' => ['user_report:read', 'user_report:list']],
            security: "is_granted('ROLE_ADMIN')"
        ),
        new Get(
            uriTemplate: '/admin/reports/{id}',
            description: 'Détails d\'un signalement',
            normalizationContext: ['groups' => ['user_report:read', 'user_report:detail']],
            security: "is_granted('ROLE_ADMIN')"
        ),
        new Put(
            uriTemplate: '/admin/reports/{id}/resolve',
            controller: UserReportController::class . '::resolve',
            description: 'Marquer un signalement comme résolu',
            normalizationContext: ['groups' => ['user_report:read', 'user_report:detail']],
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            validate: false
        ),
        new Put(
            uriTemplate: '/admin/reports/{id}/status',
            controller: UserReportController::class . '::changeStatus',
            description: 'Changer le statut d\'un signalement',
            normalizationContext: ['groups' => ['user_report:read', 'user_report:detail']],
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            validate: false
        )
    ],
    paginationItemsPerPage: 20
)]
class UserReport
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['user_report:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['user_report:read', 'user_report:detail'])]
    private ?User $reporterUser = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['user_report:read', 'user_report:detail'])]
    private ?User $reportedUser = null;

    #[ORM\Column(length: 50)]
    #[Groups(['user_report:read'])]
    #[Assert\NotBlank(message: 'Le type de signalement est requis')]
    #[Assert\Choice(
        choices: [
            'inappropriate_behavior', 'harassment', 'fraud', 'spam',
            'fake_profile', 'safety_concern', 'technical_issue', 'other'
        ],
        message: 'Type de signalement invalide'
    )]
    private ?string $reportType = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Groups(['user_report:read'])]
    #[Assert\NotBlank(message: 'La description est requise')]
    #[Assert\Length(
        min: 10,
        max: 2000,
        minMessage: 'La description doit contenir au moins {{ limit }} caractères',
        maxMessage: 'La description ne peut dépasser {{ limit }} caractères'
    )]
    private ?string $description = null;

    #[ORM\Column(length: 30)]
    #[Groups(['user_report:read'])]
    #[Assert\Choice(
        choices: ['pending', 'in_progress', 'resolved', 'rejected', 'escalated'],
        message: 'Statut invalide'
    )]
    private ?string $status = 'pending';

    #[ORM\Column(length: 20)]
    #[Groups(['user_report:read'])]
    #[Assert\Choice(
        choices: ['low', 'medium', 'high', 'critical'],
        message: 'Priorité invalide'
    )]
    private ?string $priority = 'medium';

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['user_report:read'])]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['user_report:read'])]
    private ?\DateTimeInterface $resolvedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[Groups(['user_report:detail'])]
    private ?User $resolvedBy = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['user_report:detail'])]
    private ?string $adminNotes = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['user_report:detail'])]
    private ?string $resolutionDetails = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['user_report:detail'])]
    private ?array $evidence = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['user_report:read'])]
    private ?\DateTimeInterface $updatedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[Groups(['user_report:detail'])]
    private ?User $assignedTo = null;

    #[ORM\Column(length: 50, nullable: true)]
    #[Groups(['user_report:read'])]
    private ?string $category = null;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return User|null
     */
    public function getReporterUser(): ?User
    {
        return $this->reporterUser;
    }

    /**
     * @param User|null $reporterUser
     */
    public function setReporterUser(?User $reporterUser): void
    {
        $this->reporterUser = $reporterUser;
    }

    /**
     * @return User|null
     */
    public function getReportedUser(): ?User
    {
        return $this->reportedUser;
    }

    /**
     * @param User|null $reportedUser
     */
    public function setReportedUser(?User $reportedUser): void
    {
        $this->reportedUser = $reportedUser;
    }

    /**
     * @return string|null
     */
    public function getReportType(): ?string
    {
        return $this->reportType;
    }

    /**
     * @param string|null $reportType
     */
    public function setReportType(?string $reportType): void
    {
        $this->reportType = $reportType;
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
     * @return string|null
     */
    public function getStatus(): ?string
    {
        return $this->status;
    }

    /**
     * @param string|null $status
     */
    public function setStatus(?string $status): void
    {
        $this->status = $status;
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
    public function getResolvedAt(): ?\DateTimeInterface
    {
        return $this->resolvedAt;
    }

    /**
     * @param \DateTimeInterface|null $resolvedAt
     */
    public function setResolvedAt(?\DateTimeInterface $resolvedAt): void
    {
        $this->resolvedAt = $resolvedAt;
    }

    /**
     * @return User|null
     */
    public function getResolvedBy(): ?User
    {
        return $this->resolvedBy;
    }

    /**
     * @param User|null $resolvedBy
     */
    public function setResolvedBy(?User $resolvedBy): void
    {
        $this->resolvedBy = $resolvedBy;
    }

    /**
     * @return string|null
     */
    public function getAdminNotes(): ?string
    {
        return $this->adminNotes;
    }

    /**
     * @param string|null $adminNotes
     */
    public function setAdminNotes(?string $adminNotes): void
    {
        $this->adminNotes = $adminNotes;
    }

    /**
     * @return string|null
     */
    public function getResolutionDetails(): ?string
    {
        return $this->resolutionDetails;
    }

    /**
     * @param string|null $resolutionDetails
     */
    public function setResolutionDetails(?string $resolutionDetails): void
    {
        $this->resolutionDetails = $resolutionDetails;
    }

    /**
     * @return array|null
     */
    public function getEvidence(): ?array
    {
        return $this->evidence;
    }

    /**
     * @param array|null $evidence
     */
    public function setEvidence(?array $evidence): void
    {
        $this->evidence = $evidence;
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
     * @return User|null
     */
    public function getAssignedTo(): ?User
    {
        return $this->assignedTo;
    }

    /**
     * @param User|null $assignedTo
     */
    public function setAssignedTo(?User $assignedTo): void
    {
        $this->assignedTo = $assignedTo;
    }

    /**
     * @return string|null
     */
    public function getCategory(): ?string
    {
        return $this->category;
    }

    /**
     * @param string|null $category
     */
    public function setCategory(?string $category): void
    {
        $this->category = $category;
    }


    #[Groups(['user_report:read'])]
    public function getReporterName(): string
    {
        return $this->reporterUser ?
            sprintf('%s %s', $this->reporterUser->getFirstName(), $this->reporterUser->getLastName()) :
            'Utilisateur supprimé';
    }

    #[Groups(['user_report:read'])]
    public function getReportedName(): string
    {
        return $this->reportedUser ?
            sprintf('%s %s', $this->reportedUser->getFirstName(), $this->reportedUser->getLastName()) :
            'Signalement général';
    }

    #[Groups(['user_report:read'])]
    public function getReportTypeLabel(): string
    {
        return match($this->reportType) {
            'inappropriate_behavior' => 'Comportement inapproprié',
            'harassment' => 'Harcèlement',
            'fraud' => 'Fraude',
            'spam' => 'Spam',
            'fake_profile' => 'Faux profil',
            'safety_concern' => 'Problème de sécurité',
            'technical_issue' => 'Problème technique',
            'other' => 'Autre',
            default => 'Non spécifié'
        };
    }

    #[Groups(['user_report:read'])]
    public function getPriorityLabel(): string
    {
        return match($this->priority) {
            'low' => 'Faible',
            'medium' => 'Moyenne',
            'high' => 'Élevée',
            'critical' => 'Critique',
            default => 'Non spécifiée'
        };
    }

    #[Groups(['user_report:read'])]
    public function getStatusLabel(): string
    {
        return match($this->status) {
            'pending' => 'En attente',
            'in_progress' => 'En cours',
            'resolved' => 'Résolu',
            'rejected' => 'Rejeté',
            'escalated' => 'Escaladé',
            default => 'Inconnu'
        };
    }

    #[Groups(['user_report:read'])]
    public function getDaysOpen(): int
    {
        $endDate = $this->resolvedAt ?? new \DateTime();
        return $this->createdAt->diff($endDate)->days;
    }

    #[Groups(['user_report:read'])]
    public function isResolved(): bool
    {
        return in_array($this->status, ['resolved', 'rejected']);
    }


    public function canBeResolved(): bool
    {
        return !$this->isResolved();
    }

    #[Groups(['user_report:detail','user_report:read'])]
    public function getAssignedToName(): ?string
    {
        return $this->assignedTo ?
            sprintf('%s %s', $this->assignedTo->getFirstName(), $this->assignedTo->getLastName()) :
            null;
    }

    #[Groups(['user_report:detail','user_report:read'])]
    public function getResolvedByName(): ?string
    {
        return $this->resolvedBy ?
            sprintf('%s %s', $this->resolvedBy->getFirstName(), $this->resolvedBy->getLastName()) :
            null;
    }

    public function resolve(User $resolvedBy, string $resolutionDetails = null): void
    {
        $this->status = 'resolved';
        $this->resolvedAt = new \DateTime();
        $this->resolvedBy = $resolvedBy;
        $this->resolutionDetails = $resolutionDetails;
        $this->updatedAt = new \DateTime();
    }

    public function reject(User $rejectedBy, string $reason = null): void
    {
        $this->status = 'rejected';
        $this->resolvedAt = new \DateTime();
        $this->resolvedBy = $rejectedBy;
        $this->resolutionDetails = $reason;
        $this->updatedAt = new \DateTime();
    }

    public function escalate(User $escalatedBy): void
    {
        $this->status = 'escalated';
        $this->priority = 'critical';
        $this->assignedTo = $escalatedBy;
        $this->updatedAt = new \DateTime();
    }

    public function addEvidence(array $evidenceItem): void
    {
        $evidence = $this->evidence ?? [];
        $evidence[] = [
            'type' => $evidenceItem['type'] ?? 'text',
            'content' => $evidenceItem['content'] ?? '',
            'timestamp' => (new \DateTime())->format('Y-m-d H:i:s'),
            'added_by' => $evidenceItem['added_by'] ?? null
        ];
        $this->evidence = $evidence;
        $this->updatedAt = new \DateTime();
    }

}
