<?php

namespace App\Service;

use App\Entity\Specialty;
use App\Repository\SpecialtyRepository;
use App\DTO\Speciality\CreateSpecialtyDTO;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class SpecialtyService
{
    public function __construct(
        private SpecialtyRepository $specialtyRepository,
        private EntityManagerInterface $entityManager,
        private ValidatorInterface $validator
    ) {}

    /**
     * Crée une nouvelle spécialité
     */
    public function createSpecialty(CreateSpecialtyDTO $createSpecialtyDTO): Specialty
    {
        $specialty = new Specialty();
        $this->updateSpecialtyFromDTO($specialty, $createSpecialtyDTO);

        $this->validateSpecialty($specialty);

        $this->specialtyRepository->save($specialty, true);

        return $specialty;
    }

    /**
     * Met à jour une spécialité existante
     */
    public function updateSpecialty(Specialty $specialty, CreateSpecialtyDTO $createSpecialtyDTO): Specialty
    {
        $this->updateSpecialtyFromDTO($specialty, $createSpecialtyDTO);

        $this->validateSpecialty($specialty);

        $this->specialtyRepository->save($specialty, true);

        return $specialty;
    }

    /**
     * Supprime une spécialité si possible
     */
    public function deleteSpecialty(Specialty $specialty): bool
    {
        if (!$this->canDeleteSpecialty($specialty)) {
            throw new \InvalidArgumentException('Cette spécialité ne peut pas être supprimée car elle est utilisée par des sage-femmes');
        }

        $this->specialtyRepository->remove($specialty, true);
        return true;
    }

    /**
     * Active/désactive une spécialité
     */
    public function toggleSpecialty(Specialty $specialty): Specialty
    {
        $specialty->setIsActive(!$specialty->isActive());
        $this->specialtyRepository->save($specialty, true);

        return $specialty;
    }

    /**
     * Récupère toutes les spécialités actives
     */
    public function getActiveSpecialties(): array
    {
        return $this->specialtyRepository->findActive();
    }

    /**
     * Recherche des spécialités
     */
    public function searchSpecialties(?string $search = null): array
    {
        return $this->specialtyRepository->findBySearchTerm($search);
    }

    /**
     * Vérifie si une spécialité peut être supprimée
     */
    public function canDeleteSpecialty(Specialty $specialty): bool
    {
        return $this->specialtyRepository->canBeDeleted($specialty);
    }

    /**
     * Met à jour une spécialité avec les données du DTO
     */
    private function updateSpecialtyFromDTO(Specialty $specialty, CreateSpecialtyDTO $createSpecialtyDTO): void
    {
        if ($createSpecialtyDTO->name !== null) {
            $specialty->setName($createSpecialtyDTO->name);
        }

        if ($createSpecialtyDTO->description !== null) {
            $specialty->setDescription($createSpecialtyDTO->description);
        }

        if ($createSpecialtyDTO->code !== null) {
            $specialty->setCode($createSpecialtyDTO->code);
        }

        if ($createSpecialtyDTO->category !== null) {
            $specialty->setCategory($createSpecialtyDTO->category);
        }

        $specialty->setIsActive($createSpecialtyDTO->isActive);
    }

    /**
     * Valide une spécialité
     */
    private function validateSpecialty(Specialty $specialty): void
    {
        $errors = $this->validator->validate($specialty);

        if (count($errors) > 0) {
            $errorMessages = [];
            foreach ($errors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            throw new \InvalidArgumentException('Erreurs de validation: ' . implode(', ', $errorMessages));
        }
    }

    /**
     * Vérifie si une spécialité avec ce nom existe déjà
     */
    public function isNameUnique(string $name, ?int $excludeId = null): bool
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('COUNT(s.id)')
            ->from(Specialty::class, 's')
            ->where('s.name = :name')
            ->setParameter('name', $name);

        if ($excludeId) {
            $qb->andWhere('s.id != :excludeId')
                ->setParameter('excludeId', $excludeId);
        }

        return $qb->getQuery()->getSingleScalarResult() == 0;
    }

    /**
     * Récupère les statistiques des spécialités
     */
    public function getSpecialtiesStats(): array
    {
        $total = $this->specialtyRepository->count([]);
        $active = $this->specialtyRepository->count(['isActive' => true]);
        $inactive = $total - $active;

        return [
            'total' => $total,
            'active' => $active,
            'inactive' => $inactive
        ];
    }
}
