<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Put;
use App\Repository\SupportTicketRepository;
use App\Controller\SupportTicketController;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
#[ORM\Entity(repositoryClass: SupportTicketRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/admin/support-tickets',
            description: 'Liste des tickets de support',
            normalizationContext: ['groups' => ['support_ticket:read', 'support_ticket:list']],
            security: "is_granted('ROLE_ADMIN')"
        ),
        new Get(
            uriTemplate: '/admin/support-tickets/{id}',
            description: 'Détails d\'un ticket de support',
            normalizationContext: ['groups' => ['support_ticket:read', 'support_ticket:detail']],
            security: "is_granted('ROLE_ADMIN')"
        ),
        new Put(
            uriTemplate: '/admin/support-tickets/{id}/respond',
            controller: SupportTicketController::class . '::respond',
            description: 'Répondre à un ticket de support',
            normalizationContext: ['groups' => ['support_ticket:read', 'support_ticket:detail']],
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            validate: false
        ),
        new Put(
            uriTemplate: '/admin/support-tickets/{id}/close',
            controller: SupportTicketController::class . '::close',
            description: 'Fermer un ticket de support',
            normalizationContext: ['groups' => ['support_ticket:read', 'support_ticket:detail']],
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            validate: false
        )
    ],
    paginationItemsPerPage: 20
)]
class SupportTicket
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['support_ticket:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['support_ticket:read', 'support_ticket:detail'])]
    private ?User $user = null;

    #[ORM\Column(length: 255)]
    #[Groups(['support_ticket:read'])]
    #[Assert\NotBlank(message: 'Le sujet est requis')]
    #[Assert\Length(
        min: 5,
        max: 255,
        minMessage: 'Le sujet doit contenir au moins {{ limit }} caractères',
        maxMessage: 'Le sujet ne peut dépasser {{ limit }} caractères'
    )]
    private ?string $subject = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Groups(['support_ticket:read'])]
    #[Assert\NotBlank(message: 'La description est requise')]
    #[Assert\Length(
        min: 10,
        max: 3000,
        minMessage: 'La description doit contenir au moins {{ limit }} caractères',
        maxMessage: 'La description ne peut dépasser {{ limit }} caractères'
    )]
    private ?string $description = null;

    #[ORM\Column(length: 30)]
    #[Groups(['support_ticket:read'])]
    #[Assert\Choice(
        choices: ['open', 'in_progress', 'waiting_user', 'resolved', 'closed'],
        message: 'Statut invalide'
    )]
    private ?string $status = 'open';

    #[ORM\Column(length: 20)]
    #[Groups(['support_ticket:read'])]
    #[Assert\Choice(
        choices: ['low', 'medium', 'high', 'urgent'],
        message: 'Priorité invalide'
    )]
    private ?string $priority = 'medium';

    #[ORM\Column(length: 50)]
    #[Groups(['support_ticket:read'])]
    #[Assert\Choice(
        choices: [
            'account_issue', 'payment_problem', 'technical_bug', 'feature_request',
            'appointment_issue', 'profile_problem', 'login_difficulty', 'general_question', 'other'
        ],
        message: 'Catégorie invalide'
    )]
    private ?string $category = 'general_question';

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups(['support_ticket:read'])]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['support_ticket:read'])]
    private ?\DateTimeInterface $updatedAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['support_ticket:read'])]
    private ?\DateTimeInterface $closedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[Groups(['support_ticket:detail'])]
    private ?User $assignedTo = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[Groups(['support_ticket:detail'])]
    private ?User $closedBy = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['support_ticket:detail'])]
    private ?string $adminResponse = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['support_ticket:detail'])]
    private ?array $conversation = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['support_ticket:detail'])]
    private ?array $attachments = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['support_ticket:detail'])]
    private ?string $internalNotes = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['support_ticket:detail'])]
    private ?int $responseTimeMinutes = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['support_ticket:read'])]
    private ?\DateTimeInterface $firstResponseAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['support_ticket:read'])]
    private ?\DateTimeInterface $lastResponseAt = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['support_ticket:detail'])]
    private ?int $satisfactionRating = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['support_ticket:detail'])]
    private ?string $userFeedback = null;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->conversation = [];
        $this->attachments = [];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return User|null
     */
    public function getUser(): ?User
    {
        return $this->user;
    }

    /**
     * @param User|null $user
     */
    public function setUser(?User $user): void
    {
        $this->user = $user;
    }

    /**
     * @return string|null
     */
    public function getSubject(): ?string
    {
        return $this->subject;
    }

    /**
     * @param string|null $subject
     */
    public function setSubject(?string $subject): void
    {
        $this->subject = $subject;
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
    public function getClosedAt(): ?\DateTimeInterface
    {
        return $this->closedAt;
    }

    /**
     * @param \DateTimeInterface|null $closedAt
     */
    public function setClosedAt(?\DateTimeInterface $closedAt): void
    {
        $this->closedAt = $closedAt;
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
     * @return User|null
     */
    public function getClosedBy(): ?User
    {
        return $this->closedBy;
    }

    /**
     * @param User|null $closedBy
     */
    public function setClosedBy(?User $closedBy): void
    {
        $this->closedBy = $closedBy;
    }

    /**
     * @return string|null
     */
    public function getAdminResponse(): ?string
    {
        return $this->adminResponse;
    }

    /**
     * @param string|null $adminResponse
     */
    public function setAdminResponse(?string $adminResponse): void
    {
        $this->adminResponse = $adminResponse;
    }

    /**
     * @return array|null
     */
    public function getConversation(): ?array
    {
        return $this->conversation;
    }

    /**
     * @param array|null $conversation
     */
    public function setConversation(?array $conversation): void
    {
        $this->conversation = $conversation;
    }

    /**
     * @return array|null
     */
    public function getAttachments(): ?array
    {
        return $this->attachments;
    }

    /**
     * @param array|null $attachments
     */
    public function setAttachments(?array $attachments): void
    {
        $this->attachments = $attachments;
    }

    /**
     * @return string|null
     */
    public function getInternalNotes(): ?string
    {
        return $this->internalNotes;
    }

    /**
     * @param string|null $internalNotes
     */
    public function setInternalNotes(?string $internalNotes): void
    {
        $this->internalNotes = $internalNotes;
    }

    /**
     * @return int|null
     */
    public function getResponseTimeMinutes(): ?int
    {
        return $this->responseTimeMinutes;
    }

    /**
     * @param int|null $responseTimeMinutes
     */
    public function setResponseTimeMinutes(?int $responseTimeMinutes): void
    {
        $this->responseTimeMinutes = $responseTimeMinutes;
    }

    /**
     * @return \DateTimeInterface|null
     */
    public function getFirstResponseAt(): ?\DateTimeInterface
    {
        return $this->firstResponseAt;
    }

    /**
     * @param \DateTimeInterface|null $firstResponseAt
     */
    public function setFirstResponseAt(?\DateTimeInterface $firstResponseAt): void
    {
        $this->firstResponseAt = $firstResponseAt;
    }

    /**
     * @return \DateTimeInterface|null
     */
    public function getLastResponseAt(): ?\DateTimeInterface
    {
        return $this->lastResponseAt;
    }

    /**
     * @param \DateTimeInterface|null $lastResponseAt
     */
    public function setLastResponseAt(?\DateTimeInterface $lastResponseAt): void
    {
        $this->lastResponseAt = $lastResponseAt;
    }

    /**
     * @return int|null
     */
    public function getSatisfactionRating(): ?int
    {
        return $this->satisfactionRating;
    }

    /**
     * @param int|null $satisfactionRating
     */
    public function setSatisfactionRating(?int $satisfactionRating): void
    {
        $this->satisfactionRating = $satisfactionRating;
    }

    /**
     * @return string|null
     */
    public function getUserFeedback(): ?string
    {
        return $this->userFeedback;
    }

    /**
     * @param string|null $userFeedback
     */
    public function setUserFeedback(?string $userFeedback): void
    {
        $this->userFeedback = $userFeedback;
    }


    // Propriétés calculées pour l'API
    #[Groups(['support_ticket:read'])]
    public function getUserName(): string
    {
        return $this->user ?
            sprintf('%s %s', $this->user->getFirstName(), $this->user->getLastName()) :
            'Utilisateur supprimé';
    }

    #[Groups(['support_ticket:read'])]
    public function getCategoryLabel(): string
    {
        return match($this->category) {
            'account_issue' => 'Problème de compte',
            'payment_problem' => 'Problème de paiement',
            'technical_bug' => 'Bug technique',
            'feature_request' => 'Demande de fonctionnalité',
            'appointment_issue' => 'Problème de rendez-vous',
            'profile_problem' => 'Problème de profil',
            'login_difficulty' => 'Difficulté de connexion',
            'general_question' => 'Question générale',
            'other' => 'Autre',
            default => 'Non spécifiée'
        };
    }

    #[Groups(['support_ticket:read'])]
    public function getStatusLabel(): string
    {
        return match($this->status) {
            'open' => 'Ouvert',
            'in_progress' => 'En cours',
            'waiting_user' => 'En attente utilisateur',
            'resolved' => 'Résolu',
            'closed' => 'Fermé',
            default => 'Inconnu'
        };
    }

    #[Groups(['support_ticket:read'])]
    public function getPriorityLabel(): string
    {
        return match($this->priority) {
            'low' => 'Faible',
            'medium' => 'Moyenne',
            'high' => 'Élevée',
            'urgent' => 'Urgente',
            default => 'Non spécifiée'
        };
    }

    #[Groups(['support_ticket:read'])]
    public function getDaysOpen(): int
    {
        $endDate = $this->closedAt ?? new \DateTime();
        return $this->createdAt->diff($endDate)->days;
    }

    #[Groups(['support_ticket:read'])]
    public function isClosed(): bool
    {
        return in_array($this->status, ['resolved', 'closed']);
    }


    public function canBeClosed(): bool
    {
        return !$this->isClosed();
    }

    #[Groups(['support_ticket:read'])]
    public function hasResponse(): bool
    {
        return !empty($this->adminResponse) || !empty($this->conversation);
    }

    #[Groups(['support_ticket:detail'])]
    public function getAssignedToName(): ?string
    {
        return $this->assignedTo ?
            sprintf('%s %s', $this->assignedTo->getFirstName(), $this->assignedTo->getLastName()) :
            null;
    }

    #[Groups(['support_ticket:detail'])]
    public function getClosedByName(): ?string
    {
        return $this->closedBy ?
            sprintf('%s %s', $this->closedBy->getFirstName(), $this->closedBy->getLastName()) :
            null;
    }

    #[Groups(['support_ticket:detail'])]
    public function getConversationCount(): int
    {
        return count($this->conversation ?? []);
    }

    #[Groups(['support_ticket:detail'])]
    public function getAttachmentCount(): int
    {
        return count($this->attachments ?? []);
    }

    public function addConversationMessage(User $author, string $message, string $type = 'response'): void
    {
        $conversation = $this->conversation ?? [];
        $conversation[] = [
            'id' => count($conversation) + 1,
            'author' => [
                'id' => $author->getId(),
                'name' => sprintf('%s %s', $author->getFirstName(), $author->getLastName()),
                'email' => $author->getEmail(),
                'type' => in_array('ROLE_ADMIN', $author->getRoles()) ? 'admin' : 'user'
            ],
            'message' => $message,
            'type' => $type, // 'response', 'note', 'update'
            'timestamp' => (new \DateTime())->format('Y-m-d H:i:s'),
            'created_at' => new \DateTime()
        ];
        $this->conversation = $conversation;
        $this->updatedAt = new \DateTime();
    }

    public function respondToTicket(User $admin, string $response, bool $closeTicket = false): void
    {
        // Ajouter la réponse à la conversation
        $this->addConversationMessage($admin, $response, 'response');

        // Mettre à jour la réponse admin principale
        $this->adminResponse = $response;

        // Mettre à jour les timestamps de réponse
        if (!$this->firstResponseAt) {
            $this->firstResponseAt = new \DateTime();
            $this->responseTimeMinutes = $this->createdAt->diff(new \DateTime())->i +
                ($this->createdAt->diff(new \DateTime())->h * 60) +
                ($this->createdAt->diff(new \DateTime())->days * 24 * 60);
        }
        $this->lastResponseAt = new \DateTime();

        // Assigner automatiquement si pas encore assigné
        if (!$this->assignedTo) {
            $this->assignedTo = $admin;
        }

        // Changer le statut
        if ($closeTicket) {
            $this->status = 'resolved';
            $this->closedAt = new \DateTime();
            $this->closedBy = $admin;
        } else {
            $this->status = $this->status === 'open' ? 'in_progress' : $this->status;
        }

        $this->updatedAt = new \DateTime();
    }

    public function closeTicket(User $admin, string $reason = null): void
    {
        $this->status = 'closed';
        $this->closedAt = new \DateTime();
        $this->closedBy = $admin;
        $this->updatedAt = new \DateTime();

        if ($reason) {
            $this->addConversationMessage($admin, "Ticket fermé : {$reason}", 'update');
        }
    }

    public function addAttachment(array $attachmentData): void
    {
        $attachments = $this->attachments ?? [];
        $attachments[] = [
            'filename' => $attachmentData['filename'] ?? 'unknown',
            'original_name' => $attachmentData['original_name'] ?? $attachmentData['filename'],
            'mime_type' => $attachmentData['mime_type'] ?? 'application/octet-stream',
            'size' => $attachmentData['size'] ?? 0,
            'uploaded_at' => (new \DateTime())->format('Y-m-d H:i:s'),
            'uploaded_by' => $attachmentData['uploaded_by'] ?? null
        ];
        $this->attachments = $attachments;
        $this->updatedAt = new \DateTime();
    }

}
