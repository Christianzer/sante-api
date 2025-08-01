<?php

namespace App\DTO\Speciality;
use Symfony\Component\Validator\Constraints as Assert;

class CreateSpecialtyDTO
{
    #[Assert\NotBlank(message: 'Le nom de la spécialité est obligatoire')]
    #[Assert\Length(
        min: 2,
        max: 100,
        minMessage: 'Le nom doit contenir au moins {{ limit }} caractères',
        maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères'
    )]
    public ?string $name = null;


    #[Assert\NotBlank(message: 'Le code est obligatoire')]
    #[Assert\Length(
        min: 2,
        max: 100,
        minMessage: 'Le code doit contenir au moins {{ limit }} caractères',
        maxMessage: 'Le code ne peut pas dépasser {{ limit }} caractères'
    )]
    public ?string $code = null;


    #[Assert\Length(
        max: 50,
        maxMessage: 'La catégorie ne peut pas dépasser {{ limit }} caractères'
    )]
    public ?string $category = null;

    #[Assert\Length(
        max: 500,
        maxMessage: 'La description ne peut pas dépasser {{ limit }} caractères'
    )]
    public ?string $description = null;

    public bool $isActive = true;

    public function __construct(
        ?string $name = null,
        ?string $description = null,
        ?string $code = null,
        ?string $category = null,
        bool $isActive = true
    ) {
        $this->name = $name;
        $this->description = $description;
        $this->isActive = $isActive;
        $this->code = $code;
        $this->category = $category;
    }

    public static function fromArray(array $data): self
    {
        return new self(
            $data['name'] ?? null,
            $data['description'] ?? null,
            $data['code'] ?? null,
            $data['category'] ?? null,
            $data['isActive'] ?? true
        );
    }

    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'code' => $this->code,
            'category' => $this->category,
            'isActive' => $this->isActive
        ];
    }
}
