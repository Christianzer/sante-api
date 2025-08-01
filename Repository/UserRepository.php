<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 *
 * @implements PasswordUpgraderInterface<User>
 *
 * @method User|null find($id, $lockMode = null, $lockVersion = null)
 * @method User|null findOneBy(array $criteria, array $orderBy = null)
 * @method User[]    findAll()
 * @method User[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * Find healthcare providers by location
     */
    public function findHealthcareProvidersByLocation(
        float $latitude,
        float $longitude,
        float $radius,
        array $specialties = [],
        array $languages = []
    ): array {
        $qb = $this->createQueryBuilder('u')
            ->leftJoin('u.role', 'r')
            ->where('r.name = :role')
            ->andWhere('u.isVerified = :verified')
            ->andWhere('u.isActive = :active')
            ->andWhere('u.latitude IS NOT NULL')
            ->andWhere('u.longitude IS NOT NULL')
            ->setParameter('role', 'ROLE_PROVIDER')
            ->setParameter('verified', true)
            ->setParameter('active', true);

        // Calculate distance using Haversine formula
        $qb->addSelect('(6371 * acos(cos(radians(:lat)) * cos(radians(u.latitude)) * cos(radians(u.longitude) - radians(:lng)) + sin(radians(:lat)) * sin(radians(u.latitude)))) AS HIDDEN distance')
           ->having('distance <= :radius')
           ->setParameter('lat', $latitude)
           ->setParameter('lng', $longitude)
           ->setParameter('radius', $radius)
           ->orderBy('distance', 'ASC');

        // Filter by specialties
        if (!empty($specialties)) {
            $specialtyConditions = [];
            foreach ($specialties as $index => $specialty) {
                $specialtyConditions[] = "JSON_CONTAINS(u.specialties, :specialty{$index}) = 1";
                $qb->setParameter("specialty{$index}", json_encode($specialty));
            }
            $qb->andWhere('(' . implode(' OR ', $specialtyConditions) . ')');
        }

        // Filter by languages
        if (!empty($languages)) {
            $languageConditions = [];
            foreach ($languages as $index => $language) {
                $languageConditions[] = "JSON_CONTAINS(u.languages, :language{$index}) = 1";
                $qb->setParameter("language{$index}", json_encode($language));
            }
            $qb->andWhere('(' . implode(' OR ', $languageConditions) . ')');
        }

        return $qb->getQuery()->getResult();
    }

    public function findAllClinicians(): array
    {
        return $this->createQueryBuilder('u')
            ->innerJoin('u.clinician', 'c')
            ->where('u.isActive = true')// jointure obligatoire
            ->addSelect('c')                // pour aussi récupérer les infos du Clinician
            ->getQuery()
            ->getResult();
    }


    public function findAllPatients(): array
    {
        return $this->createQueryBuilder('u')
            ->innerJoin('u.patient', 'p')
            ->where('u.isActive = true')
            // récupère seulement les users ayant un patient
            ->addSelect('p')              // permet de charger aussi les données du patient
            ->getQuery()
            ->getResult();
    }

    /**
     * Trouve tous les utilisateurs actifs
     */
    public function findActiveUsers(): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.isActive = true')
            ->getQuery()
            ->getResult();
    }
}
