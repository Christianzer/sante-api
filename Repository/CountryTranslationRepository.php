<?php

namespace App\Repository;

use App\Entity\Country;
use App\Entity\CountryTranslation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CountryTranslation>
 *
 * @method CountryTranslation|null find($id, $lockMode = null, $lockVersion = null)
 * @method CountryTranslation|null findOneBy(array $criteria, array $orderBy = null)
 * @method CountryTranslation[]    findAll()
 * @method CountryTranslation[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CountryTranslationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CountryTranslation::class);
    }

    public function findByCountryAndLocale(Country $country, string $locale): ?CountryTranslation
    {
        return $this->createQueryBuilder('ct')
            ->andWhere('ct.country = :country')
            ->andWhere('ct.locale = :locale')
            ->setParameter('country', $country)
            ->setParameter('locale', $locale)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findByLocale(string $locale): array
    {
        return $this->createQueryBuilder('ct')
            ->andWhere('ct.locale = :locale')
            ->setParameter('locale', $locale)
            ->orderBy('ct.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findTranslatedCountries(string $locale): array
    {
        return $this->createQueryBuilder('ct')
            ->select('c.id', 'c.code', 'c.iso3', 'c.phoneCode', 'ct.name as translatedName')
            ->join('ct.country', 'c')
            ->andWhere('ct.locale = :locale')
            ->andWhere('c.isActive = :active')
            ->setParameter('locale', $locale)
            ->setParameter('active', true)
            ->orderBy('ct.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}