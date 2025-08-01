<?php

namespace App\Service;
use App\Entity\UserReport;
use App\Entity\User;
use App\Repository\UserReportRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Notifier\NotifierInterface;
class UserReportService
{
    public function __construct(
        private UserReportRepository $userReportRepository,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        private string $fromEmail = 'support@nalacare.com'
    ) {
    }


    public function sendResolutionNotifications(UserReport $report): void
    {
        try {
            // Notifier le signaleur
            if ($report->getReporterUser()) {
                $this->sendEmailToReporter($report);
            }

            // Notifier l'utilisateur signalé si approprié
            if ($report->getReportedUser() && $this->shouldNotifyReportedUser($report)) {
                $this->sendEmailToReportedUser($report);
            }

            $this->logger->info('Resolution notifications sent', [
                'report_id' => $report->getId(),
                'reporter_notified' => (bool)$report->getReporterUser(),
                'reported_notified' => (bool)$report->getReportedUser()
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to send resolution notifications', [
                'report_id' => $report->getId(),
                'error' => $e->getMessage()
            ]);
        }
    }

    public function sendStatusChangeNotifications(UserReport $report, string $oldStatus): void
    {
        try {
            // Notifier le signaleur des changements importants
            if ($this->shouldNotifyStatusChange($oldStatus, $report->getStatus())) {
                $this->sendStatusChangeEmail($report, $oldStatus);
            }

            // Notifier l'admin assigné si changement d'assignation
            if ($report->getAssignedTo()) {
                $this->sendAssignmentEmail($report);
            }

        } catch (\Exception $e) {
            $this->logger->error('Failed to send status change notifications', [
                'report_id' => $report->getId(),
                'error' => $e->getMessage()
            ]);
        }
    }

    private function sendEmailToReporter(UserReport $report): void
    {
        $email = (new TemplatedEmail())
            ->from($this->fromEmail)
            ->to($report->getReporterUser()->getEmail())
            ->subject('Mise à jour de votre signalement - NalaCare')
            ->htmlTemplate('emails/report_resolution.html.twig')
            ->context([
                'report' => $report,
                'user' => $report->getReporterUser(),
                'isReporter' => true
            ]);

        $this->mailer->send($email);
    }

    private function sendEmailToReportedUser(UserReport $report): void
    {
        $email = (new TemplatedEmail())
            ->from($this->fromEmail)
            ->to($report->getReportedUser()->getEmail())
            ->subject('Information concernant votre compte - NalaCare')
            ->htmlTemplate('emails/report_resolution.html.twig')
            ->context([
                'report' => $report,
                'user' => $report->getReportedUser(),
                'isReporter' => false
            ]);

        $this->mailer->send($email);
    }

    private function sendStatusChangeEmail(UserReport $report, string $oldStatus): void
    {
        $email = (new TemplatedEmail())
            ->from($this->fromEmail)
            ->to($report->getReporterUser()->getEmail())
            ->subject('Mise à jour de votre signalement - NalaCare')
            ->htmlTemplate('emails/report_status_change.html.twig')
            ->context([
                'report' => $report,
                'user' => $report->getReporterUser(),
                'oldStatus' => $oldStatus
            ]);

        $this->mailer->send($email);
    }

    private function sendAssignmentEmail(UserReport $report): void
    {
        $email = (new TemplatedEmail())
            ->from($this->fromEmail)
            ->to($report->getAssignedTo()->getEmail())
            ->subject('Nouveau signalement assigné - NalaCare Admin')
            ->htmlTemplate('emails/report_assignment.html.twig')
            ->context([
                'report' => $report,
                'admin' => $report->getAssignedTo()
            ]);

        $this->mailer->send($email);
    }

    private function shouldNotifyReportedUser(UserReport $report): bool
    {
        // Ne notifier l'utilisateur signalé que pour certains types de résolution
        $notifiableTypes = ['inappropriate_behavior', 'safety_concern'];
        return in_array($report->getReportType(), $notifiableTypes) &&
            $report->getStatus() === 'resolved';
    }

    private function shouldNotifyStatusChange(string $oldStatus, string $newStatus): bool
    {
        // Notifier pour les changements significatifs
        $significantChanges = [
            'pending' => ['in_progress', 'escalated'],
            'in_progress' => ['escalated', 'resolved', 'rejected']
        ];

        return isset($significantChanges[$oldStatus]) &&
            in_array($newStatus, $significantChanges[$oldStatus]);
    }

    public function getReportStatistics(): array
    {
        return $this->userReportRepository->getStatistics();
    }

    public function assignReport(UserReport $report, User $admin): void
    {
        $report->setAssignedTo($admin);
        $report->setStatus('in_progress');
        $report->setUpdatedAt(new \DateTime());

        $this->entityManager->persist($report);
        $this->entityManager->flush();

        $this->sendAssignmentEmail($report);
    }

    public function escalateReport(UserReport $report, User $escalatedBy): void
    {
        $report->escalate($escalatedBy);

        $this->entityManager->persist($report);
        $this->entityManager->flush();

        // Log de l'escalade
        $this->logger->warning('User report escalated', [
            'report_id' => $report->getId(),
            'report_type' => $report->getReportType(),
            'escalated_by' => $escalatedBy->getEmail(),
            'days_open' => $report->getDaysOpen()
        ]);
    }

    public function addEvidence(UserReport $report, array $evidenceData, User $addedBy): void
    {
        $evidenceData['added_by'] = $addedBy->getEmail();
        $report->addEvidence($evidenceData);

        $this->entityManager->persist($report);
        $this->entityManager->flush();

        $this->logger->info('Evidence added to report', [
            'report_id' => $report->getId(),
            'evidence_type' => $evidenceData['type'] ?? 'unknown',
            'added_by' => $addedBy->getEmail()
        ]);
    }

    public function generateReportSummary(UserReport $report): array
    {
        return [
            'basic_info' => [
                'id' => $report->getId(),
                'type' => $report->getReportTypeLabel(),
                'status' => $report->getStatusLabel(),
                'priority' => $report->getPriorityLabel(),
                'created_at' => $report->getCreatedAt(),
                'days_open' => $report->getDaysOpen()
            ],
            'users' => [
                'reporter' => [
                    'name' => $report->getReporterName(),
                    'email' => $report->getReporterUser()?->getEmail(),
                    'user_type' => $report->getReporterUser()?->getUserType()
                ],
                'reported' => [
                    'name' => $report->getReportedName(),
                    'email' => $report->getReportedUser()?->getEmail(),
                    'user_type' => $report->getReportedUser()?->getUserType()
                ]
            ],
            'management' => [
                'assigned_to' => $report->getAssignedToName(),
                'resolved_by' => $report->getResolvedByName(),
                'resolved_at' => $report->getResolvedAt()
            ],
            'content' => [
                'description' => $report->getDescription(),
                'admin_notes' => $report->getAdminNotes(),
                'resolution_details' => $report->getResolutionDetails(),
                'evidence_count' => count($report->getEvidence() ?? [])
            ]
        ];
    }
}
