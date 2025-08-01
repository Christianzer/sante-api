<?php

namespace App\Repository;

use App\Entity\TimeSlot;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TimeSlot>
 */
class TimeSlotRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TimeSlot::class);
    }

    /**
     * Récupère les créneaux disponibles pour une sage-femme sur une période donnée
     */
    public function findAvailableSlots(User $midwife, \DateTime $startDate, \DateTime $endDate): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.midwife = :midwife')
            ->andWhere('t.date BETWEEN :start AND :end')
            ->andWhere('t.status = :status')
            ->setParameter('midwife', $midwife)
            ->setParameter('start', $startDate)
            ->setParameter('end', $endDate)
            ->setParameter('status', 'available')
            ->orderBy('t.date', 'ASC')
            ->addOrderBy('t.startTime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Récupère les créneaux pour une date spécifique
     */
    public function findByDate(User $midwife, \DateTime $date): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.midwife = :midwife')
            ->andWhere('t.date = :date')
            ->setParameter('midwife', $midwife)
            ->setParameter('date', $date)
            ->orderBy('t.startTime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Vérifie s'il y a un conflit d'horaire
     */
    public function hasTimeConflict(User $midwife, \DateTime $date, \DateTime $startTime, \DateTime $endTime, ?int $excludeId = null): bool
    {
        $qb = $this->createQueryBuilder('t')
            ->andWhere('t.midwife = :midwife')
            ->andWhere('t.date = :date')
            ->andWhere('t.status != :unavailable')
            ->andWhere('(
                (t.startTime < :endTime AND t.endTime > :startTime)
            )')
            ->setParameter('midwife', $midwife)
            ->setParameter('date', $date)
            ->setParameter('startTime', $startTime)
            ->setParameter('endTime', $endTime)
            ->setParameter('unavailable', 'unavailable');

        if ($excludeId) {
            $qb->andWhere('t.id != :excludeId')
               ->setParameter('excludeId', $excludeId);
        }

        return count($qb->getQuery()->getResult()) > 0;
    }

    /**
     * Récupère les créneaux récurrents à dupliquer
     */
    public function findRecurringSlots(): array
    {
        $today = new \DateTime('today');
        
        return $this->createQueryBuilder('t')
            ->andWhere('t.isRecurring = :recurring')
            ->andWhere('t.recurringUntil >= :today')
            ->setParameter('recurring', true)
            ->setParameter('today', $today)
            ->getQuery()
            ->getResult();
    }

    /**
     * Récupère les statistiques des créneaux pour une sage-femme
     */
    public function getStatsForMidwife(User $midwife, \DateTime $startDate, \DateTime $endDate): array
    {
        $result = $this->createQueryBuilder('t')
            ->select('
                COUNT(t.id) as total,
                SUM(CASE WHEN t.status = \'available\' THEN 1 ELSE 0 END) as available,
                SUM(CASE WHEN t.status = \'booked\' THEN 1 ELSE 0 END) as booked,
                SUM(CASE WHEN t.status = \'unavailable\' THEN 1 ELSE 0 END) as unavailable,
                SUM(CASE WHEN t.status = \'blocked\' THEN 1 ELSE 0 END) as blocked
            ')
            ->andWhere('t.midwife = :midwife')
            ->andWhere('t.date BETWEEN :start AND :end')
            ->setParameter('midwife', $midwife)
            ->setParameter('start', $startDate)
            ->setParameter('end', $endDate)
            ->getQuery()
            ->getSingleResult();

        return [
            'total' => (int) $result['total'],
            'available' => (int) $result['available'],
            'booked' => (int) $result['booked'],
            'unavailable' => (int) $result['unavailable'],
            'blocked' => (int) $result['blocked'],
            'utilization_rate' => $result['total'] > 0 ? round(($result['booked'] / $result['total']) * 100, 2) : 0
        ];
    }

    /**
     * Récupère les créneaux proches de l'expiration (pour les notifications)
     */
    public function findUpcomingSlots(User $midwife, int $hoursBeforeStart = 24): array
    {
        $now = new \DateTime();
        $targetTime = new \DateTime('+' . $hoursBeforeStart . ' hours');
        
        return $this->createQueryBuilder('t')
            ->andWhere('t.midwife = :midwife')
            ->andWhere('t.status = :booked')
            ->andWhere('CONCAT(t.date, \' \', t.startTime) BETWEEN :now AND :target')
            ->setParameter('midwife', $midwife)
            ->setParameter('booked', 'booked')
            ->setParameter('now', $now->format('Y-m-d H:i:s'))
            ->setParameter('target', $targetTime->format('Y-m-d H:i:s'))
            ->orderBy('t.date', 'ASC')
            ->addOrderBy('t.startTime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Marque les créneaux passés comme expirés
     */
    public function markExpiredSlots(): int
    {
        $now = new \DateTime();
        
        return $this->createQueryBuilder('t')
            ->update()
            ->set('t.status', ':unavailable')
            ->andWhere('t.status = :available')
            ->andWhere('CONCAT(t.date, \' \', t.endTime) < :now')
            ->setParameter('available', 'available')
            ->setParameter('unavailable', 'unavailable')
            ->setParameter('now', $now->format('Y-m-d H:i:s'))
            ->getQuery()
            ->execute();
    }

    /**
     * Trouve les créneaux en conflit avec une période donnée
     */
    public function findConflictingSlots(User $midwife, \DateTime $startDateTime, \DateTime $endDateTime, ?int $excludeId = null): array
    {
        $qb = $this->createQueryBuilder('t')
            ->andWhere('t.midwife = :midwife')
            ->andWhere('t.date = :date')
            ->andWhere('t.status != :unavailable')
            ->andWhere('(
                (t.startTime < :endTime AND t.endTime > :startTime)
            )')
            ->setParameter('midwife', $midwife)
            ->setParameter('date', $startDateTime->format('Y-m-d'))
            ->setParameter('startTime', $startDateTime)
            ->setParameter('endTime', $endDateTime)
            ->setParameter('unavailable', 'unavailable');

        if ($excludeId) {
            $qb->andWhere('t.id != :excludeId')
               ->setParameter('excludeId', $excludeId);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Trouve les créneaux libres entre deux horaires
     */
    public function findFreeSlotsBetween(User $midwife, \DateTime $date, \DateTime $startTime, \DateTime $endTime, int $slotDuration = 30): array
    {
        $bookedSlots = $this->createQueryBuilder('t')
            ->andWhere('t.midwife = :midwife')
            ->andWhere('t.date = :date')
            ->andWhere('t.status IN (:statuses)')
            ->andWhere('t.startTime < :endTime AND t.endTime > :startTime')
            ->setParameter('midwife', $midwife)
            ->setParameter('date', $date)
            ->setParameter('startTime', $startTime)
            ->setParameter('endTime', $endTime)
            ->setParameter('statuses', ['booked', 'blocked', 'unavailable'])
            ->orderBy('t.startTime', 'ASC')
            ->getQuery()
            ->getResult();

        // Logique pour calculer les créneaux libres
        $freeSlots = [];
        $currentTime = clone $startTime;
        
        foreach ($bookedSlots as $slot) {
            if ($slot->getStartTime() > $currentTime) {
                $freeSlots[] = [
                    'start' => clone $currentTime,
                    'end' => clone $slot->getStartTime()
                ];
            }
            $currentTime = max($currentTime, $slot->getEndTime());
        }
        
        if ($currentTime < $endTime) {
            $freeSlots[] = [
                'start' => clone $currentTime,
                'end' => clone $endTime
            ];
        }
        
        return $freeSlots;
    }
}