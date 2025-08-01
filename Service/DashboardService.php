<?php

namespace App\Service;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Service de gestion du dashboard administrateur NalaCare
 */
class DashboardService
{
    private const CACHE_TTL = 300; // 5 minutes

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CacheInterface $cache
    ) {}

    /**
     * Récupère toutes les données du dashboard
     */
    public function getDashboardData(string $period = '30', bool $refreshCache = false): array
    {
        $cacheKey = "dashboard_data_{$period}";

        if ($refreshCache) {
            $this->cache->delete($cacheKey);
        }

        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($period) {
            $item->expiresAfter(self::CACHE_TTL);

            return [
                'main_metrics' => $this->getMainMetrics(),
                'charts' => $this->getChartsData($period),
                'recent_data' => $this->getRecentData(),
                'alerts' => $this->getAlerts(),
                'system_stats' => $this->getSystemStats()
            ];
        });
    }

    /**
     * Métriques principales (4 cards top)
     */
    public function getMainMetrics(): array
    {
        return $this->cache->get('main_metrics', function (ItemInterface $item) {
            $item->expiresAfter(self::CACHE_TTL);

            $conn = $this->entityManager->getConnection();

            // Utilisateurs totaux
            $usersTotal = $this->getUsersMetrics($conn);

            // Rendez-vous ce mois
            $appointmentsMonth = $this->getAppointmentsMetrics($conn);

            // Revenus mensuels
            $revenueMonth = $this->getRevenueMetrics($conn);

            // Tickets support
            $supportTickets = $this->getSupportMetrics($conn);

            return [
                'users_total' => $usersTotal,
                'appointments_month' => $appointmentsMonth,
                'revenue_month' => $revenueMonth,
                'support_tickets' => $supportTickets
            ];
        });
    }

    /**
     * Données pour les graphiques
     */
    public function getChartsData(string $period): array
    {
        $cacheKey = "charts_data_{$period}";

        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($period) {
            $item->expiresAfter(self::CACHE_TTL);

            $conn = $this->entityManager->getConnection();
            $days = (int) $period;

            return [
                'registrations_weekly' => $this->getRegistrationsChart($conn, $days),
                'geographical_distribution' => $this->getGeographicalChart($conn),
                'top_specialties' => $this->getSpecialtiesChart($conn)
            ];
        });
    }

    /**
     * Tableaux des éléments récents
     */
    public function getRecentData(): array
    {
        return $this->cache->get('recent_data', function (ItemInterface $item) {
            $item->expiresAfter(self::CACHE_TTL);

            $conn = $this->entityManager->getConnection();

            return [
                'pending_midwives' => $this->getPendingMidwives($conn),
                'recent_payments' => $this->getRecentPayments($conn),
                'urgent_tickets' => $this->getUrgentTickets($conn)
            ];
        });
    }

    /**
     * Alertes et notifications
     */
    public function getAlerts(): array
    {
        return $this->cache->get('alerts', function (ItemInterface $item) {
            $item->expiresAfter(60); // Cache plus court pour les alertes

            $conn = $this->entityManager->getConnection();

            return [
                'pending_validations' => [
                    'type' => 'validation',
                    'count' => $this->getPendingValidationsCount($conn),
                    'priority' => 'high',
                    'message' => 'Comptes sage-femmes en attente de validation'
                ],
                'urgent_tickets' => [
                    'type' => 'support',
                    'count' => $this->getUrgentTicketsCount($conn),
                    'priority' => 'urgent',
                    'message' => 'Tickets support urgents non résolus'
                ],
                'failed_payments' => [
                    'type' => 'payment',
                    'count' => $this->getFailedPaymentsCount($conn),
                    'priority' => 'medium',
                    'message' => 'Paiements en échec à traiter'
                ]
            ];
        });
    }

    /**
     * Statistiques système
     */
    public function getSystemStats(): array
    {
        return [
            'app_version' => '1.0.0',
            'database_status' => $this->getDatabaseStatus(),
            'last_backup' => $this->getLastBackupDate(),
            'server_uptime' => $this->getServerUptime(),
            'cache_status' => 'operational',
            'api_health' => 'healthy'
        ];
    }

    /**
     * Métriques des utilisateurs
     */
    private function getUsersMetrics($conn): array
    {
        $currentMonth = date('Y-m-01');
        $lastMonth = date('Y-m-01', strtotime('-1 month'));

        $sql = "
            SELECT
    COUNT(*) AS total,
    SUM(CASE WHEN r.name = 'ROLE_PATIENT' THEN 1 ELSE 0 END) AS patients,
    SUM(CASE WHEN r.name = 'ROLE_PROVIDER' THEN 1 ELSE 0 END) AS midwives,
    SUM(CASE WHEN u.created_at >= ? THEN 1 ELSE 0 END) AS current_month,
    SUM(CASE WHEN u.created_at >= ? AND u.created_at < ? THEN 1 ELSE 0 END) AS last_month
FROM user u
JOIN role r ON u.role_id = r.id;
        ";

        $result = $conn->fetchAssociative($sql, [$currentMonth, $lastMonth, $currentMonth]);

        $evolution = $result['last_month'] > 0
            ? round((($result['current_month'] - $result['last_month']) / $result['last_month']) * 100, 1)
            : 0;

        return [
            'total' => (int) $result['total'],
            'patients' => (int) $result['patients'],
            'midwives' => (int) $result['midwives'],
            'current_month' => (int) $result['current_month'],
            'evolution_percent' => $evolution,
            'trend' => $evolution >= 0 ? 'up' : 'down'
        ];
    }

    /**
     * Métriques des rendez-vous
     */
    private function getAppointmentsMetrics($conn): array
    {
        $currentMonth = date('Y-m-01');
        $lastMonth = date('Y-m-01', strtotime('-1 month'));

        $sql = "
            SELECT
                COUNT(*) as total_month,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                COUNT(CASE WHEN appointment_date >= ? AND appointment_date < ? THEN 1 END) as last_month_total
            FROM appointment
            WHERE appointment_date >= ?
        ";

        $result = $conn->fetchAssociative($sql, [$lastMonth, $currentMonth, $currentMonth]);

        $evolution = $result['last_month_total'] > 0
            ? round((($result['total_month'] - $result['last_month_total']) / $result['last_month_total']) * 100, 1)
            : 0;

        return [
            'total_month' => (int) $result['total_month'],
            'completed' => (int) $result['completed'],
            'completion_rate' => $result['total_month'] > 0 ? round(($result['completed'] / $result['total_month']) * 100, 1) : 0,
            'evolution_percent' => $evolution,
            'trend' => $evolution >= 0 ? 'up' : 'down'
        ];
    }

    /**
     * Métriques des revenus
     */
    private function getRevenueMetrics($conn): array
    {
        $currentMonth = date('Y-m-01');
        $lastMonth = date('Y-m-01', strtotime('-1 month'));

        $sql = "
            SELECT
                COALESCE(SUM(CASE WHEN payment_date >= ? THEN amount ELSE 0 END), 0) as current_month,
                COALESCE(SUM(CASE WHEN payment_date >= ? AND payment_date < ? THEN amount ELSE 0 END), 0) as last_month,
                COUNT(CASE WHEN payment_date >= ? THEN 1 END) as transactions_count
            FROM payments
            WHERE status = 'completed'
        ";

        $result = $conn->fetchAssociative($sql, [$currentMonth, $lastMonth, $currentMonth, $currentMonth]);

        $evolution = $result['last_month'] > 0
            ? round((($result['current_month'] - $result['last_month']) / $result['last_month']) * 100, 1)
            : 0;

        return [
            'amount' => (float) $result['current_month'],
            'transactions_count' => (int) $result['transactions_count'],
            'evolution_percent' => $evolution,
            'trend' => $evolution >= 0 ? 'up' : 'down',
            'formatted_amount' => number_format($result['current_month'], 2) . ' €'
        ];
    }

    /**
     * Métriques du support
     */
    private function getSupportMetrics($conn): array
    {
        $sql = "
            SELECT
                COUNT(*) as total,
                SUM(CASE WHEN status IN ('open', 'in_progress') THEN 1 ELSE 0 END) as open,
                SUM(CASE WHEN priority = 'urgent' AND status NOT IN ('resolved', 'closed') THEN 1 ELSE 0 END) as urgent
            FROM support_ticket
        ";

        $result = $conn->fetchAssociative($sql);

        return [
            'total' => (int) $result['total'],
            'open' => (int) $result['open'],
            'urgent' => (int) $result['urgent'],
            'resolution_rate' => $result['total'] > 0 ? round((($result['total'] - $result['open']) / $result['total']) * 100, 1) : 0
        ];
    }

    /**
     * Graphique des inscriptions par semaine
     */
    private function getRegistrationsChart($conn, int $days): array
    {
        $startDate = date('Y-m-d', strtotime("-{$days} days"));

        $sql = "
          SELECT
        YEARWEEK(u.created_at, 1) AS week, -- mode 1 = semaine ISO, commence lundi
        r.name as user_type,
        COUNT(*) AS count
    FROM user u
    JOIN role r ON u.role_id = r.id
    WHERE u.created_at >= ?
    GROUP BY YEARWEEK(u.created_at, 1), r.name
    ORDER BY week
        ";

        $results = $conn->fetchAllAssociative($sql, [$startDate]);

        $chartData = [];
        foreach ($results as $row) {
            $week = date('Y-m-d', strtotime($row['week']));
            $chartData[$week][$row['user_type']] = (int) $row['count'];
        }

        return [
            'labels' => array_keys($chartData),
            'datasets' => [
                [
                    'label' => 'Patientes',
                    'data' => array_column($chartData, 'ROLE_PATIENT'),
                    'color' => '#AEE4FF'
                ],
                [
                    'label' => 'Sage-femmes',
                    'data' => array_column($chartData, 'ROLE_PROVIDER'),
                    'color' => '#000000'
                ]
            ]
        ];
    }

    /**
     * Répartition géographique
     */
    private function getGeographicalChart($conn): array
    {
        $sql = "
            SELECT
                SUBSTRING(postal_code, 1, 2) as region,
                COUNT(*) as count
            FROM user
            WHERE postal_code IS NOT NULL
            GROUP BY SUBSTRING(postal_code, 1, 2)
            ORDER BY count DESC
            LIMIT 10
        ";

        $results = $conn->fetchAllAssociative($sql);

        return [
            'regions' => array_column($results, 'region'),
            'counts' => array_column($results, 'count')
        ];
    }

    /**
     * Top spécialités
     */
    private function getSpecialtiesChart($conn): array
    {
        $sql = "
           SELECT ms.name,
                COUNT(a.id) as appointments_count
            FROM specialty ms
            JOIN clinician_specialty cs on cs.specialty_id = ms.id
            JOIN clinician cl on cl.id = cs.clinician_id
             JOIN appointment a ON a.provider_id =  cl.user_id
            GROUP BY ms.name
            ORDER BY appointments_count DESC
            LIMIT 8;
        ";

        $results = $conn->fetchAllAssociative($sql);

        return [
            'specialties' => array_column($results, 'specialty_name'),
            'counts' => array_column($results, 'appointments_count')
        ];
    }

    /**
     * Sage-femmes en attente de validation
     */
    private function getPendingMidwives($conn): array
    {
        $sql = "
            SELECT
                u.id,
                CONCAT(u.first_name, ' ', u.last_name) as name,
                u.created_at,
                mp.inami_number
            FROM user u
            JOIN role r ON u.role_id = r.id
            JOIN clinician mp ON u.id = mp.user_id
            WHERE r.name = 'ROLE_PROVIDER'
              AND mp.is_verified = false

            ORDER BY u.created_at ASC
            LIMIT 5
        ";

        return $conn->fetchAllAssociative($sql);
    }

    /**
     * Paiements récents
     */
    private function getRecentPayments($conn): array
    {
        $sql = "
           SELECT
                p.id,
                CONCAT(u.first_name, ' ', u.last_name) as midwife_name,
                p.amount,
                p.status,
                p.payment_date
            FROM payments p
            JOIN subscriptions su on p.subscription_id = su.id
            JOIN clinician cl on cl.id = su.clinician_id
            JOIN user u ON cl.user_id = u.id
            ORDER BY p.payment_date DESC
            LIMIT 5;
        ";

        return $conn->fetchAllAssociative($sql);
    }

    /**
     * Tickets urgents
     */
    private function getUrgentTickets($conn): array
    {
        $sql = "
           SELECT
                st.id,
                st.subject,
                CONCAT(u.first_name, ' ', u.last_name) as user_name,
                st.priority,
                st.created_at
            FROM support_ticket st
            JOIN user u ON st.user_id = u.id
            WHERE st.priority IN ('urgent', 'high')
              AND st.status NOT IN ('resolved', 'closed')
            ORDER BY
                CASE st.priority
                    WHEN 'urgent' THEN 1
                    WHEN 'high' THEN 2
                    ELSE 3
                END,
                st.created_at ASC
            LIMIT 5;
        ";

        return $conn->fetchAllAssociative($sql);
    }

    /**
     * Compte des validations en attente
     */
    private function getPendingValidationsCount($conn): int
    {
        $sql = "
            SELECT COUNT(*)
           FROM user u
            JOIN role r ON u.role_id = r.id
            JOIN clinician mp ON u.id = mp.user_id
            WHERE r.name = 'ROLE_PROVIDER' AND mp.is_verified = false
        ";

        return (int) $conn->fetchOne($sql);
    }

    /**
     * Compte des tickets urgents
     */
    private function getUrgentTicketsCount($conn): int
    {
        $sql = "
            SELECT COUNT(*)
            FROM support_ticket
            WHERE priority = 'urgent'
              AND status NOT IN ('resolved', 'closed')
        ";

        return (int) $conn->fetchOne($sql);
    }

    /**
     * Compte des paiements en échec
     */
    private function getFailedPaymentsCount($conn): int
    {
        $sql = "
            SELECT COUNT(*)
            FROM payments
            WHERE status = 'failed'
              AND created_at >= ?
        ";

        $lastWeek = date('Y-m-d', strtotime('-7 days'));
        return (int) $conn->fetchOne($sql, [$lastWeek]);
    }

    /**
     * Statut de la base de données
     */
    private function getDatabaseStatus(): string
    {
        try {
            $this->entityManager->getConnection()->fetchOne('SELECT 1');
            return 'operational';
        } catch (\Exception $e) {
            return 'error';
        }
    }

    /**
     * Date de la dernière sauvegarde
     */
    private function getLastBackupDate(): string
    {
        // À adapter selon votre système de sauvegarde
        return date('Y-m-d H:i:s', strtotime('-2 hours'));
    }

    /**
     * Uptime du serveur
     */
    private function getServerUptime(): string
    {
        if (function_exists('sys_getloadavg')) {
            $uptime = shell_exec('uptime');
            return trim($uptime) ?: 'Non disponible';
        }
        return 'Non disponible';
    }
}
