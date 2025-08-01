<?php

namespace App\Repository;

use App\Entity\Appointment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Appointment>
 *
 * @method Appointment|null find($id, $lockMode = null, $lockVersion = null)
 * @method Appointment|null findOneBy(array $criteria, array $orderBy = null)
 * @method Appointment[]    findAll()
 * @method Appointment[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class AppointmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Appointment::class);
    }

    public function findAppointmentsByMidwife(int $midwifeId): array
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.midwife = :midwifeId')
            ->setParameter('midwifeId', $midwifeId)
            ->orderBy('a.appointmentDate', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findAppointmentsByPatient(int $patientId): array
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.patient = :patientId')
            ->setParameter('patientId', $patientId)
            ->orderBy('a.appointmentDate', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findConflictingAppointments(
        int $midwifeId,
        \DateTimeInterface $appointmentDate,
        int $duration
    ): array {
        $endTime = clone $appointmentDate;
        $endTime->modify('+' . $duration . ' minutes');

        return $this->createQueryBuilder('a')
            ->andWhere('a.midwife = :midwifeId')
            ->andWhere('a.status NOT IN (:excludedStatuses)')
            ->andWhere(
                '(a.appointmentDate < :endTime AND DATE_ADD(a.appointmentDate, a.duration, \'MINUTE\') > :startTime)'
            )
            ->setParameter('midwifeId', $midwifeId)
            ->setParameter('excludedStatuses', ['cancelled', 'no_show'])
            ->setParameter('startTime', $appointmentDate)
            ->setParameter('endTime', $endTime)
            ->getQuery()
            ->getResult();
    }
}