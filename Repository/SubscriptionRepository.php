<?php

namespace App\Repository;

use App\Entity\Clinician;
use App\Entity\Subscription;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Subscription>
 */
class SubscriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Subscription::class);
    }

    /**
     * Trouve l'abonnement actif d'une sage-femme
     */
    public function findActiveSubscriptionForClinician(Clinician $clinician): ?Subscription
    {
        return $this->createQueryBuilder('s')
            ->where('s.clinician = :clinician')
            ->andWhere('s.status IN (:activeStatuses)')
            ->andWhere('s.endDate IS NULL OR s.endDate > :now')
            ->setParameter('clinician', $clinician)
            ->setParameter('activeStatuses', [
                Subscription::STATUS_ACTIVE,
                Subscription::STATUS_TRIALING
            ])
            ->setParameter('now', new \DateTime())
            ->orderBy('s.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }


    /**
     * Trouve tous les abonnements actifs
     */
    public function findActiveSubscriptions(): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.status IN (:activeStatuses)')
            ->setParameter('activeStatuses', [
                Subscription::STATUS_ACTIVE,
                Subscription::STATUS_TRIALING,
                Subscription::STATUS_PAST_DUE,
                Subscription::STATUS_UNPAID
            ])
            ->orderBy('s.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }


    /**
     * Trouve les abonnements dont la période d'essai a expiré
     */
    public function findExpiredTrials(): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.status = :trialingStatus')
            ->andWhere('s.trialEndDate <= :now')
            ->setParameter('trialingStatus', Subscription::STATUS_TRIALING)
            ->setParameter('now', new \DateTime())
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les abonnements qui expirent bientôt
     */
    public function findExpiringSubscriptions(int $daysBeforeExpiration = 7): array
    {
        $expirationDate = new \DateTime();
        $expirationDate->add(new \DateInterval('P' . $daysBeforeExpiration . 'D'));

        return $this->createQueryBuilder('s')
            ->where('s.status = :activeStatus')
            ->andWhere('s.endDate BETWEEN :now AND :expirationDate')
            ->setParameter('activeStatus', Subscription::STATUS_ACTIVE)
            ->setParameter('now', new \DateTime())
            ->setParameter('expirationDate', $expirationDate)
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte les abonnements actifs à une date donnée
     */
    public function countActiveSubscriptionsAtDate(\DateTime $date): int
    {
        return $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->where('s.status IN (:activeStatuses)')
            ->andWhere('s.startDate <= :date')
            ->andWhere('s.endDate IS NULL OR s.endDate > :date')
            ->setParameter('activeStatuses', [
                Subscription::STATUS_ACTIVE,
                Subscription::STATUS_TRIALING
            ])
            ->setParameter('date', $date)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Compte les abonnements annulés entre deux dates
     */
    public function countCanceledSubscriptionsBetween(\DateTime $startDate, \DateTime $endDate): int
    {
        return $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->where('s.status = :canceledStatus')
            ->andWhere('s.canceledAt BETWEEN :startDate AND :endDate')
            ->setParameter('canceledStatus', Subscription::STATUS_CANCELED)
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Obtient des statistiques sur les abonnements
     */
    public function getSubscriptionStatistics(): array
    {
        $qb = $this->createQueryBuilder('s')
            ->leftJoin('s.subscriptionPlan', 'sp')
            ->select([
                'COUNT(s.id) as total',
                'SUM(CASE WHEN s.status = :activeStatus THEN 1 ELSE 0 END) as active',
                'SUM(CASE WHEN s.status = :trialingStatus THEN 1 ELSE 0 END) as trialing',
                'SUM(CASE WHEN s.status = :canceledStatus THEN 1 ELSE 0 END) as canceled',
                'SUM(CASE WHEN s.status = :activeStatus AND sp.billingInterval = :monthlyType THEN s.amount ELSE 0 END) as monthly_revenue',
                'SUM(CASE WHEN s.status = :activeStatus AND sp.billingInterval = :annualType THEN s.amount ELSE 0 END) as annual_revenue'
            ])
            ->setParameter('activeStatus', Subscription::STATUS_ACTIVE)
            ->setParameter('trialingStatus', Subscription::STATUS_TRIALING)
            ->setParameter('canceledStatus', Subscription::STATUS_CANCELED)
            ->setParameter('monthlyType', Subscription::PLAN_TYPE_MONTHLY)
            ->setParameter('annualType', Subscription::PLAN_TYPE_ANNUAL);


        return $qb->getQuery()->getSingleResult();
    }

    /**
     * Trouve les abonnements par plan
     */
    public function findBySubscriptionPlan(int $planId): array
    {
        return $this->createQueryBuilder('s')
            ->join('s.subscriptionPlan', 'sp')
            ->where('sp.id = :planId')
            ->setParameter('planId', $planId)
            ->orderBy('s.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les abonnements qui ont échoué récemment
     */
    public function findFailedSubscriptions(): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.status IN (:failedStatuses)')
            ->setParameter('failedStatuses', [
                Subscription::STATUS_PAST_DUE,
                Subscription::STATUS_UNPAID,
                Subscription::STATUS_INCOMPLETE
            ])
            ->orderBy('s.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les revenus par mois
     */
    public function getMonthlyRevenue(int $year): array
    {
        return $this->createQueryBuilder('s')
            ->select([
                'SUBSTRING(s.startDate, 6, 2) as month',
                'SUM(s.amount) as revenue',
                'COUNT(s.id) as subscription_count'
            ])
            ->where('SUBSTRING(s.startDate, 1, 4) = :year')
            ->andWhere('s.status = :activeStatus')
            ->setParameter('year', (string) $year)
            ->setParameter('activeStatus', Subscription::STATUS_ACTIVE)
            ->groupBy('month')
            ->orderBy('month', 'ASC')
            ->getQuery()
            ->getResult();

    }

    /**
     * Trouve les abonnements qui se renouvellent bientôt
     */
    public function findRenewingSubscriptions(int $daysBeforeRenewal = 3): array
    {
        $renewalDate = new \DateTime();
        $renewalDate->add(new \DateInterval('P' . $daysBeforeRenewal . 'D'));

        return $this->createQueryBuilder('s')
            ->where('s.status = :activeStatus')
            ->andWhere('s.endDate BETWEEN :now AND :renewalDate')
            ->setParameter('activeStatus', Subscription::STATUS_ACTIVE)
            ->setParameter('now', new \DateTime())
            ->setParameter('renewalDate', $renewalDate)
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche d'abonnements avec filtres
     */
    public function findWithFilters(array $filters = [], int $offset = 0, int $limit = 20): array
    {
        $qb = $this->createQueryBuilder('s')
            ->leftJoin('s.clinician', 'c')
            ->leftJoin('c.user', 'u')
            ->leftJoin('s.subscriptionPlan', 'sp');

        if (isset($filters['status'])) {
            $qb->andWhere('s.status = :status')
                ->setParameter('status', $filters['status']);
        }

        if (isset($filters['planType'])) {
            $qb->andWhere('s.planType = :planType')
                ->setParameter('planType', $filters['planType']);
        }

        if (isset($filters['planId'])) {
            $qb->andWhere('sp.id = :planId')
                ->setParameter('planId', $filters['planId']);
        }

        if (isset($filters['search'])) {
            $qb->andWhere('u.firstName LIKE :search OR u.lastName LIKE :search OR u.email LIKE :search')
                ->setParameter('search', '%' . $filters['search'] . '%');
        }

        if (isset($filters['startDate'])) {
            $qb->andWhere('s.startDate >= :startDate')
                ->setParameter('startDate', $filters['startDate']);
        }

        if (isset($filters['endDate'])) {
            $qb->andWhere('s.startDate <= :endDate')
                ->setParameter('endDate', $filters['endDate']);
        }

        return $qb->orderBy('s.createdAt', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte le total avec filtres
     */
    public function countWithFilters(array $filters = []): int
    {
        $qb = $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->leftJoin('s.clinician', 'c')
            ->leftJoin('c.user', 'u')
            ->leftJoin('s.subscriptionPlan', 'sp');

        if (isset($filters['status'])) {
            $qb->andWhere('s.status = :status')
                ->setParameter('status', $filters['status']);
        }

        if (isset($filters['planType'])) {
            $qb->andWhere('s.planType = :planType')
                ->setParameter('planType', $filters['planType']);
        }

        if (isset($filters['planId'])) {
            $qb->andWhere('sp.id = :planId')
                ->setParameter('planId', $filters['planId']);
        }

        if (isset($filters['search'])) {
            $qb->andWhere('u.firstName LIKE :search OR u.lastName LIKE :search OR u.email LIKE :search')
                ->setParameter('search', '%' . $filters['search'] . '%');
        }

        if (isset($filters['startDate'])) {
            $qb->andWhere('s.startDate >= :startDate')
                ->setParameter('startDate', $filters['startDate']);
        }

        if (isset($filters['endDate'])) {
            $qb->andWhere('s.startDate <= :endDate')
                ->setParameter('endDate', $filters['endDate']);
        }

        return $qb->getQuery()->getSingleScalarResult();
    }

}
