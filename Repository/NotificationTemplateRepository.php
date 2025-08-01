<?php

namespace App\Repository;

use App\Entity\NotificationTemplate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<NotificationTemplate>
 *
 * @method NotificationTemplate|null find($id, $lockMode = null, $lockVersion = null)
 * @method NotificationTemplate|null findOneBy(array $criteria, array $orderBy = null)
 * @method NotificationTemplate[]    findAll()
 * @method NotificationTemplate[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class NotificationTemplateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NotificationTemplate::class);
    }

    public function findByTypeAndLocale(string $type, string $locale): ?NotificationTemplate
    {
        return $this->createQueryBuilder('nt')
            ->andWhere('nt.type = :type')
            ->andWhere('nt.locale = :locale')
            ->andWhere('nt.isActive = :active')
            ->setParameter('type', $type)
            ->setParameter('locale', $locale)
            ->setParameter('active', true)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findActiveTemplates(): array
    {
        return $this->createQueryBuilder('nt')
            ->andWhere('nt.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('nt.type', 'ASC')
            ->addOrderBy('nt.locale', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByType(string $type): array
    {
        return $this->createQueryBuilder('nt')
            ->andWhere('nt.type = :type')
            ->andWhere('nt.isActive = :active')
            ->setParameter('type', $type)
            ->setParameter('active', true)
            ->orderBy('nt.locale', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByLocale(string $locale): array
    {
        return $this->createQueryBuilder('nt')
            ->andWhere('nt.locale = :locale')
            ->andWhere('nt.isActive = :active')
            ->setParameter('locale', $locale)
            ->setParameter('active', true)
            ->orderBy('nt.type', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findAvailableTypes(): array
    {
        return $this->createQueryBuilder('nt')
            ->select('DISTINCT nt.type')
            ->andWhere('nt.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('nt.type', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();
    }

    public function findAvailableLocales(): array
    {
        return $this->createQueryBuilder('nt')
            ->select('DISTINCT nt.locale')
            ->andWhere('nt.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('nt.locale', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();
    }
}