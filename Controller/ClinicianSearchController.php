<?php

namespace App\Controller;

use App\Entity\Clinician;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class ClinicianSearchController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {}

    #[Route('/api/clinicians/search', name: 'clinicians_search', methods: ['GET'])]
    #[IsGranted('PUBLIC_ACCESS')]
    public function search(Request $request): JsonResponse
    {
        // Récupérer les paramètres de recherche
        $cityId = $request->query->get('city_id');
        $latitude = $request->query->get('latitude');
        $longitude = $request->query->get('longitude');
        $distance = $request->query->get('distance', 50); // Distance par défaut: 50km
        $language = $request->query->get('language');
        $specialty = $request->query->get('specialty');
        $limit = min((int)$request->query->get('limit', 20), 100); // Maximum 100 résultats
        $offset = (int)$request->query->get('offset', 0);

        // Construire la requête de base
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('c', 'u', 'city', 'country')
           ->from(Clinician::class, 'c')
           ->innerJoin('c.user', 'u')
           ->leftJoin('u.city', 'city')
           ->leftJoin('u.country', 'country')
           ->where('u.isActive = :isActive')
           ->andWhere('c.acceptingNewPatients = :acceptingPatients')
           ->setParameter('isActive', true)
           ->setParameter('acceptingPatients', true);

        // Filtrer par ville si spécifiée
        if ($cityId) {
            $qb->andWhere('u.city = :cityId')
               ->setParameter('cityId', $cityId);
        }

        // Filtrer par coordonnées si fournies (filtre de base avant calcul de distance)
        if ($latitude && $longitude && !$cityId) {
            $qb->andWhere('c.latitude IS NOT NULL AND c.longitude IS NOT NULL');
        }

        // Filtrer par langue si spécifiée
        if ($language) {
            $qb->andWhere('c.languages LIKE :language')
               ->setParameter('language', '%"' . $language . '"%');
        }

        // Filtrer par spécialité si spécifiée
        if ($specialty) {
            $qb->andWhere('c.specialties LIKE :specialty')
               ->setParameter('specialty', '%"' . $specialty . '"%');
        }

        // Ordre par défaut: vérifiés en premier, puis par expérience
        $qb->orderBy('c.isVerified', 'DESC')
           ->addOrderBy('c.experienceYears', 'DESC')
           ->addOrderBy('u.firstName', 'ASC');

        // Pour les recherches géographiques, on récupère plus de résultats pour filtrer ensuite
        if ($latitude && $longitude && !$cityId) {
            $qb->setMaxResults($limit * 3); // Récupère 3x plus pour filtrer par distance ensuite
        } else {
            $qb->setFirstResult($offset)
               ->setMaxResults($limit);
        }

        $results = $qb->getQuery()->getResult();

        // Formater les résultats et calculer les distances si nécessaire
        $clinicians = [];
        $cliniciansWithDistances = [];
        
        foreach ($results as $clinician) {
            $user = $clinician->getUser();
            $calculatedDistance = null;
            
            // Calculer la distance si coordonnées fournies
            if ($latitude && $longitude && !$cityId && $clinician->getLatitude() && $clinician->getLongitude()) {
                $calculatedDistance = $this->calculateDistance(
                    (float)$latitude,
                    (float)$longitude,
                    (float)$clinician->getLatitude(),
                    (float)$clinician->getLongitude()
                );
                
                // Ignorer si hors de la distance demandée
                if ($calculatedDistance > (float)$distance) {
                    continue;
                }
            }
            
            $clinicianData = [
                'id' => $clinician->getId(),
                'user' => [
                    'id' => $user->getId(),
                    'firstName' => $user->getFirstName(),
                    'lastName' => $user->getLastName(),
                    'profilePhoto' => $user->getProfilePhoto(),
                    'city' => $user->getCity() ? [
                        'id' => $user->getCity()->getId(),
                        'name' => $user->getCity()->getName()
                    ] : null,
                    'country' => $user->getCountry() ? [
                        'id' => $user->getCountry()->getId(),
                        'name' => $user->getCountry()->getName(),
                        'code' => $user->getCountry()->getCode()
                    ] : null
                ],
                'bio' => $clinician->getBio(),
                'languages' => $clinician->getLanguages(),
                'specialties' => $clinician->getSpecialties(),
                'experienceYears' => $clinician->getExperienceYears(),
                'conventionalRates' => $clinician->getConventionalRates(),
                'isVerified' => $clinician->isVerified(),
                'acceptingNewPatients' => $clinician->isAcceptingNewPatients(),
                'distance' => $calculatedDistance ? round($calculatedDistance, 1) : null,
                'coordinates' => [
                    'latitude' => $clinician->getLatitude(),
                    'longitude' => $clinician->getLongitude()
                ]
            ];
            
            if ($calculatedDistance !== null) {
                $cliniciansWithDistances[] = ['data' => $clinicianData, 'distance' => $calculatedDistance];
            } else {
                $clinicians[] = $clinicianData;
            }
        }
        
        // Trier par distance si applicable et appliquer la pagination
        if (!empty($cliniciansWithDistances)) {
            usort($cliniciansWithDistances, fn($a, $b) => $a['distance'] <=> $b['distance']);
            $cliniciansWithDistances = array_slice($cliniciansWithDistances, $offset, $limit);
            $clinicians = array_map(fn($item) => $item['data'], $cliniciansWithDistances);
        }

        // Compter le total pour la pagination
        $countQb = $this->entityManager->createQueryBuilder();
        $countQb->select('COUNT(c.id)')
                ->from(Clinician::class, 'c')
                ->innerJoin('c.user', 'u')
                ->where('u.isActive = :isActive')
                ->andWhere('c.acceptingNewPatients = :acceptingPatients')
                ->setParameter('isActive', true)
                ->setParameter('acceptingPatients', true);

        // Appliquer les mêmes filtres pour le count
        if ($cityId) {
            $countQb->andWhere('u.city = :cityId')
                    ->setParameter('cityId', $cityId);
        }

        if ($latitude && $longitude && !$cityId) {
            $countQb->andWhere('c.latitude IS NOT NULL AND c.longitude IS NOT NULL');
        }

        if ($language) {
            $countQb->andWhere('c.languages LIKE :language')
                    ->setParameter('language', '%"' . $language . '"%');
        }

        if ($specialty) {
            $countQb->andWhere('c.specialties LIKE :specialty')
                    ->setParameter('specialty', '%"' . $specialty . '"%');
        }

        $total = $countQb->getQuery()->getSingleScalarResult();

        return $this->json([
            'status' => 200,
            'message' => 'Recherche de cliniciens effectuée avec succès',
            'timestamp' => (new \DateTime())->format('c'),
            'data' => [
                'clinicians' => $clinicians,
                'pagination' => [
                    'total' => (int)$total,
                    'limit' => $limit,
                    'offset' => $offset,
                    'count' => count($clinicians)
                ],
                'filters' => [
                    'city_id' => $cityId,
                    'coordinates' => $latitude && $longitude ? [
                        'latitude' => (float)$latitude,
                        'longitude' => (float)$longitude,
                        'distance' => (float)$distance
                    ] : null,
                    'language' => $language,
                    'specialty' => $specialty
                ]
            ]
        ]);
    }

    private function calculateDistance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371; // Rayon de la Terre en kilomètres

        $deltaLat = deg2rad($lat2 - $lat1);
        $deltaLng = deg2rad($lng2 - $lng1);

        $a = sin($deltaLat / 2) * sin($deltaLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($deltaLng / 2) * sin($deltaLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}