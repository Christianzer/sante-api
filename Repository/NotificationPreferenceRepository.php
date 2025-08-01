<?php

namespace App\Repository;

use App\Entity\NotificationPreference;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<NotificationPreference>
 *
 * @method NotificationPreference|null find($id, $lockMode = null, $lockVersion = null)
 * @method NotificationPreference|null findOneBy(array $criteria, array $orderBy = null)
 * @method NotificationPreference[]    findAll()
 * @method NotificationPreference[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class NotificationPreferenceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, NotificationPreference::class);
    }

    public function findOrCreateForUser(User $user): NotificationPreference
    {
        $preference = $this->findOneBy(['user' => $user]);
        
        if (!$preference) {
            $preference = new NotificationPreference();
            $preference->setUser($user);
            $this->getEntityManager()->persist($preference);
            $this->getEntityManager()->flush();
        }
        
        return $preference;
    }

    public function findUsersWithPushNotificationsEnabled(): array
    {
        return $this->createQueryBuilder('np')
            ->select('IDENTITY(np.user)')
            ->andWhere('np.pushNotifications = :enabled')
            ->setParameter('enabled', true)
            ->getQuery()
            ->getSingleColumnResult();
    }

    public function findUsersWithEmailNotificationsEnabled(): array
    {
        return $this->createQueryBuilder('np')
            ->select('IDENTITY(np.user)')
            ->andWhere('np.emailNotifications = :enabled')
            ->setParameter('enabled', true)
            ->getQuery()
            ->getSingleColumnResult();
    }
}