<?php

namespace App\Repository;

use App\Entity\NotificationToken;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<NotificationToken>
 *
 * @method NotificationToken|null find($id, $lockMode = null, $lockVersion = null)
 * @method NotificationToken|null findOneBy(array $criteria, array $orderBy = null)
 * @method NotificationToken[]    findAll()
 * @method NotificationToken[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class NotificationTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NotificationToken::class);
    }

    public function findActiveTokensByUser(User $user): array
    {
        return $this->createQueryBuilder('nt')
            ->andWhere('nt.user = :user')
            ->andWhere('nt.isActive = :active')
            ->setParameter('user', $user)
            ->setParameter('active', true)
            ->orderBy('nt.lastUsedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findByTokenAndUser(string $token, User $user): ?NotificationToken
    {
        return $this->createQueryBuilder('nt')
            ->andWhere('nt.token = :token')
            ->andWhere('nt.user = :user')
            ->setParameter('token', $token)
            ->setParameter('user', $user)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function deactivateOldTokens(\DateTime $olderThan): int
    {
        return $this->createQueryBuilder('nt')
            ->update()
            ->set('nt.isActive', ':inactive')
            ->where('nt.lastUsedAt < :olderThan')
            ->setParameter('inactive', false)
            ->setParameter('olderThan', $olderThan)
            ->getQuery()
            ->execute();
    }

    public function deleteInactiveTokens(): int
    {
        return $this->createQueryBuilder('nt')
            ->delete()
            ->where('nt.isActive = :inactive')
            ->setParameter('inactive', false)
            ->getQuery()
            ->execute();
    }

    public function findActiveTokensForUsers(array $userIds): array
    {
        return $this->createQueryBuilder('nt')
            ->andWhere('nt.user IN (:userIds)')
            ->andWhere('nt.isActive = :active')
            ->setParameter('userIds', $userIds)
            ->setParameter('active', true)
            ->getQuery()
            ->getResult();
    }
}