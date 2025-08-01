<?php

namespace App\Repository;

use App\Entity\SupportTicket;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SupportTicket>
 */
class SupportTicketRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SupportTicket::class);
    }

    /**
     * Trouve les tickets par statut
     */
    public function findByStatus(string $status): array
    {
        return $this->createQueryBuilder('st')
            ->leftJoin('st.user', 'u')
            ->leftJoin('st.assignedTo', 'a')
            ->addSelect('u', 'a')
            ->where('st.status = :status')
            ->setParameter('status', $status)
            ->orderBy('st.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les tickets ouverts
     */
    public function findOpen(): array
    {
        return $this->findByStatus('open');
    }

    /**
     * Trouve les tickets en cours
     */
    public function findInProgress(): array
    {
        return $this->findByStatus('in_progress');
    }

    /**
     * Trouve les tickets par priorité
     */
    public function findByPriority(string $priority): array
    {
        return $this->createQueryBuilder('st')
            ->leftJoin('st.user', 'u')
            ->addSelect('u')
            ->where('st.priority = :priority')
            ->andWhere('st.status NOT IN (:closed_statuses)')
            ->setParameter('priority', $priority)
            ->setParameter('closed_statuses', ['resolved', 'closed'])
            ->orderBy('st.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les tickets urgents
     */
    public function findUrgent(): array
    {
        return $this->findByPriority('urgent');
    }

    /**
     * Trouve les tickets par catégorie
     */
    public function findByCategory(string $category): array
    {
        return $this->createQueryBuilder('st')
            ->leftJoin('st.user', 'u')
            ->addSelect('u')
            ->where('st.category = :category')
            ->setParameter('category', $category)
            ->orderBy('st.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les tickets assignés à un admin
     */
    public function findAssignedTo(int $adminId): array
    {
        return $this->createQueryBuilder('st')
            ->leftJoin('st.user', 'u')
            ->addSelect('u')
            ->where('st.assignedTo = :adminId')
            ->andWhere('st.status NOT IN (:closed_statuses)')
            ->setParameter('adminId', $adminId)
            ->setParameter('closed_statuses', ['resolved', 'closed'])
            ->orderBy('st.priority', 'DESC')
            ->addOrderBy('st.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les tickets sans réponse
     */
    public function findUnanswered(): array
    {
        return $this->createQueryBuilder('st')
            ->leftJoin('st.user', 'u')
            ->addSelect('u')
            ->where('st.adminResponse IS NULL')
            ->andWhere('st.status NOT IN (:closed_statuses)')
            ->setParameter('closed_statuses', ['resolved', 'closed'])
            ->orderBy('st.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Statistiques des tickets
     */
    public function getStatistics(): array
    {
        $qb = $this->createQueryBuilder('st');

        // Total des tickets
        $total = $qb->select('COUNT(st.id)')
            ->getQuery()
            ->getSingleScalarResult();

        // Répartition par statut
        $statusStats = $this->createQueryBuilder('st')
            ->select('st.status, COUNT(st.id) as count')
            ->groupBy('st.status')
            ->getQuery()
            ->getResult();

        // Répartition par priorité (tickets ouverts)
        $priorityStats = $this->createQueryBuilder('st')
            ->select('st.priority, COUNT(st.id) as count')
            ->where('st.status NOT IN (:closed_statuses)')
            ->setParameter('closed_statuses', ['resolved', 'closed'])
            ->groupBy('st.priority')
            ->getQuery()
            ->getResult();

        // Répartition par catégorie
        $categoryStats = $this->createQueryBuilder('st')
            ->select('st.category, COUNT(st.id) as count')
            ->groupBy('st.category')
            ->orderBy('count', 'DESC')
            ->getQuery()
            ->getResult();

        // Temps moyen de première réponse (en minutes)
        $avgFirstResponseTime = $this->createQueryBuilder('st')
            ->select('AVG(st.responseTimeMinutes) as avg_minutes')
            ->where('st.responseTimeMinutes IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();

        // Temps moyen de résolution (en heures)
        $avgResolutionTime = $this->createQueryBuilder('st')
            ->select('AVG(TIMESTAMPDIFF(HOUR, st.createdAt, st.closedAt)) as avg_hours')
            ->where('st.status IN (:closed_statuses)')
            ->setParameter('closed_statuses', ['resolved', 'closed'])
            ->getQuery()
            ->getSingleScalarResult();

        // Satisfaction moyenne
        $avgSatisfaction = $this->createQueryBuilder('st')
            ->select('AVG(st.satisfactionRating) as avg_rating')
            ->where('st.satisfactionRating IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();

        // Tickets par mois (6 derniers mois)
        $monthlyStats = $this->createQueryBuilder('st')
            ->select('MONTH(st.createdAt) as month, YEAR(st.createdAt) as year, COUNT(st.id) as count')
            ->where('st.createdAt >= :sixMonthsAgo')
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
            'categoryStats' => $categoryStats,
            'avgFirstResponseTime' => round($avgFirstResponseTime ?? 0, 1),
            'avgResolutionTime' => round($avgResolutionTime ?? 0, 1),
            'avgSatisfaction' => round($avgSatisfaction ?? 0, 1),
            'monthlyStats' => $monthlyStats
        ];
    }

    /**
     * Recherche avec filtres
     */
    public function findWithFilters(array $criteria = []): array
    {
        $qb = $this->createQueryBuilder('st')
            ->leftJoin('st.user', 'u')
            ->leftJoin('st.assignedTo', 'a')
            ->addSelect('u', 'a');

        if (!empty($criteria['status'])) {
            $qb->andWhere('st.status = :status')
                ->setParameter('status', $criteria['status']);
        }

        if (!empty($criteria['priority'])) {
            $qb->andWhere('st.priority = :priority')
                ->setParameter('priority', $criteria['priority']);
        }

        if (!empty($criteria['category'])) {
            $qb->andWhere('st.category = :category')
                ->setParameter('category', $criteria['category']);
        }

        if (!empty($criteria['assignedTo'])) {
            $qb->andWhere('st.assignedTo = :assignedTo')
                ->setParameter('assignedTo', $criteria['assignedTo']);
        }

        if (!empty($criteria['search'])) {
            $qb->andWhere('st.subject LIKE :search OR st.description LIKE :search OR u.firstName LIKE :search OR u.lastName LIKE :search')
                ->setParameter('search', '%' . $criteria['search'] . '%');
        }

        if (!empty($criteria['dateFrom'])) {
            $qb->andWhere('st.createdAt >= :dateFrom')
                ->setParameter('dateFrom', $criteria['dateFrom']);
        }

        if (!empty($criteria['dateTo'])) {
            $qb->andWhere('st.createdAt <= :dateTo')
                ->setParameter('dateTo', $criteria['dateTo']);
        }

        return $qb->orderBy('st.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function save(SupportTicket $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(SupportTicket $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
