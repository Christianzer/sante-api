<?php

namespace App\Repository;

use App\Entity\Specialty;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Specialty>
 */
class SpecialtyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Specialty::class);
    }

    /**
     * Find all active specialties ordered by sort order
     */
    public function findActive(): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('s.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find specialties by category
     */
    public function findByCategory(string $category): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.category = :category')
            ->andWhere('s.isActive = :active')
            ->setParameter('category', $category)
            ->setParameter('active', true)
            ->orderBy('s.sortOrder', 'ASC')
            ->addOrderBy('s.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find specialty by code
     */
    public function findByCode(string $code): ?Specialty
    {
        return $this->createQueryBuilder('s')
            ->where('s.code = :code')
            ->setParameter('code', $code)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Search specialties by name
     */
    public function searchByName(string $query): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.name LIKE :query')
            ->andWhere('s.isActive = :active')
            ->setParameter('query', '%' . $query . '%')
            ->setParameter('active', true)
            ->orderBy('s.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Get all categories
     */
    public function getAllCategories(): array
    {
        $result = $this->createQueryBuilder('s')
            ->select('DISTINCT s.category')
            ->where('s.category IS NOT NULL')
            ->andWhere('s.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('s.category', 'ASC')
            ->getQuery()
            ->getScalarResult();

        return array_column($result, 'category');
    }

    /**
     * Count specialties by category
     */
    public function countByCategory(): array
    {
        return $this->createQueryBuilder('s')
            ->select('s.category, COUNT(s.id) as specialty_count')
            ->where('s.isActive = :active')
            ->setParameter('active', true)
            ->groupBy('s.category')
            ->orderBy('specialty_count', 'DESC')
            ->getQuery()
            ->getResult();
    }


    /**
     * Récupère toutes les catégories distinctes
     */
    public function getDistinctCategories(): array
    {
        return $this->createQueryBuilder('s')
            ->select('DISTINCT s.category')
            ->andWhere('s.category IS NOT NULL')
            ->andWhere('s.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('s.category', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();
    }

    /**
     * Find most popular specialties (most used by clinicians)
     */
    public function findMostPopular(int $limit = 10): array
    {
        return $this->createQueryBuilder('s')
            ->select('s, COUNT(c.id) as clinician_count')
            ->leftJoin('s.clinicians', 'c')
            ->where('s.isActive = :active')
            ->setParameter('active', true)
            ->groupBy('s.id')
            ->orderBy('clinician_count', 'DESC')
            ->addOrderBy('s.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find specialties by multiple codes
     */
    public function findByCodes(array $codes): array
    {
        if (empty($codes)) {
            return [];
        }

        return $this->createQueryBuilder('s')
            ->where('s.code IN (:codes)')
            ->andWhere('s.isActive = :active')
            ->setParameter('codes', $codes)
            ->setParameter('active', true)
            ->orderBy('s.sortOrder', 'ASC')
            ->addOrderBy('s.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Get specialty statistics
     */
    public function getSpecialtyStatistics(): array
    {
        $qb = $this->createQueryBuilder('s');

        return [
            'total' => $qb->select('COUNT(s.id)')->getQuery()->getSingleScalarResult(),
            'active' => $this->createQueryBuilder('s2')
                ->select('COUNT(s2.id)')
                ->where('s2.isActive = :active')
                ->setParameter('active', true)
                ->getQuery()
                ->getSingleScalarResult(),
            'categories' => count($this->getAllCategories()),
            'most_popular' => $this->findMostPopular(1)[0] ?? null
        ];
    }


    public function canBeDeleted(Specialty $specialty): bool
    {
        return $this->createQueryBuilder('s')
                ->select('COUNT(m.id)')
                ->leftJoin('s.midwives', 'm')
                ->andWhere('s.id = :id')
                ->setParameter('id', $specialty->getId())
                ->getQuery()
                ->getSingleScalarResult() == 0;
    }

    public function findBySearchTerm(?string $search = null): array
    {
        $qb = $this->createQueryBuilder('s');

        if ($search) {
            $qb->andWhere('s.name LIKE :search OR s.description LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        return $qb->orderBy('s.name', 'ASC')
            ->getQuery()
            ->getResult();
    }


    public function save(Specialty $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Specialty $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
