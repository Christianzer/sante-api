<?php

namespace App\Controller;

use App\Service\DashboardService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

    #[Route('api/admin/dashboard', name: 'admin_dashboard_')]
class AdminDashboardController extends AbstractController
{
    public function __construct(
        private DashboardService $dashboardService
    ) {}

    /**
     * Endpoint principal du dashboard avec toutes les données
     */
    #[Route('', name: 'overview', methods: ['GET'])]
    public function overview(Request $request): JsonResponse
    {
        try {
            $period = $request->query->get('period', '30'); // 7, 30, 90 jours
            $refreshCache = $request->query->getBoolean('refresh', false);

            $dashboardData = $this->dashboardService->getDashboardData($period, $refreshCache);

            return $this->json([
                'success' => true,
                'data' => $dashboardData,
                'generated_at' => (new \DateTime())->format('Y-m-d H:i:s'),
                'period' => $period . ' jours'
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération des données du dashboard',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Métriques principales uniquement (pour refresh rapide)
     */
    #[Route('/metrics', name: 'metrics', methods: ['GET'])]
    public function getMainMetrics(): JsonResponse
    {
        try {
            $metrics = $this->dashboardService->getMainMetrics();

            return $this->json([
                'success' => true,
                'data' => $metrics,
                'updated_at' => (new \DateTime())->format('Y-m-d H:i:s')
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération des métriques',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Données pour les graphiques
     */
    #[Route('/charts', name: 'charts', methods: ['GET'])]
    public function getChartsData(Request $request): JsonResponse
    {
        try {
            $period = $request->query->get('period', '30');
            $charts = $this->dashboardService->getChartsData($period);

            return $this->json([
                'success' => true,
                'data' => $charts,
                'period' => $period . ' jours'
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération des graphiques',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Tableaux des éléments récents
     */
    #[Route('/recent', name: 'recent', methods: ['GET'])]
    public function getRecentData(): JsonResponse
    {
        try {
            $recentData = $this->dashboardService->getRecentData();

            return $this->json([
                'success' => true,
                'data' => $recentData,
                'updated_at' => (new \DateTime())->format('Y-m-d H:i:s')
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération des données récentes',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Alertes et notifications
     */
    #[Route('/alerts', name: 'alerts', methods: ['GET'])]
    public function getAlerts(): JsonResponse
    {
        try {
            $alerts = $this->dashboardService->getAlerts();

            return $this->json([
                'success' => true,
                'data' => $alerts,
                'count' => array_sum(array_column($alerts, 'count')),
                'updated_at' => (new \DateTime())->format('Y-m-d H:i:s')
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération des alertes',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Statistiques du système
     */
    #[Route('/system', name: 'system', methods: ['GET'])]
    public function getSystemStats(): JsonResponse
    {
        try {
            $systemStats = $this->dashboardService->getSystemStats();

            return $this->json([
                'success' => true,
                'data' => $systemStats,
                'updated_at' => (new \DateTime())->format('Y-m-d H:i:s')
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération des statistiques système',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
