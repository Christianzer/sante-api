<?php

namespace App\Controller;


use App\DTO\Subscription\CancelSubscriptionDTO;
use App\Repository\SubscriptionRepository;
use App\Service\SubscriptionService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;
/**
 * Contrôleur admin pour la gestion avancée des abonnements
 */
#[Route('/api/admin/subscriptions', name: 'admin_subscription_')]
#[IsGranted('ROLE_ADMIN')]
class AdminSubscriptionController extends AbstractController
{
    public function __construct(
        private SubscriptionService $subscriptionService,
        private SubscriptionRepository $subscriptionRepository,
        private SerializerInterface $serializer,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Liste tous les abonnements avec filtres et pagination
     */
    #[Route('', name: 'list', methods: ['GET'])]
    public function listSubscriptions(Request $request): JsonResponse
    {
        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 20);

        $filters = [
            'status' => $request->query->get('status'),
            'planId' => $request->query->getInt('plan_id') ?: null,
            'search' => $request->query->get('search'),
            'startDate' => $request->query->get('start_date') ? new \DateTime($request->query->get('start_date')) : null,
            'endDate' => $request->query->get('end_date') ? new \DateTime($request->query->get('end_date')) : null,
        ];

        // Filtrer les valeurs nulles
        $filters = array_filter($filters, fn($value) => $value !== null);

        $result = $this->subscriptionService->searchSubscriptions($filters, $page, $limit);

        $data = $this->serializer->serialize($result['subscriptions'], 'json', [
            'groups' => ['subscription:admin']
        ]);


        return new JsonResponse([
            'subscriptions' => json_decode($data),
            'pagination' => $result['pagination']
        ]);
    }

