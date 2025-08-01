<?php

namespace App\Repository;

use App\Entity\LegalContent;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LegalContent>
 */
class LegalContentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LegalContent::class);
    }

    /**
     * Trouve le contenu actif par type
     */
    public function findActiveByType(string $contentType): ?LegalContent
    {
        return $this->createQueryBuilder('lc')
            ->andWhere('lc.contentType = :type')
            ->andWhere('lc.isActive = :active')
            ->setParameter('type', $contentType)
            ->setParameter('active', true)
            ->orderBy('lc.version', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Trouve toutes les versions d'un type de contenu
     */
    public function findAllVersionsByType(string $contentType): array
    {
        return $this->createQueryBuilder('lc')
            ->andWhere('lc.contentType = :type')
            ->setParameter('type', $contentType)
            ->orderBy('lc.version', 'DESC')
            ->addOrderBy('lc.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve le contenu le plus récent par type (actif ou non)
     */
    public function findLatestByType(string $contentType): ?LegalContent
    {
        return $this->createQueryBuilder('lc')
            ->andWhere('lc.contentType = :type')
            ->setParameter('type', $contentType)
            ->orderBy('lc.version', 'DESC')
            ->addOrderBy('lc.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Désactive tous les contenus d'un type donné
     */
    public function deactivateAllByType(string $contentType): int
    {
        return $this->createQueryBuilder('lc')
            ->update()
            ->set('lc.isActive', ':inactive')
            ->set('lc.updatedAt', ':now')
            ->andWhere('lc.contentType = :type')
            ->setParameter('inactive', false)
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('type', $contentType)
            ->getQuery()
            ->execute();
    }

    /**
     * Trouve tous les contenus actifs
     */
    public function findAllActive(): array
    {
        return $this->createQueryBuilder('lc')
            ->andWhere('lc.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('lc.contentType', 'ASC')
            ->addOrderBy('lc.version', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve tous les contenus groupés par type
     */
    public function findAllGroupedByType(): array
    {
        $contents = $this->createQueryBuilder('lc')
            ->orderBy('lc.contentType', 'ASC')
            ->addOrderBy('lc.version', 'DESC')
            ->addOrderBy('lc.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        $grouped = [];
        foreach ($contents as $content) {
            $grouped[$content->getContentType()][] = $content;
        }

        return $grouped;
    }

    /**
     * Vérifie si une version existe déjà pour un type donné
     */
    public function versionExists(string $contentType, string $version, ?int $excludeId = null): bool
    {
        $qb = $this->createQueryBuilder('lc')
            ->select('COUNT(lc.id)')
            ->andWhere('lc.contentType = :type')
            ->andWhere('lc.version = :version')
            ->setParameter('type', $contentType)
            ->setParameter('version', $version);

        if ($excludeId !== null) {
            $qb->andWhere('lc.id != :excludeId')
                ->setParameter('excludeId', $excludeId);
        }

        return $qb->getQuery()->getSingleScalarResult() > 0;
    }

    /**
     * Trouve les statistiques des contenus légaux
     */
    public function getStatistics(): array
    {
        $total = $this->createQueryBuilder('lc')
            ->select('COUNT(lc.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $active = $this->createQueryBuilder('lc')
            ->select('COUNT(lc.id)')
            ->andWhere('lc.isActive = :active')
            ->setParameter('active', true)
            ->getQuery()
            ->getSingleScalarResult();

        $byType = $this->createQueryBuilder('lc')
            ->select('lc.contentType, COUNT(lc.id) as count')
            ->groupBy('lc.contentType')
            ->getQuery()
            ->getResult();

        return [
            'total' => $total,
            'active' => $active,
            'inactive' => $total - $active,
            'by_type' => $byType
        ];
    }
}
