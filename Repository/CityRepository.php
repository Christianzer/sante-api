<?php

namespace App\Repository;

use App\Entity\City;
use App\Entity\Country;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<City>
 *
 * @method City|null find($id, $lockMode = null, $lockVersion = null)
 * @method City|null findOneBy(array $criteria, array $orderBy = null)
 * @method City[]    findAll()
 * @method City[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, City::class);
    }

    public function findActiveCities(): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.isActive = :active')
            ->setParameter('active', true)
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByCountry(Country $country): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.country = :country')
            ->andWhere('c.isActive = :active')
            ->setParameter('country', $country)
            ->setParameter('active', true)
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByCountryId(int $countryId): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.country = :countryId')
            ->andWhere('c.isActive = :active')
            ->setParameter('countryId', $countryId)
            ->setParameter('active', true)
            ->orderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByPostalCode(string $postalCode, ?Country $country = null): array
    {
        $qb = $this->createQueryBuilder('c')
            ->andWhere('c.postalCode LIKE :postalCode')
            ->andWhere('c.isActive = :active')
            ->setParameter('postalCode', $postalCode . '%')
            ->setParameter('active', true);

        if ($country) {
            $qb->andWhere('c.country = :country')
               ->setParameter('country', $country);
        }

        return $qb->orderBy('c.name', 'ASC')
                  ->getQuery()
                  ->getResult();
    }

    public function searchByName(string $name, ?Country $country = null): array
    {
        $qb = $this->createQueryBuilder('c')
            ->andWhere('c.name LIKE :name')
            ->andWhere('c.isActive = :active')
            ->setParameter('name', '%' . $name . '%')
            ->setParameter('active', true);

        if ($country) {
            $qb->andWhere('c.country = :country')
               ->setParameter('country', $country);
        }

        return $qb->orderBy('c.name', 'ASC')
                  ->getQuery()
                  ->getResult();
    }
}