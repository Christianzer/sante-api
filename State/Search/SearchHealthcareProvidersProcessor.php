<?php

namespace App\State\Search;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\DTO\Search\SearchHealthcareProvidersDTO;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Repository\TimeSlotRepository;
// use App\Service\GeocodingService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class SearchHealthcareProvidersProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $userRepository,
        private TimeSlotRepository $timeSlotRepository
        // private GeocodingService $geocodingService
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): array
    {
        if (!$data instanceof SearchHealthcareProvidersDTO) {
            throw new BadRequestHttpException('Données de recherche invalides');
        }

        $qb = $this->userRepository->createQueryBuilder('u')
            ->innerJoin('u.subscriptions', 's')
            ->leftJoin('u.role', 'r')
            ->where('r.name = :role')
            ->andWhere('s.status IN (:activeStatuses)')
            ->setParameter('role', 'ROLE_PROVIDER')
            ->setParameter('activeStatuses', ['active', 'trialing']);

        // Note: Les professionnels DOIVENT avoir un abonnement actif pour apparaître dans la recherche
        // Cela garantit que seuls les professionnels payants sont visibles

        // Filtrer les professionnels de santé acceptant de nouveaux patients
        if ($data->acceptingNewPatients) {
            $qb->andWhere('u.acceptingNewPatients = :accepting')
               ->setParameter('accepting', true);
        }

        // Filtrer par spécialités
        if (!empty($data->specialties)) {
            $specialtyConditions = [];
            foreach ($data->specialties as $index => $specialty) {
                $specialtyConditions[] = "JSON_CONTAINS(u.specialties, :specialty{$index}) = 1";
                $qb->setParameter("specialty{$index}", json_encode($specialty));
            }
            $qb->andWhere('(' . implode(' OR ', $specialtyConditions) . ')');
        }

        // Filtrer par langues
        if (!empty($data->languages)) {
            $languageConditions = [];
            foreach ($data->languages as $index => $language) {
                $languageConditions[] = "JSON_CONTAINS(u.languages, :language{$index}) = 1";
                $qb->setParameter("language{$index}", json_encode($language));
            }
            $qb->andWhere('(' . implode(' OR ', $languageConditions) . ')');
        }

        // Gérer la géolocalisation
        $coordinates = null;
        if ($data->hasLocationCriteria()) {
            $coordinates = $this->resolveCoordinates($data);
            if ($coordinates && $data->radius) {
                // Utiliser la formule de Haversine pour la distance
                $qb->addSelect('(6371 * acos(cos(radians(:lat)) * cos(radians(u.latitude)) * cos(radians(u.longitude) - radians(:lng)) + sin(radians(:lat)) * sin(radians(u.latitude)))) AS distance')
                   ->andWhere('u.latitude IS NOT NULL AND u.longitude IS NOT NULL')
                   ->having('distance <= :radius')
                   ->setParameter('lat', $coordinates['lat'])
                   ->setParameter('lng', $coordinates['lng'])
                   ->setParameter('radius', $data->radius);
            }
        }

        // Appliquer le tri
        $this->applySorting($qb, $data, $coordinates !== null);

        // Pagination
        $qb->setFirstResult($data->offset)
           ->setMaxResults($data->limit);

        $results = $qb->getQuery()->getResult();

        // Enrichir les résultats
        $enrichedResults = [];
        foreach ($results as $result) {
            if (is_array($result)) {
                $provider = $result[0];
                $distance = $result['distance'] ?? null;
            } else {
                $provider = $result;
                $distance = null;
            }

            $providerData = $this->formatProviderData($provider, $distance, $data);

            // Ajouter les créneaux disponibles si demandé
            if ($data->includeTimeSlots) {
                $providerData['available_slots'] = $this->getAvailableTimeSlots($provider, $data);
            }

            // Ajouter les avis si demandé
            if ($data->includeReviews) {
                $providerData['reviews'] = $this->getReviews($provider);
            }

            $enrichedResults[] = $providerData;
        }

        // Compter le total pour la pagination
        $totalQuery = clone $qb;
        $totalQuery->select('COUNT(DISTINCT u.id)')
                   ->setFirstResult(0)
                   ->setMaxResults(null);

        if ($coordinates) {
            $totalQuery->resetDQLPart('having');
        }

        $total = $totalQuery->getQuery()->getSingleScalarResult();

        return [
            'results' => $enrichedResults,
            'pagination' => [
                'total' => (int) $total,
                'count' => count($enrichedResults),
                'offset' => $data->offset,
                'limit' => $data->limit,
                'has_more' => ($data->offset + $data->limit) < $total
            ],
            'search_criteria' => [
                'location' => $data->location,
                'coordinates' => $coordinates,
                'radius' => $data->radius,
                'specialties' => $data->specialties,
                'languages' => $data->languages,
                'service_type' => $data->serviceType,
                'sort_by' => $data->sortBy
            ]
        ];
    }

    private function resolveCoordinates(SearchHealthcareProvidersDTO $data): ?array
    {
        // Si les coordonnées sont déjà fournies
        if ($data->latitude !== null && $data->longitude !== null) {
            return ['lat' => $data->latitude, 'lng' => $data->longitude];
        }

        // Géocoder l'adresse
        if ($data->location) {
            return $this->geocodingService->geocode($data->location);
        }

        return null;
    }

    private function applySorting($qb, SearchHealthcareProvidersDTO $data, bool $hasDistance): void
    {
        switch ($data->sortBy) {
            case 'distance':
                if ($hasDistance) {
                    $qb->orderBy('distance', $data->sortOrder);
                }
                break;
            case 'rating':
                $qb->orderBy('u.averageRating', $data->sortOrder);
                break;
            case 'price':
                // Trier par prix moyen des consultations
                $qb->leftJoin('u.timeSlots', 'ts')
                   ->addSelect('AVG(ts.price) as avg_price')
                   ->groupBy('u.id')
                   ->orderBy('avg_price', $data->sortOrder);
                break;
            case 'availability':
                // Trier par nombre de créneaux disponibles
                $qb->leftJoin('u.timeSlots', 'ats', 'WITH', 'ats.status = :available AND ats.date >= :today')
                   ->addSelect('COUNT(ats.id) as available_count')
                   ->setParameter('available', 'available')
                   ->setParameter('today', new \DateTime('today'))
                   ->groupBy('u.id')
                   ->orderBy('available_count', $data->sortOrder);
                break;
            default:
                $qb->orderBy('u.createdAt', 'desc');
        }
    }

    private function formatProviderData(User $provider, ?float $distance, SearchHealthcareProvidersDTO $data): array
    {
        $providerData = [
            'id' => $provider->getId(),
            'first_name' => $provider->getFirstName(),
            'last_name' => $provider->getLastName(),
            'email' => $provider->getEmail(),
            'phone' => $provider->getPhone(),
            'specialties' => $provider->getSpecialties() ?? [],
            'spoken_languages' => $provider->getSpokenLanguages() ?? [],
            'bio' => $provider->getBio(),
            'experience_years' => $provider->getExperienceYears(),
            'location' => [
                'address' => $provider->getAddress(),
                'city' => $provider->getCity()?->getName(),
                'postal_code' => $provider->getPostalCode(),
                'country' => $provider->getCountry()?->getName(),
                'coordinates' => [
                    'latitude' => $provider->getLatitude(),
                    'longitude' => $provider->getLongitude()
                ]
            ],
            'rating' => [
                'average' => $provider->getAverageRating(),
                'count' => $provider->getReviewCount()
            ],
            'accepting_new_patients' => $provider->getAcceptingNewPatients(),
            'consultation_types' => $this->getConsultationTypes($provider, $data->serviceType)
        ];

        if ($distance !== null) {
            $providerData['distance_km'] = round($distance, 2);
        }

        return $providerData;
    }

    private function getConsultationTypes(User $provider, ?string $serviceType): array
    {
        // Récupérer les types de consultation disponibles
        $types = [];

        // Vérifier si le professionnel propose des consultations au cabinet
        if ($serviceType === 'consultation' || $serviceType === 'both') {
            $types[] = [
                'type' => 'consultation',
                'name' => 'Consultation au cabinet',
                'available' => true // À améliorer avec la vraie logique
            ];
        }

        // Vérifier si le professionnel propose des visites à domicile
        if ($serviceType === 'home_visit' || $serviceType === 'both') {
            $types[] = [
                'type' => 'home_visit',
                'name' => 'Visite à domicile',
                'available' => in_array('home_visits', $provider->getSpecialties() ?? [])
            ];
        }

        return $types;
    }

    private function getAvailableTimeSlots(User $provider, SearchHealthcareProvidersDTO $data): array
    {
        $startDate = $data->getPreferredDateTime() ?? new \DateTime('today');
        $endDate = clone $startDate;
        $endDate->modify('+30 days');

        $slots = $this->timeSlotRepository->findAvailableSlots($provider, $startDate, $endDate);

        $timeSlotHours = $data->getTimeSlotHours();

        $formattedSlots = [];
        foreach ($slots as $slot) {
            // Filtrer par créneau horaire si spécifié
            if ($timeSlotHours) {
                $hour = (int) $slot->getStartTime()->format('H');
                if ($hour < $timeSlotHours['start'] || $hour >= $timeSlotHours['end']) {
                    continue;
                }
            }

            // Filtrer par prix si spécifié
            if ($data->maxPrice && $slot->getPrice() && (float) $slot->getPrice() > $data->maxPrice) {
                continue;
            }

            $formattedSlots[] = [
                'id' => $slot->getId(),
                'date' => $slot->getDate()->format('Y-m-d'),
                'start_time' => $slot->getStartTime()->format('H:i'),
                'end_time' => $slot->getEndTime()->format('H:i'),
                'duration' => $slot->getDuration(),
                'appointment_type' => $slot->getAppointmentType(),
                'price' => $slot->getPrice() ? (float) $slot->getPrice() : null,
                'currency' => $slot->getCurrency(),
                'remaining_slots' => $slot->getRemainingSlots()
            ];
        }

        return array_slice($formattedSlots, 0, 10); // Limiter à 10 créneaux
    }

    private function getReviews(User $provider): array
    {
        // À implémenter quand l'entité Review sera créée
        return [
            'count' => $provider->getReviewCount(),
            'average_rating' => $provider->getAverageRating(),
            'recent_reviews' => [] // À implémenter
        ];
    }
}
