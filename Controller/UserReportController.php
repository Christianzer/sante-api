<?php

namespace App\Controller;

use App\Repository\UserReportRepository;
use App\Service\UserReportService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
class UserReportController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserReportRepository $userReportRepository,
        private SerializerInterface $serializer,
        private LoggerInterface $logger,
        private UserReportService $userReportService
    ) {
    }

    public function resolve(int $id, Request $request): JsonResponse
    {
        $report = $this->userReportRepository->find($id);

        if (!$report) {
            return $this->json([
                'success' => false,
                'error' => 'Signalement non trouvé'
            ], 404);
        }

        if ($report->isResolved()) {
            return $this->json([
                'success' => false,
                'error' => 'Ce signalement est déjà résolu'
            ], 400);
        }

        // Récupérer les détails de résolution depuis le body
        $data = json_decode($request->getContent(), true);
        $resolutionDetails = $data['resolution_details'] ?? null;
        $sendNotification = $data['send_notification'] ?? true;

        try {
            // Résoudre le signalement
            $adminUser = $this->getUser();

            if (!$adminUser instanceof \App\Entity\User) {
                throw new \LogicException('Authenticated user must be an instance of \App\Entity\User.');
            }

            $report->resolve($adminUser, $resolutionDetails);

            // Ajouter des notes admin si fournies
            if (!empty($data['admin_notes'])) {
                $report->setAdminNotes($data['admin_notes']);
            }

            $this->entityManager->persist($report);
            $this->entityManager->flush();

            // Log de l'action
            $this->logger->info('User report resolved', [
                'report_id' => $report->getId(),
                'report_type' => $report->getReportType(),
                'resolved_by' => $adminUser->getEmail(),
                'resolution_details' => $resolutionDetails,
                'days_to_resolve' => $report->getDaysOpen()
            ]);

            // Envoyer des notifications si demandé
            if ($sendNotification) {
                $this->userReportService->sendResolutionNotifications($report);
            }

            // Sérialiser la réponse
            $data = $this->serializer->normalize($report, 'json', [
                'groups' => ['user_report:read', 'user_report:detail']
            ]);

            return $this->json([
                'success' => true,
                'message' => 'Signalement marqué comme résolu',
                'data' => $data
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error resolving user report', [
                'report_id' => $id,
                'error' => $e->getMessage(),
                'admin_id' => $this->getUser()->getId()
            ]);

            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la résolution: ' . $e->getMessage()
            ], 500);
        }
    }

    public function changeStatus(int $id, Request $request): JsonResponse
    {
        $report = $this->userReportRepository->find($id);

        if (!$report) {
            return $this->json([
                'success' => false,
                'error' => 'Signalement non trouvé'
            ], 404);
        }

        // Récupérer le nouveau statut depuis le body
        $data = json_decode($request->getContent(), true);
        $newStatus = $data['status'] ?? null;
        $priority = $data['priority'] ?? null;
        $assignedToId = $data['assigned_to'] ?? null;
        $adminNotes = $data['admin_notes'] ?? null;

        if (!$newStatus) {
            return $this->json([
                'success' => false,
                'error' => 'Le nouveau statut est requis'
            ], 400);
        }

        $validStatuses = ['pending', 'in_progress', 'resolved', 'rejected', 'escalated'];
        if (!in_array($newStatus, $validStatuses)) {
            return $this->json([
                'success' => false,
                'error' => 'Statut invalide. Statuts autorisés: ' . implode(', ', $validStatuses)
            ], 400);
        }

        try {
            $adminUser = $this->getUser();
            $oldStatus = $report->getStatus();

            // Mettre à jour le statut
            $report->setStatus($newStatus);
            $report->setUpdatedAt(new \DateTime());

            // Mettre à jour la priorité si fournie
            if ($priority) {
                $validPriorities = ['low', 'medium', 'high', 'critical'];
                if (in_array($priority, $validPriorities)) {
                    $report->setPriority($priority);
                }
            }

            // Assigner à un admin si fourni
            if ($assignedToId) {
                $assignedAdmin = $this->entityManager->getRepository(\App\Entity\User::class)
                    ->find($assignedToId);
                if ($assignedAdmin && in_array('ROLE_ADMIN', $assignedAdmin->getRoles())) {
                    $report->setAssignedTo($assignedAdmin);
                }
            }

            // Ajouter des notes admin si fournies
            if ($adminNotes) {
                $currentNotes = $report->getAdminNotes() ?? '';
                $timestamp = (new \DateTime())->format('Y-m-d H:i:s');
                $newNote = "\n[{$timestamp}] {$adminUser->getFirstName()} {$adminUser->getLastName()}: {$adminNotes}";
                $report->setAdminNotes($currentNotes . $newNote);
            }

            // Actions spéciales selon le nouveau statut
            switch ($newStatus) {
                case 'resolved':
                    if (!$report->getResolvedAt()) {
                        $report->setResolvedAt(new \DateTime());
                        $report->setResolvedBy($adminUser);
                    }
                    break;

                case 'escalated':
                    $report->setPriority('critical');
                    if (!$report->getAssignedTo()) {
                        $report->setAssignedTo($adminUser);
                    }
                    break;

                case 'in_progress':
                    if (!$report->getAssignedTo()) {
                        $report->setAssignedTo($adminUser);
                    }
                    break;
            }

            $this->entityManager->persist($report);
            $this->entityManager->flush();

            // Log de l'action
            $this->logger->info('User report status changed', [
                'report_id' => $report->getId(),
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'priority' => $report->getPriority(),
                'changed_by' => $adminUser->getEmail(),
                'assigned_to' => $report->getAssignedTo()?->getEmail()
            ]);

            // Notifications selon le changement de statut
            $this->userReportService->sendStatusChangeNotifications($report, $oldStatus);

            // Sérialiser la réponse
            $data = $this->serializer->normalize($report, 'json', [
                'groups' => ['user_report:read', 'user_report:detail']
            ]);

            return $this->json([
                'success' => true,
                'message' => 'Statut du signalement mis à jour',
                'data' => $data,
                'changes' => [
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'priority' => $report->getPriority(),
                    'assigned_to' => $report->getAssignedToName()
                ]
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error changing user report status', [
                'report_id' => $id,
                'error' => $e->getMessage(),
                'admin_id' => $this->getUser()->getId()
            ]);

            return $this->json([
                'success' => false,
                'error' => 'Erreur lors du changement de statut: ' . $e->getMessage()
            ], 500);
        }
    }
}
