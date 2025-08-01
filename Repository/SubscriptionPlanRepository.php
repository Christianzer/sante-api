<?php

namespace App\Repository;

use App\Entity\SubscriptionPlan;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SubscriptionPlan>
 *
 * @method SubscriptionPlan|null find($id, $lockMode = null, $lockVersion = null)
 * @method SubscriptionPlan|null findOneBy(array $criteria, array $orderBy = null)
 * @method SubscriptionPlan[]    findAll()
 * @method SubscriptionPlan[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class SubscriptionPlanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SubscriptionPlan::class);
    }

    /**
     * Trouver tous les plans actifs et publics
     */
    public function findActivePublicPlans(): array
    {
        return $this->createQueryBuilder('sp')
            ->where('sp.isActive = :active')
            ->andWhere('sp.isPublic = :public')
            ->setParameter('active', true)
            ->setParameter('public', true)
            ->orderBy('sp.displayOrder', 'ASC')
            ->addOrderBy('sp.monthlyPrice', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouver un plan par son ID Stripe
     */
    public function findByStripeProductId(string $stripeProductId): ?SubscriptionPlan
    {
        return $this->createQueryBuilder('sp')
            ->where('sp.stripeProductId = :productId')
            ->setParameter('productId', $stripeProductId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Trouver un plan par son prix Stripe
     */
    public function findByStripePriceId(string $stripePriceId): ?SubscriptionPlan
    {
        return $this->createQueryBuilder('sp')
            ->where('sp.stripePriceId = :priceId')
            ->setParameter('priceId', $stripePriceId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Trouver les plans par type
     */
    public function findByPlanType(string $planType): array
    {
        return $this->createQueryBuilder('sp')
            ->where('sp.planType = :planType')
            ->andWhere('sp.isActive = :active')
            ->setParameter('planType', $planType)
            ->setParameter('active', true)
            ->orderBy('sp.displayOrder', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouver les plans dans une fourchette de prix
     */
    public function findByPriceRange(float $minPrice, float $maxPrice): array
    {
        return $this->createQueryBuilder('sp')
            ->where('CAST(sp.monthlyPrice AS DECIMAL(10,2)) BETWEEN :minPrice AND :maxPrice')
            ->andWhere('sp.isActive = :active')
            ->andWhere('sp.isPublic = :public')
            ->setParameter('minPrice', $minPrice)
            ->setParameter('maxPrice', $maxPrice)
            ->setParameter('active', true)
            ->setParameter('public', true)
            ->orderBy('sp.monthlyPrice', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Compter les abonnements actifs pour un plan
     */
    public function countActiveSubscriptions(SubscriptionPlan $plan): int
    {
        return $this->getEntityManager()
            ->createQueryBuilder()
            ->select('COUNT(s.id)')
            ->from('App\Entity\Subscription', 's')
            ->where('s.subscriptionPlan = :plan')
            ->andWhere('s.status IN (:statuses)')
            ->setParameter('plan', $plan)
            ->setParameter('statuses', ['trialing', 'active'])
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Trouver les plans les plus populaires
     */
    public function findMostPopularPlans(int $limit = 5): array
    {
        return $this->getEntityManager()
            ->createQueryBuilder()
            ->select('sp, COUNT(s.id) as subscriptionCount')
            ->from(SubscriptionPlan::class, 'sp')
            ->leftJoin('App\Entity\Subscription', 's', 'WITH', 's.subscriptionPlan = sp.id AND s.status IN (:statuses)')
            ->where('sp.isActive = :active')
            ->andWhere('sp.isPublic = :public')
            ->groupBy('sp.id')
            ->orderBy('subscriptionCount', 'DESC')
            ->addOrderBy('sp.displayOrder', 'ASC')
            ->setParameter('statuses', ['trialing', 'active'])
            ->setParameter('active', true)
            ->setParameter('public', true)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Rechercher des plans par nom ou description
     */
    public function searchPlans(string $query): array
    {
        return $this->createQueryBuilder('sp')
            ->where('sp.name LIKE :query OR sp.description LIKE :query')
            ->andWhere('sp.isActive = :active')
            ->andWhere('sp.isPublic = :public')
            ->setParameter('query', '%' . $query . '%')
            ->setParameter('active', true)
            ->setParameter('public', true)
            ->orderBy('sp.displayOrder', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouver les plans avec fonctionnalité spécifique
     */
    public function findPlansWithFeature(string $feature): array
    {
        return $this->createQueryBuilder('sp')
            ->where('JSON_CONTAINS(sp.features, :feature) = 1')
            ->andWhere('sp.isActive = :active')
            ->andWhere('sp.isPublic = :public')
            ->setParameter('feature', '"' . $feature . '"')
            ->setParameter('active', true)
            ->setParameter('public', true)
            ->orderBy('sp.displayOrder', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Statistiques des plans
     */
    public function getPlansStatistics(): array
    {
        $qb = $this->createQueryBuilder('sp')
            ->select([
                'COUNT(sp.id) as totalPlans',
                'SUM(CASE WHEN sp.isActive = true THEN 1 ELSE 0 END) as activePlans',
                'SUM(CASE WHEN sp.isPublic = true THEN 1 ELSE 0 END) as publicPlans',
                'AVG(CAST(sp.monthlyPrice AS DECIMAL(10,2))) as averagePrice',
                'MIN(CAST(sp.monthlyPrice AS DECIMAL(10,2))) as minPrice',
                'MAX(CAST(sp.monthlyPrice AS DECIMAL(10,2))) as maxPrice'
            ])
            ->getQuery()
            ->getSingleResult();

        // Compter les abonnements par plan
        $subscriptionsByPlan = $this->getEntityManager()
            ->createQueryBuilder()
            ->select('sp.name, COUNT(s.id) as subscriptionCount')
            ->from(SubscriptionPlan::class, 'sp')
            ->leftJoin('App\Entity\Subscription', 's', 'WITH', 's.subscriptionPlan = sp.id')
            ->where('sp.isActive = true')
            ->groupBy('sp.id')
            ->orderBy('subscriptionCount', 'DESC')
            ->getQuery()
            ->getResult();

        return [
            'overview' => $qb,
            'subscriptionsByPlan' => $subscriptionsByPlan
        ];
    }
}