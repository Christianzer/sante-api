<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use App\Repository\NotificationTemplateRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use OpenApi\Attributes as OA;

#[ORM\Entity(repositoryClass: NotificationTemplateRepository::class)]
#[ORM\UniqueConstraint(name: 'template_type_locale_unique', columns: ['type', 'locale'])]
#[ApiResource(
    normalizationContext: ['groups' => ['notification_template:read']],
    denormalizationContext: ['groups' => ['notification_template:write']],
)]
#[OA\Schema(
    title: 'NotificationTemplate',
    description: 'Template de notification multilingue',
    type: 'object'
)]
class NotificationTemplate
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['notification_template:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: [
        'appointment_reminder',
        'appointment_confirmation',
        'appointment_cancellation',
        'new_message',
        'account_update',
        'promotional_offer',
        'emergency_alert',
        'verification_complete',
        'subscription_expiring',
        'payment_confirmation'
    ])]
    #[Groups(['notification_template:read', 'notification_template:write'])]
    private ?string $type = null;

    #[ORM\Column(length: 5)]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: ['fr', 'en', 'nl', 'de', 'es'])]
    #[Groups(['notification_template:read', 'notification_template:write'])]
    private ?string $locale = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Groups(['notification_template:read', 'notification_template:write'])]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    #[Groups(['notification_template:read', 'notification_template:write'])]
    private ?string $content = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['notification_template:read', 'notification_template:write'])]
    private ?string $emailSubject = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['notification_template:read', 'notification_template:write'])]
    private ?string $emailContent = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['notification_template:read', 'notification_template:write'])]
    private ?string $smsContent = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['notification_template:read', 'notification_template:write'])]
    private ?array $variables = [];

    public function __construct()
    {
        $this->variables = [];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;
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

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        return $this;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function setContent(string $content): static
    {
        $this->content = $content;
        return $this;
    }

    public function getEmailSubject(): ?string
    {
        return $this->emailSubject;
    }

    public function setEmailSubject(?string $emailSubject): static
    {
        $this->emailSubject = $emailSubject;
        return $this;
    }

    public function getEmailContent(): ?string
    {
        return $this->emailContent;
    }

    public function setEmailContent(?string $emailContent): static
    {
        $this->emailContent = $emailContent;
        return $this;
    }

    public function getSmsContent(): ?string
    {
        return $this->smsContent;
    }

    public function setSmsContent(?string $smsContent): static
    {
        $this->smsContent = $smsContent;
        return $this;
    }

    public function getVariables(): ?array
    {
        return $this->variables;
    }

    public function setVariables(?array $variables): static
    {
        $this->variables = $variables ?? [];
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

    public function renderContent(array $variables = []): string
    {
        $content = $this->content;
        foreach ($variables as $key => $value) {
            $content = str_replace('{{' . $key . '}}', $value, $content);
        }
        return $content;
    }

    public function renderEmailContent(array $variables = []): ?string
    {
        if (!$this->emailContent) {
            return null;
        }

        $content = $this->emailContent;
        foreach ($variables as $key => $value) {
            $content = str_replace('{{' . $key . '}}', $value, $content);
        }
        return $content;
    }

    public function renderSmsContent(array $variables = []): ?string
    {
        if (!$this->smsContent) {
            return null;
        }

        $content = $this->smsContent;
        foreach ($variables as $key => $value) {
            $content = str_replace('{{' . $key . '}}', $value, $content);
        }
        return $content;
    }
}
