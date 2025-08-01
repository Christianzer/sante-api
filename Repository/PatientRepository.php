<?php

namespace App\Repository;

use App\Entity\Patient;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Patient>
 */
class PatientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Patient::class);
    }

    /**
     * Find patient by user ID
     */
    public function findByUserId(int $userId): ?Patient
    {
        return $this->createQueryBuilder('p')
            ->innerJoin('p.user', 'u')
            ->where('u.id = :userId')
            ->setParameter('userId', $userId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find patients by location within radius
     */
    public function findByLocationRadius(float $latitude, float $longitude, int $radiusKm): array
    {
        $sql = '
            SELECT p.*, u.*, (
                6371 * acos(
                    cos(radians(:latitude)) * 
                    cos(radians(p.latitude)) * 
                    cos(radians(p.longitude) - radians(:longitude)) + 
                    sin(radians(:latitude)) * 
                    sin(radians(p.latitude))
                )
            ) AS distance
            FROM patient p
            INNER JOIN user u ON p.user_id = u.id
            HAVING distance < :radius
            ORDER BY distance
        ';

        $stmt = $this->getEntityManager()->getConnection()->prepare($sql);
        $result = $stmt->executeQuery([
            'latitude' => $latitude,
            'longitude' => $longitude,
            'radius' => $radiusKm
        ]);

        return $result->fetchAllAssociative();
    }

    /**
     * Find patients with allergies
     */
    public function findPatientsWithAllergies(): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.allergies IS NOT NULL')
            ->andWhere('p.allergies != :empty')
            ->setParameter('empty', '')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find patients by number of children
     */
    public function findByNumberOfChildren(int $numberOfChildren): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.numberOfChildren = :numberOfChildren')
            ->setParameter('numberOfChildren', $numberOfChildren)
            ->getQuery()
            ->getResult();
    }

    /**
     * Get patient statistics
     */
    public function getPatientStatistics(): array
    {
        $qb = $this->createQueryBuilder('p');
        
        return [
            'total' => $qb->select('COUNT(p.id)')->getQuery()->getSingleScalarResult(),
            'with_allergies' => $this->createQueryBuilder('p2')
                ->select('COUNT(p2.id)')
                ->where('p2.allergies IS NOT NULL')
                ->andWhere('p2.allergies != :empty')
                ->setParameter('empty', '')
                ->getQuery()
                ->getSingleScalarResult(),
            'with_children' => $this->createQueryBuilder('p3')
                ->select('COUNT(p3.id)')
                ->where('p3.numberOfChildren > 0')
                ->getQuery()
                ->getSingleScalarResult(),
            'with_location' => $this->createQueryBuilder('p4')
                ->select('COUNT(p4.id)')
                ->where('p4.latitude IS NOT NULL')
                ->andWhere('p4.longitude IS NOT NULL')
                ->getQuery()
                ->getSingleScalarResult()
        ];
    }
}