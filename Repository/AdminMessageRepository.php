<?php

namespace App\Repository;

use App\Entity\AdminMessage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AdminMessage>
 */
class AdminMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AdminMessage::class);
    }

    /**
     * Trouve les messages en brouillon
     */
    public function findDrafts(): array
    {
        return $this->createQueryBuilder('am')
            ->leftJoin('am.createdBy', 'cb')
            ->addSelect('cb')
            ->where('am.isSent = false')
            ->orderBy('am.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les messages envoyés
     */
    public function findSent(): array
    {
        return $this->createQueryBuilder('am')
            ->leftJoin('am.createdBy', 'cb')
            ->addSelect('cb')
            ->where('am.isSent = true')
            ->orderBy('am.sentAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les messages programmés
     */
    public function findScheduled(): array
    {
        return $this->createQueryBuilder('am')
            ->leftJoin('am.createdBy', 'cb')
            ->addSelect('cb')
            ->where('am.isSent = false')
            ->andWhere('am.scheduledAt IS NOT NULL')
            ->andWhere('am.scheduledAt > :now')
            ->setParameter('now', new \DateTime())
            ->orderBy('am.scheduledAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve les messages prêts à être envoyés
     */
    public function findReadyToSend(): array
    {
        return $this->createQueryBuilder('am')
            ->where('am.isSent = false')
            ->andWhere('am.isActive = true')
            ->andWhere('am.scheduledAt IS NULL OR am.scheduledAt <= :now')
            ->setParameter('now', new \DateTime())
            ->getQuery()
            ->getResult();
    }

    /**
     * Statistiques des messages
     */
    public function getStatistics(): array
    {
        $qb = $this->createQueryBuilder('am');

        // Total des messages
        $total = $qb->select('COUNT(am.id)')
            ->getQuery()
            ->getSingleScalarResult();

        // Messages envoyés
        $sent = $qb->select('COUNT(am.id)')
            ->where('am.isSent = true')
            ->getQuery()
            ->getSingleScalarResult();

        // Messages en brouillon
        $drafts = $qb->select('COUNT(am.id)')
            ->where('am.isSent = false')
            ->getQuery()
            ->getSingleScalarResult();

        // Messages programmés
        $scheduled = $qb->select('COUNT(am.id)')
            ->where('am.isSent = false')
            ->andWhere('am.scheduledAt IS NOT NULL')
            ->andWhere('am.scheduledAt > :now')
            ->setParameter('now', new \DateTime())
            ->getQuery()
            ->getSingleScalarResult();

        // Répartition par type de cible
        $targetTypes = $this->createQueryBuilder('am')
            ->select('am.targetType, COUNT(am.id) as count')
            ->where('am.isSent = true')
            ->groupBy('am.targetType')
            ->getQuery()
            ->getResult();

        return [
            'total' => $total,
            'sent' => $sent,
            'drafts' => $drafts,
            'scheduled' => $scheduled,
            'targetTypes' => $targetTypes
        ];
    }

    public function save(AdminMessage $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(AdminMessage $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
