<?php

namespace App\Repository;

use App\Entity\Clinician;
use App\Entity\Payment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Payment>
 */
class PaymentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Payment::class);
    }

    /**
     * Trouve les paiements avec filtres et recherche
     */
    public function findWithFilters(array $criteria = [], ?string $search = null, int $offset = 0, int $limit = 20): array
    {
        $qb = $this->createQueryBuilder('p')
            ->leftJoin('p.subscription', 's')
            ->leftJoin('s.clinician', 'c')
            ->leftJoin('c.user', 'u');

        // Filtres de base
        foreach ($criteria as $field => $value) {
            if ($field === 'clinician' && $value instanceof Clinician) {
                $qb->andWhere('c = :clinician')
                    ->setParameter('clinician', $value);
            } elseif (in_array($field, ['status', 'currency'])) {
                $qb->andWhere("p.{$field} = :{$field}")
                    ->setParameter($field, $value);
            }
        }

        // Recherche textuelle
        if ($search) {
            $qb->andWhere('u.firstName LIKE :search OR u.lastName LIKE :search OR u.email LIKE :search OR p.stripePaymentIntentId LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        return $qb->orderBy('p.createdAt', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }



    /**
     * Compte les paiements avec filtres
     */
    public function countWithFilters(array $criteria = [], ?string $search = null): int
    {
        $qb = $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->leftJoin('p.subscription', 's')
            ->leftJoin('s.clinician', 'c')
            ->leftJoin('c.user', 'u');

        // Filtres de base
        foreach ($criteria as $field => $value) {
            if ($field === 'clinician' && $value instanceof Clinician) {
                $qb->andWhere('c = :clinician')
                    ->setParameter('clinician', $value);
            } elseif (in_array($field, ['status', 'currency'])) {
                $qb->andWhere("p.{$field} = :{$field}")
                    ->setParameter($field, $value);
            }
        }

        // Recherche textuelle
        if ($search) {
            $qb->andWhere('u.firstName LIKE :search OR u.lastName LIKE :search OR u.email LIKE :search OR p.stripePaymentIntentId LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        return $qb->getQuery()->getSingleScalarResult();
    }


    /**
     * Statistiques des paiements
     */
    public function getPaymentStatistics(): array
    {
        $qb = $this->createQueryBuilder('p')
            ->select([
                'COUNT(p.id) as total_payments',
                'COUNT(CASE WHEN p.status = :succeeded THEN 1 END) as successful_payments',
                'COUNT(CASE WHEN p.status = :failed THEN 1 END) as failed_payments',
                'COUNT(CASE WHEN p.status = :pending THEN 1 END) as pending_payments',
                'SUM(CASE WHEN p.status = :succeeded AND p.currency = :eur THEN p.amount ELSE 0 END) as total_revenue_eur',
                'SUM(CASE WHEN p.status = :succeeded AND p.currency = :usd THEN p.amount ELSE 0 END) as total_revenue_usd',
                'AVG(CASE WHEN p.status = :succeeded THEN p.amount ELSE NULL END) as average_payment_amount'
            ])
            ->setParameter('succeeded', Payment::STATUS_SUCCEEDED)
            ->setParameter('failed', Payment::STATUS_FAILED)
            ->setParameter('pending', Payment::STATUS_PENDING)
            ->setParameter('eur', Payment::CURRENCY_EUR)
            ->setParameter('usd', Payment::CURRENCY_USD);

        $result = $qb->getQuery()->getSingleResult();

        // Calculer le taux de succès
        $successRate = $result['total_payments'] > 0
            ? ($result['successful_payments'] / $result['total_payments']) * 100
            : 0;

        return [
            'total_payments' => (int) $result['total_payments'],
            'successful_payments' => (int) $result['successful_payments'],
            'failed_payments' => (int) $result['failed_payments'],
            'pending_payments' => (int) $result['pending_payments'],
            'success_rate' => round($successRate, 2),
            'total_revenue_eur' => (float) ($result['total_revenue_eur'] ?? 0),
            'total_revenue_usd' => (float) ($result['total_revenue_usd'] ?? 0),
            'average_payment_amount' => (float) ($result['average_payment_amount'] ?? 0),
        ];
    }



    public function findOneByStripePaymentLinkId(string $paymentLinkId): ?Payment
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.stripePaymentLinkId = :paymentLinkId')
            ->setParameter('paymentLinkId', $paymentLinkId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Revenus totaux (paiements réussis seulement)
     */
    public function getTotalRevenue(): float
    {
        $result = $this->createQueryBuilder('p')
            ->select('SUM(p.amount)')
            ->where('p.status = :status')
            ->setParameter('status', Payment::STATUS_SUCCEEDED)
            ->getQuery()
            ->getSingleScalarResult();

        return (float) ($result ?? 0);
    }

    /**
     * Paiements récents
     */
    public function findRecentPayments(int $limit = 10): array
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.subscription', 's')
            ->leftJoin('s.clinician', 'c')
            ->leftJoin('c.user', 'u')
            ->addSelect('s', 'c', 'u')
            ->orderBy('p.paymentDate', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * Paiements échoués
     */
    public function findFailedPayments(): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.status = :status')
            ->setParameter('status', 'failed')
            ->orderBy('p.paymentDate', 'DESC')
            ->getQuery()
            ->getResult();
    }
    /**
     * Trouve un paiement avec toutes ses relations
     */
    public function findOneWithRelations(int $id): array
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.subscription', 's')
            ->leftJoin('s.clinician', 'c')
            ->leftJoin('c.user', 'u')
            ->addSelect('s', 'c', 'u')
            ->where('p.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getArrayResult(); // <= ici
    }

    /**
     * Paiements par sage-femme
     */
    public function findByMidwife(int $userId): array
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.subscription', 's')
            ->leftJoin('s.clinician', 'c')
            ->addSelect('s')
            ->where('c.id = :clinicianId')
            ->setParameter('clinicianId', $userId)
            ->orderBy('p.paymentDate', 'DESC')
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * Revenus par sage-femme
     */
    public function getRevenueByMidwife(): array
    {
        return $this->createQueryBuilder('p')
            ->select(
                'c.id',
                'u.firstName',
                'u.lastName',
                'u.email',
                'SUM(p.amount) as totalRevenue',
                'COUNT(p.id) as paymentCount'
            )
            ->leftJoin('p.subscription', 's')
            ->leftJoin('s.clinician', 'c')
            ->leftJoin('c.user', 'u')
            ->where('p.status = :status')
            ->setParameter('status', Payment::STATUS_SUCCEEDED)
            ->groupBy('c.id', 'u.firstName', 'u.lastName', 'u.email')
            ->orderBy('totalRevenue', 'DESC')
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * Trouve les paiements par utilisateur (pour vérification propriété)
     */
    public function findByUser(int $userId): array
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.subscription', 's')
            ->leftJoin('s.clinician', 'c')
            ->leftJoin('c.user', 'u')
            ->where('u.id = :userId')
            ->setParameter('userId', $userId)
            ->orderBy('p.paymentDate', 'DESC')
            ->getQuery()
            ->getResult();
    }


    /**
     * Vérifie si un paiement appartient à un utilisateur
     */
    public function isPaymentOwnedByUser(int $paymentId, int $userId): bool
    {
        $count = $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->leftJoin('p.subscription', 's')
            ->leftJoin('s.clinician', 'c')
            ->leftJoin('c.user', 'u')
            ->where('p.id = :paymentId')
            ->andWhere('u.id = :userId')
            ->setParameter('paymentId', $paymentId)
            ->setParameter('userId', $userId)
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }

    /**
     * Statistiques pour un clinicien spécifique
     */
    public function getClinicianPaymentStats(int $clinicianId): array
    {
        $qb = $this->createQueryBuilder('p')
            ->leftJoin('p.subscription', 's')
            ->leftJoin('s.clinician', 'c')
            ->where('c.id = :clinicianId')
            ->setParameter('clinicianId', $clinicianId);

        $stats = [
            'totalPayments' => (clone $qb)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult(),
            'succeededPayments' => (clone $qb)->select('COUNT(p.id)')->andWhere('p.status = :status')->setParameter('status', Payment::STATUS_SUCCEEDED)->getQuery()->getSingleScalarResult(),
            'totalRevenue' => (clone $qb)->select('SUM(p.amount)')->andWhere('p.status = :status')->setParameter('status', Payment::STATUS_SUCCEEDED)->getQuery()->getSingleScalarResult(),
            'averageAmount' => (clone $qb)->select('AVG(p.amount)')->andWhere('p.status = :status')->setParameter('status', Payment::STATUS_SUCCEEDED)->getQuery()->getSingleScalarResult()
        ];

        return [
            'totalPayments' => (int) ($stats['totalPayments'] ?? 0),
            'succeededPayments' => (int) ($stats['succeededPayments'] ?? 0),
            'totalRevenue' => (float) ($stats['totalRevenue'] ?? 0),
            'averageAmount' => (float) ($stats['averageAmount'] ?? 0),
            'successRate' => $stats['totalPayments'] > 0 ? ($stats['succeededPayments'] / $stats['totalPayments']) * 100 : 0
        ];
    }

    public function save(Payment $payment, bool $flush = false): void
    {
        $this->getEntityManager()->persist($payment);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Payment $payment, bool $flush = false): void
    {
        $this->getEntityManager()->remove($payment);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findBySubscription(int $subscriptionId): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.subscription = :subscriptionId')
            ->setParameter('subscriptionId', $subscriptionId)
            ->orderBy('p.paymentDate', 'DESC')
            ->getQuery()
            ->getResult();
    }


    public function findPendingPaymentBySubscription(int $subscriptionId): ?Payment
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.subscription = :subscriptionId')
            ->andWhere('p.status = :status')
            ->setParameter('subscriptionId', $subscriptionId)
            ->setParameter('status', 'pending')
            ->orderBy('p.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findByStripePaymentLinkId(string $paymentLinkId): ?Payment
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.stripePaymentLinkId = :paymentLinkId')
            ->setParameter('paymentLinkId', $paymentLinkId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findPaymentsByMidwife(int $midwifeId): array
    {
        return $this->createQueryBuilder('p')
            ->join('p.subscription', 's')
            ->join('s.clinician', 'm')
            ->andWhere('m.id = :midwifeId')
            ->setParameter('midwifeId', $midwifeId)
            ->orderBy('p.paymentDate', 'DESC')
            ->getQuery()
            ->getResult();
    }


    /**
     * Paiements en attente depuis plus de X jours
     */
    public function getPendingPaymentsOlderThan(int $days): array
    {
        $date = new \DateTime();
        $date->sub(new \DateInterval('P' . $days . 'D'));

        return $this->createQueryBuilder('p')
            ->where('p.status = :pending')
            ->andWhere('p.createdAt < :date')
            ->setParameter('pending', Payment::STATUS_PENDING)
            ->setParameter('date', $date)
            ->orderBy('p.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Revenus par sage-femme
     */
    public function getRevenueByClinicianId(int $clinicianId): array
    {
        return $this->createQueryBuilder('p')
            ->select([
                'SUM(CASE WHEN p.status = :succeeded AND p.currency = :eur THEN p.amount ELSE 0 END) as total_eur',
                'SUM(CASE WHEN p.status = :succeeded AND p.currency = :usd THEN p.amount ELSE 0 END) as total_usd',
                'COUNT(CASE WHEN p.status = :succeeded THEN 1 END) as successful_payments',
                'COUNT(p.id) as total_payments'
            ])
            ->leftJoin('p.subscription', 's')
            ->leftJoin('s.clinician', 'c')
            ->where('c.id = :clinicianId')
            ->setParameter('clinicianId', $clinicianId)
            ->setParameter('succeeded', Payment::STATUS_SUCCEEDED)
            ->setParameter('eur', Payment::CURRENCY_EUR)
            ->setParameter('usd', Payment::CURRENCY_USD)
            ->getQuery()
            ->getSingleResult();
    }

    /**
     * Top sage-femmes par revenus
     */
    public function getTopCliniciansByRevenue(int $limit = 10): array
    {
        return $this->createQueryBuilder('p')
            ->select([
                'c.id as clinician_id',
                'u.firstName',
                'u.lastName',
                'u.email',
                'SUM(CASE WHEN p.status = :succeeded THEN p.amount ELSE 0 END) as total_revenue',
                'COUNT(CASE WHEN p.status = :succeeded THEN 1 END) as successful_payments'
            ])
            ->leftJoin('p.subscription', 's')
            ->leftJoin('s.clinician', 'c')
            ->leftJoin('c.user', 'u')
            ->where('p.status = :succeeded')
            ->setParameter('succeeded', Payment::STATUS_SUCCEEDED)
            ->groupBy('c.id', 'u.firstName', 'u.lastName', 'u.email')
            ->orderBy('total_revenue', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Paiements par statut et période
     */
    public function getPaymentsByStatusAndPeriod(\DateTime $startDate, \DateTime $endDate): array
    {
        return $this->createQueryBuilder('p')
            ->select([
                'p.status',
                'COUNT(p.id) as count',
                'SUM(p.amount) as total_amount'
            ])
            ->where('p.paymentDate BETWEEN :startDate AND :endDate')
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->groupBy('p.status')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve un paiement par son Stripe Payment Intent ID
     */
    public function findByStripePaymentIntentId(string $stripePaymentIntentId): ?Payment
    {
        return $this->createQueryBuilder('p')
            ->where('p.stripePaymentIntentId = :stripePaymentIntentId')
            ->setParameter('stripePaymentIntentId', $stripePaymentIntentId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Trouve les paiements d'un abonnement
     */
    public function findBySubscriptionId(int $subscriptionId): array
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.subscription', 's')
            ->where('s.id = :subscriptionId')
            ->setParameter('subscriptionId', $subscriptionId)
            ->orderBy('p.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Paiements nécessitant une attention (échecs récents, en attente trop longtemps)
     */
    public function getPaymentsRequiringAttention(): array
    {
        $sevenDaysAgo = new \DateTime();
        $sevenDaysAgo->sub(new \DateInterval('P7D'));

        return $this->createQueryBuilder('p')
            ->where('(p.status = :failed AND p.paymentDate >= :sevenDaysAgo) OR (p.status = :pending AND p.createdAt < :sevenDaysAgo)')
            ->setParameter('failed', Payment::STATUS_FAILED)
            ->setParameter('pending', Payment::STATUS_PENDING)
            ->setParameter('sevenDaysAgo', $sevenDaysAgo)
            ->orderBy('p.paymentDate', 'DESC')
            ->getQuery()
            ->getResult();
    }

}
