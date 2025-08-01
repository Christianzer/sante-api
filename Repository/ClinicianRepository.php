<?php

namespace App\Repository;

use App\Entity\Clinician;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Clinician>
 */
class ClinicianRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Clinician::class);
    }

    /**
     * Find clinician by user ID
     */
    public function findByUserId(int $userId): ?Clinician
    {
        return $this->createQueryBuilder('c')
            ->innerJoin('c.user', 'u')
            ->where('u.id = :userId')
            ->setParameter('userId', $userId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find verified clinicians accepting new patients within radius
     */
    public function findAvailableByLocationRadius(
        float $latitude,
        float $longitude,
        int $radiusKm,
        array $specialties = [],
        array $languages = []
    ): array {
        $qb = $this->createQueryBuilder('c')
            ->innerJoin('c.user', 'u')
            ->where('c.isVerified = :verified')
            ->andWhere('c.acceptingNewPatients = :accepting')
            ->andWhere('u.isActive = :active')
            ->setParameter('verified', true)
            ->setParameter('accepting', true)
            ->setParameter('active', true);

        // Add location filter if coordinates provided
        if ($latitude && $longitude) {
            $qb->andWhere('c.latitude IS NOT NULL')
               ->andWhere('c.longitude IS NOT NULL');
        }

        // Add specialty filter
        if (!empty($specialties)) {
            $qb->andWhere('JSON_OVERLAPS(c.specialties, :specialties) = 1')
               ->setParameter('specialties', json_encode($specialties));
        }

        // Add language filter
        if (!empty($languages)) {
            $qb->andWhere('JSON_OVERLAPS(c.languages, :languages) = 1')
               ->setParameter('languages', json_encode($languages));
        }

        $clinicians = $qb->getQuery()->getResult();

        // Calculate distance if coordinates provided
        if ($latitude && $longitude) {
            $filtered = [];
            foreach ($clinicians as $clinician) {
                if ($clinician->hasCoordinates()) {
                    $distance = $this->calculateDistance(
                        $latitude,
                        $longitude,
                        (float)$clinician->getLatitude(),
                        (float)$clinician->getLongitude()
                    );

                    if ($distance <= $radiusKm) {
                        $clinician->distance = $distance;
                        $filtered[] = $clinician;
                    }
                }
            }

            // Sort by distance
            usort($filtered, fn($a, $b) => $a->distance <=> $b->distance);
            return $filtered;
        }

        return $clinicians;
    }

    /**
     * Find clinicians by specialty
     */
    public function findBySpecialty(string $specialty): array
    {
        return $this->createQueryBuilder('c')
            ->where('JSON_CONTAINS(c.specialties, :specialty)')
            ->setParameter('specialty', json_encode($specialty))
            ->getQuery()
            ->getResult();
    }

    /**
     * Find clinicians by INAMI number
     */
    public function findByInamiNumber(string $inamiNumber): ?Clinician
    {
        return $this->createQueryBuilder('c')
            ->where('c.inamiNumber = :inami')
            ->setParameter('inami', $inamiNumber)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Trouve les sage-femmes en attente de validation
     */
    public function findPendingValidation(): array
    {
        return $this->createQueryBuilder('m')
            ->leftJoin('m.user', 'u')
            ->addSelect('u')
            ->where('m.isVerified = false')
            ->andWhere('m.rejectionReason IS NULL')
            ->orderBy('m.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find verified clinicians
     */
    public function findVerified(): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.isVerified = :verified')
            ->setParameter('verified', true)
            ->orderBy('c.verifiedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find unverified clinicians
     */
    public function findUnverified(): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.isVerified = :verified')
            ->setParameter('verified', false)
            ->orderBy('c.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Get clinician statistics
     */
    public function getClinicianStatistics(): array
    {
        $qb = $this->createQueryBuilder('c');

        return [
            'total' => $qb->select('COUNT(c.id)')->getQuery()->getSingleScalarResult(),
            'verified' => $this->createQueryBuilder('c2')
                ->select('COUNT(c2.id)')
                ->where('c2.isVerified = :verified')
                ->setParameter('verified', true)
                ->getQuery()
                ->getSingleScalarResult(),
            'accepting_patients' => $this->createQueryBuilder('c3')
                ->select('COUNT(c3.id)')
                ->where('c3.acceptingNewPatients = :accepting')
                ->andWhere('c3.isVerified = :verified')
                ->setParameter('accepting', true)
                ->setParameter('verified', true)
                ->getQuery()
                ->getSingleScalarResult(),
            'with_location' => $this->createQueryBuilder('c4')
                ->select('COUNT(c4.id)')
                ->where('c4.latitude IS NOT NULL')
                ->andWhere('c4.longitude IS NOT NULL')
                ->getQuery()
                ->getSingleScalarResult()
        ];
    }

    /**
     * Calculate distance between two points using Haversine formula
     */
    private function calculateDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371; // km

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat/2) * sin($dLat/2) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon/2) * sin($dLon/2);
        $c = 2 * atan2(sqrt($a), sqrt(1-$a));

        return $earthRadius * $c;
    }

    /**
     * Search clinicians with filters
     */
    public function searchClinicians(array $criteria): array
    {
        $qb = $this->createQueryBuilder('c')
            ->innerJoin('c.user', 'u')
            ->where('c.isVerified = :verified')
            ->andWhere('u.isActive = :active')
            ->setParameter('verified', true)
            ->setParameter('active', true);

        if (isset($criteria['accepting_patients']) && $criteria['accepting_patients']) {
            $qb->andWhere('c.acceptingNewPatients = :accepting')
               ->setParameter('accepting', true);
        }

        if (isset($criteria['min_experience']) && $criteria['min_experience'] > 0) {
            $qb->andWhere('c.experienceYears >= :minExp')
               ->setParameter('minExp', $criteria['min_experience']);
        }

        if (isset($criteria['max_rate']) && $criteria['max_rate'] > 0) {
            $qb->andWhere('c.conventionalRates <= :maxRate')
               ->setParameter('maxRate', $criteria['max_rate']);
        }

        return $qb->getQuery()->getResult();
    }

    public function save(Clinician $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Clinician $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
