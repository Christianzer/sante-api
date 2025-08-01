<?php

namespace App\Repository;

use App\Entity\UserReport;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserReport>
 */
class UserReportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserReport::class);
    }

    /**
     * Trouve les signalements par statut
     */
    public function findByStatus(string $status): array
    {
        return $this->createQueryBuilder('ur')
            ->leftJoin('ur.reporterUser', 'reporter')
            ->leftJoin('ur.reportedUser', 'reported')
            ->leftJoin('ur.assignedTo', 'assigned')
            ->addSelect('reporter', 'reported', 'assigned')
            ->where('ur.status = :status')
            ->setParameter('status', $status)
            ->orderBy('ur.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les signalements en attente
     */
    public function findPending(): array
    {
        return $this->findByStatus('pending');
    }

    /**
     * Trouve les signalements en cours
     */
    public function findInProgress(): array
    {
        return $this->findByStatus('in_progress');
    }

    /**
     * Trouve les signalements par priorité
     */
    public function findByPriority(string $priority): array
    {
        return $this->createQueryBuilder('ur')
            ->leftJoin('ur.reporterUser', 'reporter')
            ->leftJoin('ur.reportedUser', 'reported')
            ->addSelect('reporter', 'reported')
            ->where('ur.priority = :priority')
            ->andWhere('ur.status NOT IN (:resolved_statuses)')
            ->setParameter('priority', $priority)
            ->setParameter('resolved_statuses', ['resolved', 'rejected'])
            ->orderBy('ur.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les signalements critiques non résolus
     */
    public function findCritical(): array
    {
        return $this->findByPriority('critical');
    }

    /**
     * Trouve les signalements par type
     */
    public function findByType(string $reportType): array
    {
        return $this->createQueryBuilder('ur')
            ->leftJoin('ur.reporterUser', 'reporter')
            ->leftJoin('ur.reportedUser', 'reported')
            ->addSelect('reporter', 'reported')
            ->where('ur.reportType = :reportType')
            ->setParameter('reportType', $reportType)
            ->orderBy('ur.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les signalements concernant un utilisateur spécifique
     */
    public function findByReportedUser(int $userId): array
    {
        return $this->createQueryBuilder('ur')
            ->leftJoin('ur.reporterUser', 'reporter')
            ->leftJoin('ur.reportedUser', 'reported')
            ->addSelect('reporter', 'reported')
            ->where('ur.reportedUser = :userId')
            ->setParameter('userId', $userId)
            ->orderBy('ur.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Statistiques des signalements
     */
    public function getStatistics(): array
    {
        $qb = $this->createQueryBuilder('ur');

        // Total des signalements
        $total = $qb->select('COUNT(ur.id)')
            ->getQuery()
            ->getSingleScalarResult();

        // Répartition par statut
        $statusStats = $this->createQueryBuilder('ur')
            ->select('ur.status, COUNT(ur.id) as count')
            ->groupBy('ur.status')
            ->getQuery()
            ->getResult();

        // Répartition par priorité
        $priorityStats = $this->createQueryBuilder('ur')
            ->select('ur.priority, COUNT(ur.id) as count')
            ->where('ur.status NOT IN (:resolved_statuses)')
            ->setParameter('resolved_statuses', ['resolved', 'rejected'])
            ->groupBy('ur.priority')
            ->getQuery()
            ->getResult();

        // Répartition par type
        $typeStats = $this->createQueryBuilder('ur')
            ->select('ur.reportType, COUNT(ur.id) as count')
            ->groupBy('ur.reportType')
            ->orderBy('count', 'DESC')
            ->getQuery()
            ->getResult();

        // Temps moyen de résolution (en jours)
        $avgResolutionTime = $this->createQueryBuilder('ur')
            ->select('AVG(DATEDIFF(ur.resolvedAt, ur.createdAt)) as avg_days')
            ->where('ur.status = :resolved')
            ->setParameter('resolved', 'resolved')
            ->getQuery()
            ->getSingleScalarResult();

        // Signalements par mois (6 derniers mois)
        $monthlyStats = $this->createQueryBuilder('ur')
            ->select('MONTH(ur.createdAt) as month, YEAR(ur.createdAt) as year, COUNT(ur.id) as count')
            ->where('ur.createdAt >= :sixMonthsAgo')
            ->setParameter('sixMonthsAgo', new \DateTime('-6 months'))
            ->groupBy('year', 'month')
            ->orderBy('year', 'ASC')
            ->addOrderBy('month', 'ASC')
            ->getQuery()
            ->getResult();

        return [
            'total' => $total,
            'statusStats' => $statusStats,
            'priorityStats' => $priorityStats,
            'typeStats' => $typeStats,
            'avgResolutionTime' => round($avgResolutionTime ?? 0, 1),
            'monthlyStats' => $monthlyStats
        ];
    }

    /**
     * Trouve les signalements assignés à un admin
     */
    public function findAssignedTo(int $adminId): array
    {
        return $this->createQueryBuilder('ur')
            ->leftJoin('ur.reporterUser', 'reporter')
            ->leftJoin('ur.reportedUser', 'reported')
            ->addSelect('reporter', 'reported')
            ->where('ur.assignedTo = :adminId')
            ->andWhere('ur.status NOT IN (:resolved_statuses)')
            ->setParameter('adminId', $adminId)
            ->setParameter('resolved_statuses', ['resolved', 'rejected'])
            ->orderBy('ur.priority', 'DESC')
            ->addOrderBy('ur.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche avancée avec filtres
     */
    public function findWithFilters(array $criteria = []): array
    {
        $qb = $this->createQueryBuilder('ur')
            ->leftJoin('ur.reporterUser', 'reporter')
            ->leftJoin('ur.reportedUser', 'reported')
            ->leftJoin('ur.assignedTo', 'assigned')
            ->addSelect('reporter', 'reported', 'assigned');

        if (!empty($criteria['status'])) {
            $qb->andWhere('ur.status = :status')
                ->setParameter('status', $criteria['status']);
        }

        if (!empty($criteria['priority'])) {
            $qb->andWhere('ur.priority = :priority')
                ->setParameter('priority', $criteria['priority']);
        }

        if (!empty($criteria['reportType'])) {
            $qb->andWhere('ur.reportType = :reportType')
                ->setParameter('reportType', $criteria['reportType']);
        }

        if (!empty($criteria['assignedTo'])) {
            $qb->andWhere('ur.assignedTo = :assignedTo')
                ->setParameter('assignedTo', $criteria['assignedTo']);
        }

        if (!empty($criteria['dateFrom'])) {
            $qb->andWhere('ur.createdAt >= :dateFrom')
                ->setParameter('dateFrom', $criteria['dateFrom']);
        }

        if (!empty($criteria['dateTo'])) {
            $qb->andWhere('ur.createdAt <= :dateTo')
                ->setParameter('dateTo', $criteria['dateTo']);
        }

        return $qb->orderBy('ur.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function save(UserReport $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(UserReport $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