    /**
     * Récupère les statistiques des abonnements
     */
    #[Route('/stats', name: 'stats', methods: ['GET'])]
    public function getSubscriptionStats(): JsonResponse
    {
        try {
            $stats = $this->subscriptionService->getSubscriptionStats();

            return new JsonResponse([
                'stats' => $stats
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des statistiques', [
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération des statistiques'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Synchronise tous les abonnements avec Stripe
     */
    #[Route('/sync', name: 'sync', methods: ['POST'])]
    public function syncSubscriptions(): JsonResponse
    {
        try {
            $results = $this->subscriptionService->syncAllSubscriptionsWithStripe();

            return new JsonResponse([
                'message' => 'Synchronisation terminée',
                'results' => $results
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la synchronisation', [
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la synchronisation'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Traite les expirations de période d'essai
     */
    #[Route('/handle-trial-expirations', name: 'handle_trial_expirations', methods: ['POST'])]
    public function handleTrialExpirations(): JsonResponse
    {
        try {
            $results = $this->subscriptionService->handleTrialExpirations();

            return new JsonResponse([
                'message' => 'Expirations d\'essai traitées',
                'results' => $results
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors du traitement des expirations d\'essai', [
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors du traitement des expirations d\'essai'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Récupère les revenus mensuels
     */
    #[Route('/revenue/{year}', name: 'monthly_revenue', methods: ['GET'], requirements: ['year' => '\d{4}'])]
    public function getMonthlyRevenue(int $year): JsonResponse
    {
        try {
            $revenue = $this->subscriptionService->getMonthlyRevenue($year);

            return new JsonResponse([
                'year' => $year,
                'monthly_revenue' => $revenue
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des revenus', [
                'year' => $year,
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération des revenus'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Force l'annulation d'un abonnement (admin seulement)
     */
    #[Route('/{subscriptionId}/force-cancel', name: 'force_cancel', methods: ['POST'], requirements: ['subscriptionId' => '\d+'])]
    public function forceCancel(int $subscriptionId, Request $request): JsonResponse
    {
        try {
            $dto = new CancelSubscriptionDTO();
            $dto->setCancelType('immediately');
            $dto->setCancelReason('Annulation forcée par un administrateur');

            if ($request->getContent()) {
                $requestData = json_decode($request->getContent(), true);
                if (isset($requestData['cancel_reason'])) {
                    $dto->setCancelReason($requestData['cancel_reason']);
                }
                if (isset($requestData['refund'])) {
                    $dto->setRefund($requestData['refund']);
                }
            }

            $canceledSubscription = $this->subscriptionService->cancelSubscription($subscriptionId, $dto);

            $data = $this->serializer->serialize($canceledSubscription, 'json', [
                'groups' => ['subscription:admin']
            ]);

            return new JsonResponse([
                'message' => 'Abonnement annulé avec succès par l\'administrateur',
                'subscription' => json_decode($data)
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de l\'annulation forcée', [
                'subscription_id' => $subscriptionId,
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de l\'annulation forcée',
                'message' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Récupère les abonnements qui expirent bientôt
     */
    #[Route('/expiring', name: 'expiring', methods: ['GET'])]
    public function getExpiringSubscriptions(Request $request): JsonResponse
    {
        try {
            $days = $request->query->getInt('days', 7);
            $subscriptions = $this->subscriptionService->getExpiringSubscriptions($days);

            $data = $this->serializer->serialize($subscriptions, 'json', [
                'groups' => ['subscription:admin']
            ]);

            return new JsonResponse([
                'expiring_subscriptions' => json_decode($data),
                'count' => count($subscriptions),
                'days_before_expiration' => $days
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des abonnements expirants', [
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération des abonnements expirants'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Récupère les abonnements qui se renouvellent bientôt
     */
    #[Route('/renewing', name: 'renewing', methods: ['GET'])]
    public function getRenewingSubscriptions(Request $request): JsonResponse
    {
        try {
            $days = $request->query->getInt('days', 3);
            $subscriptions = $this->subscriptionService->getRenewingSubscriptions($days);

            $data = $this->serializer->serialize($subscriptions, 'json', [
                'groups' => ['subscription:admin']
            ]);

            return new JsonResponse([
                'renewing_subscriptions' => json_decode($data),
                'count' => count($subscriptions),
                'days_before_renewal' => $days
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des abonnements à renouveler', [
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération des abonnements à renouveler'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Récupère les abonnements en échec de paiement
     */
    #[Route('/failed', name: 'failed', methods: ['GET'])]
    public function getFailedSubscriptions(): JsonResponse
    {
        try {
            $subscriptions = $this->subscriptionService->getFailedSubscriptions();

            $data = $this->serializer->serialize($subscriptions, 'json', [
                'groups' => ['subscription:admin']
            ]);

            return new JsonResponse([
                'failed_subscriptions' => json_decode($data),
                'count' => count($subscriptions)
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des abonnements en échec', [
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération des abonnements en échec'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Export des données d'abonnements
     */
    #[Route('/export', name: 'export', methods: ['GET'])]
    public function exportSubscriptions(Request $request): JsonResponse
    {
        try {
            $format = $request->query->get('format', 'json');
            $filters = [
                'status' => $request->query->get('status'),
                'planType' => $request->query->get('plan_type'),
                'startDate' => $request->query->get('start_date') ? new \DateTime($request->query->get('start_date')) : null,
                'endDate' => $request->query->get('end_date') ? new \DateTime($request->query->get('end_date')) : null,
            ];

            // Filtrer les valeurs nulles
            $filters = array_filter($filters, fn($value) => $value !== null);

            // Récupérer toutes les données sans pagination pour l'export
            $result = $this->subscriptionService->searchSubscriptions($filters, 1, 10000);
            $subscriptions = $result['subscriptions'];

            if ($format === 'csv') {
                return $this->exportToCsv($subscriptions);
            }

            $data = $this->serializer->serialize($subscriptions, 'json', [
                'groups' => ['subscription:admin', 'subscription:export']
            ]);

            return new JsonResponse([
                'subscriptions' => json_decode($data),
                'count' => count($subscriptions),
                'exported_at' => (new \DateTime())->format('Y-m-d H:i:s'),
                'filters' => $filters
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de l\'export des abonnements', [
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de l\'export des abonnements'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Statistiques détaillées par période
     */
    #[Route('/stats/detailed', name: 'detailed_stats', methods: ['GET'])]
    public function getDetailedStats(Request $request): JsonResponse
    {
        try {
            $year = $request->query->getInt('year', (int) date('Y'));
            $month = $request->query->getInt('month');

            $stats = $this->subscriptionService->getSubscriptionStats();
            $monthlyRevenue = $this->subscriptionService->getMonthlyRevenue($year);

            $detailedStats = [
                'overview' => $stats,
                'monthly_breakdown' => $monthlyRevenue,
                'year' => $year,
            ];

            // Ajouter des statistiques mensuelles spécifiques si un mois est demandé
            if ($month) {
                $startDate = new \DateTime("$year-$month-01");
                $endDate = clone $startDate;
                $endDate->modify('last day of this month');

                $monthlyFilters = [
                    'startDate' => $startDate,
                    'endDate' => $endDate
                ];

                $monthlyResult = $this->subscriptionService->searchSubscriptions($monthlyFilters, 1, 10000);
                $detailedStats['month_detail'] = [
                    'month' => $month,
                    'subscriptions_count' => count($monthlyResult['subscriptions']),
                    'subscriptions' => $this->serializer->serialize($monthlyResult['subscriptions'], 'json', [
                        'groups' => ['subscription:admin']
                    ])
                ];
            }

            return new JsonResponse($detailedStats);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des statistiques détaillées', [
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération des statistiques détaillées'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Tableau de bord admin avec métriques en temps réel
     */
    #[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
    public function getDashboard(): JsonResponse
    {
        try {
            $stats = $this->subscriptionService->getSubscriptionStats();
            $expiringSubscriptions = $this->subscriptionService->getExpiringSubscriptions(7);
            $failedSubscriptions = $this->subscriptionService->getFailedSubscriptions();
            $renewingSubscriptions = $this->subscriptionService->getRenewingSubscriptions(3);
            $dashboard = [
                'stats' => $stats,
                'alerts' => [
                    'expiring_soon' => count($expiringSubscriptions),
                    'payment_failed' => count($failedSubscriptions),
                    'renewal_due' => count($renewingSubscriptions),
                ],
                'recent_activities' => $this->getRecentActivities(),
                'revenue_trend' => $this->subscriptionService->getMonthlyRevenue((int) date('Y')),
                'generated_at' => (new \DateTime())->format('Y-m-d H:i:s')
            ];

            return new JsonResponse($dashboard);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération du tableau de bord', [
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération du tableau de bord'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Récupère les activités récentes
     */
    private function getRecentActivities(): array
    {
        // Récupérer les 10 derniers abonnements créés/modifiés
        $recentSubscriptions = $this->subscriptionRepository->findBy(
            [],
            ['updatedAt' => 'DESC'],
            10
        );

        $activities = [];
        foreach ($recentSubscriptions as $subscription) {
            $activities[] = [
                'id' => $subscription->getId(),
                'type' => 'subscription_update',
                'clinician_name' => $subscription->getClinician()->getUser()->getFirstName() . ' ' .
                    $subscription->getClinician()->getUser()->getLastName(),
                'status' => $subscription->getStatus(),
                'updated_at' => $subscription->getUpdatedAt()->format('Y-m-d H:i:s'),
                'plan_name' => $subscription->getSubscriptionPlan()->getName()
            ];
        }

        return $activities;
    }

    /**
     * Export en CSV
     */
    private function exportToCsv(array $subscriptions): Response
    {
        $csvData = [];
        $csvData[] = [
            'ID',
            'Sage-femme',
            'Email',
            'Plan',
            'Type',
            'Statut',
            'Montant',
            'Devise',
            'Date de début',
            'Date de fin',
            'Période d\'essai',
            'Créé le'
        ];

        foreach ($subscriptions as $subscription) {
            $csvData[] = [
                $subscription->getId(),
                $subscription->getClinician()->getUser()->getFirstName() . ' ' .
                $subscription->getClinician()->getUser()->getLastName(),
                $subscription->getClinician()->getUser()->getEmail(),
                $subscription->getSubscriptionPlan()->getName(),
                $subscription->getPlanType(),
                $subscription->getStatus(),
                $subscription->getAmount(),
                $subscription->getCurrency(),
                $subscription->getStartDate()->format('Y-m-d'),
                $subscription->getEndDate()?->format('Y-m-d') ?? 'N/A',
                $subscription->getTrialEndDate()?->format('Y-m-d') ?? 'N/A',
                $subscription->getCreatedAt()->format('Y-m-d H:i:s')
            ];
        }

        $csvContent = '';
        foreach ($csvData as $row) {
            $csvContent .= implode(',', array_map(function($field) {
                    return '"' . str_replace('"', '""', $field) . '"';
                }, $row)) . "\n";
        }

        $response = new Response($csvContent);
        $response->headers->set('Content-Type', 'text/csv');
        $response->headers->set('Content-Disposition', 'attachment; filename="subscriptions_export_' . date('Y-m-d') . '.csv"');

        return $response;
    }

    /**
     * Bulk operations sur les abonnements
     */
    #[Route('/bulk', name: 'bulk_operations', methods: ['POST'])]
    public function bulkOperations(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            if (!isset($data['action']) || !isset($data['subscription_ids'])) {
                return new JsonResponse([
                    'error' => 'Action et IDs d\'abonnements requis'
                ], Response::HTTP_BAD_REQUEST);
            }

            $action = $data['action'];
            $subscriptionIds = $data['subscription_ids'];
            $results = [];

            foreach ($subscriptionIds as $subscriptionId) {
                try {
                    switch ($action) {
                        case 'sync':
                            $subscription = $this->subscriptionRepository->find($subscriptionId);
                            if ($subscription && $subscription->getStripeSubscriptionId()) {
                                $this->subscriptionService->syncSubscriptionStatus($subscription);
                                $results[] = ['id' => $subscriptionId, 'status' => 'synced'];
                            }
                            break;

                        case 'force_cancel':
                            $dto = new CancelSubscriptionDTO();
                            $dto->setCancelType('immediately');
                            $dto->setCancelReason($data['cancel_reason'] ?? 'Annulation groupée par admin');

                            $this->subscriptionService->cancelSubscription($subscriptionId, $dto);
                            $results[] = ['id' => $subscriptionId, 'status' => 'canceled'];
                            break;

                        default:
                            $results[] = ['id' => $subscriptionId, 'status' => 'unknown_action'];
                    }
                } catch (\Exception $e) {
                    $results[] = [
                        'id' => $subscriptionId,
                        'status' => 'error',
                        'message' => $e->getMessage()
                    ];
                }
            }

            return new JsonResponse([
                'message' => 'Opération groupée terminée',
                'action' => $action,
                'results' => $results
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de l\'opération groupée', [
                'error' => $e->getMessage()
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de l\'opération groupée'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
