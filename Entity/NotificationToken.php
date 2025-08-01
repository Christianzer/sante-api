<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Delete;
use App\Repository\NotificationTokenRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use OpenApi\Attributes as OA;

#[ORM\Entity(repositoryClass: NotificationTokenRepository::class)]
#[ApiResource(
    operations: [
        new Post(
            uriTemplate: '/notification_tokens',
            normalizationContext: ['groups' => ['token:read']],
            denormalizationContext: ['groups' => ['token:write']],
            security: "is_granted('ROLE_USER')",
            securityMessage: 'You must be logged in to create a notification token.'
        ),
        new Delete(),
    ],
    normalizationContext: ['groups' => ['token:read']],
    denormalizationContext: ['groups' => ['token:write']]
)]
#[OA\Schema(
    title: 'NotificationToken',
    description: 'Token de notification push Firebase Cloud Messaging',
    type: 'object'
)]
class NotificationToken
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['token:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'notificationTokens')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['token:read', 'token:write'])]
    private ?User $user = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Groups(['token:read', 'token:write'])]
    private ?string $token = null;

    #[ORM\Column(length: 50)]
    #[Assert\Choice(choices: ['android', 'ios', 'web'])]
    #[Groups(['token:read', 'token:write'])]
    private ?string $platform = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['token:read', 'token:write'])]
    private ?string $deviceId = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['token:read'])]
    private bool $isActive = true;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;
        return $this;
    }

    public function getToken(): ?string
    {
        return $this->token;
    }

    public function setToken(string $token): static
    {
        $this->token = $token;
        return $this;
    }

    public function getPlatform(): ?string
    {
        return $this->platform;
    }

    public function setPlatform(string $platform): static
    {
        $this->platform = $platform;
        return $this;
    }

    public function getDeviceId(): ?string
    {
        return $this->deviceId;
    }

    public function setDeviceId(?string $deviceId): static
    {
        $this->deviceId = $deviceId;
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
}
