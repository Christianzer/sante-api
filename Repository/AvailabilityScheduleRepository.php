<?php

namespace App\Repository;

use App\Entity\AvailabilitySchedule;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AvailabilitySchedule>
 */
class AvailabilityScheduleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AvailabilitySchedule::class);
    }

    /**
     * Récupère les plannings actifs pour une sage-femme
     */
    public function findActiveSchedules(User $midwife): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.midwife = :midwife')
            ->andWhere('s.isActive = :active')
            ->setParameter('midwife', $midwife)
            ->setParameter('active', true)
            ->orderBy('s.priority', 'DESC')
            ->addOrderBy('s.dayOfWeek', 'ASC')
            ->addOrderBy('s.startTime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Récupère les plannings pour un jour spécifique
     */
    public function findSchedulesForDay(User $midwife, int $dayOfWeek, \DateTime $date): array
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('s.midwife = :midwife')
            ->andWhere('s.dayOfWeek = :dayOfWeek')
            ->andWhere('s.isActive = :active')
            ->setParameter('midwife', $midwife)
            ->setParameter('dayOfWeek', $dayOfWeek)
            ->setParameter('active', true);

        // Filtrer par dates de validité
        $qb->andWhere('(s.validFrom IS NULL OR s.validFrom <= :date)')
           ->andWhere('(s.validUntil IS NULL OR s.validUntil >= :date)')
           ->setParameter('date', $date);

        return $qb->orderBy('s.priority', 'DESC')
                  ->addOrderBy('s.startTime', 'ASC')
                  ->getQuery()
                  ->getResult();
    }

    /**
     * Récupère les plannings avec génération automatique activée
     */
    public function findAutoGeneratingSchedules(): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.autoGenerateSlots = :auto')
            ->andWhere('s.isActive = :active')
            ->setParameter('auto', true)
            ->setParameter('active', true)
            ->getQuery()
            ->getResult();
    }

    /**
     * Vérifie s'il y a des conflits d'horaires entre plannings
     */
    public function hasScheduleConflict(User $midwife, int $dayOfWeek, \DateTime $startTime, \DateTime $endTime, ?int $excludeId = null): bool
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('s.midwife = :midwife')
            ->andWhere('s.dayOfWeek = :dayOfWeek')
            ->andWhere('s.isActive = :active')
            ->andWhere('(
                (s.startTime < :endTime AND s.endTime > :startTime)
            )')
            ->setParameter('midwife', $midwife)
            ->setParameter('dayOfWeek', $dayOfWeek)
            ->setParameter('startTime', $startTime)
            ->setParameter('endTime', $endTime)
            ->setParameter('active', true);

        if ($excludeId) {
            $qb->andWhere('s.id != :excludeId')
               ->setParameter('excludeId', $excludeId);
        }

        return count($qb->getQuery()->getResult()) > 0;
    }

    /**
     * Récupère les statistiques des plannings pour une sage-femme
     */
    public function getStatsForMidwife(User $midwife): array
    {
        $result = $this->createQueryBuilder('s')
            ->select('
                COUNT(s.id) as total,
                SUM(CASE WHEN s.isActive = true THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN s.autoGenerateSlots = true THEN 1 ELSE 0 END) as auto_generating,
                AVG(s.slotDuration) as avg_slot_duration
            ')
            ->andWhere('s.midwife = :midwife')
            ->setParameter('midwife', $midwife)
            ->getQuery()
            ->getSingleResult();

        return [
            'total' => (int) $result['total'],
            'active' => (int) $result['active'],
            'auto_generating' => (int) $result['auto_generating'],
            'average_slot_duration' => round((float) $result['avg_slot_duration'], 2)
        ];
    }

    /**
     * Trouve le planning le plus approprié pour une date/heure donnée
     */
    public function findBestScheduleForDateTime(User $midwife, \DateTime $dateTime): ?AvailabilitySchedule
    {
        $dayOfWeek = (int) $dateTime->format('N'); // 1 = lundi, 7 = dimanche
        $date = new \DateTime($dateTime->format('Y-m-d'));
        $time = new \DateTime($dateTime->format('H:i'));

        $schedules = $this->findSchedulesForDay($midwife, $dayOfWeek, $date);

        foreach ($schedules as $schedule) {
            if ($time >= $schedule->getStartTime() && $time <= $schedule->getEndTime()) {
                // Vérifier si c'est dans la pause
                if ($schedule->getBreakStartTime() && $schedule->getBreakEndTime()) {
                    if ($time >= $schedule->getBreakStartTime() && $time <= $schedule->getBreakEndTime()) {
                        continue; // Dans la pause, chercher le suivant
                    }
                }
                return $schedule;
            }
        }

        return null;
    }

    /**
     * Récupère les plannings qui doivent générer des créneaux pour les prochains jours
     */
    public function findSchedulesNeedingSlotGeneration(): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.autoGenerateSlots = :auto')
            ->andWhere('s.isActive = :active')
            ->andWhere('s.advanceBookingDays > 0')
            ->setParameter('auto', true)
            ->setParameter('active', true)
            ->getQuery()
            ->getResult();
    }
}