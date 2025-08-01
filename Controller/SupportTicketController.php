<?php

namespace App\Controller;

use App\Repository\SupportTicketRepository;
use App\Service\SupportTicketService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;

class SupportTicketController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SupportTicketRepository $supportTicketRepository,
        private SerializerInterface $serializer,
        private LoggerInterface $logger,
        private SupportTicketService $supportTicketService
    ) {
    }

    public function respond(int $id, Request $request): JsonResponse
    {
        $ticket = $this->supportTicketRepository->find($id);

        if (!$ticket) {
            return $this->json([
                'success' => false,
                'error' => 'Ticket de support non trouvé'
            ], 404);
        }

        if ($ticket->isClosed()) {
            return $this->json([
                'success' => false,
                'error' => 'Impossible de répondre à un ticket fermé'
            ], 400);
        }

        // Récupérer les données de la réponse
        $data = json_decode($request->getContent(), true);
        $response = $data['response'] ?? null;
        $closeTicket = $data['close_ticket'] ?? false;
        $internalNotes = $data['internal_notes'] ?? null;
        $sendEmail = $data['send_email'] ?? true;

        if (!$response) {
            return $this->json([
                'success' => false,
                'error' => 'La réponse est requise'
            ], 400);
        }

        if (strlen($response) < 10) {
            return $this->json([
                'success' => false,
                'error' => 'La réponse doit contenir au moins 10 caractères'
            ], 400);
        }

        try {
            /** @var \App\Entity\User $adminUser */
            $adminUser = $this->getUser();

            // Répondre au ticket
            $ticket->respondToTicket($adminUser, $response, $closeTicket);

            // Ajouter les notes internes si fournies
            if ($internalNotes) {
                $currentNotes = $ticket->getInternalNotes() ?? '';
                $timestamp = (new \DateTime())->format('Y-m-d H:i:s');
                $newNote = "\n[{$timestamp}] {$adminUser->getFirstName()} {$adminUser->getLastName()}: {$internalNotes}";
                $ticket->setInternalNotes($currentNotes . $newNote);
            }

            $this->entityManager->persist($ticket);
            $this->entityManager->flush();

            // Log de l'action
            $this->logger->info('Support ticket response added', [
                'ticket_id' => $ticket->getId(),
                'subject' => $ticket->getSubject(),
                'responded_by' => $adminUser->getEmail(),
                'closed' => $closeTicket,
                'response_time_minutes' => $ticket->getResponseTimeMinutes(),
                'status' => $ticket->getStatus()
            ]);

            // Envoyer l'email de notification si demandé
            if ($sendEmail) {
                $this->supportTicketService->sendResponseNotification($ticket, $response);
            }

            // Sérialiser la réponse
            $data = $this->serializer->normalize($ticket, 'json', [
                'groups' => ['support_ticket:read', 'support_ticket:detail']
            ]);

            return $this->json([
                'success' => true,
                'message' => $closeTicket ? 'Ticket résolu avec succès' : 'Réponse ajoutée avec succès',
                'data' => $data
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error responding to support ticket', [
                'ticket_id' => $id,
                'error' => $e->getMessage(),
                'admin_id' => $this->getUser()->getId()
            ]);

            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de l\'ajout de la réponse: ' . $e->getMessage()
            ], 500);
        }
    }

    public function close(int $id, Request $request): JsonResponse
    {
        $ticket = $this->supportTicketRepository->find($id);

        if (!$ticket) {
            return $this->json([
                'success' => false,
                'error' => 'Ticket de support non trouvé'
            ], 404);
        }

        if ($ticket->isClosed()) {
            return $this->json([
                'success' => false,
                'error' => 'Ce ticket est déjà fermé'
            ], 400);
        }

        // Récupérer les données de fermeture
        $data = json_decode($request->getContent(), true);
        $reason = $data['reason'] ?? null;
        $sendNotification = $data['send_notification'] ?? true;
        $internalNotes = $data['internal_notes'] ?? null;

        try {
            /** @var \App\Entity\User $adminUser */
            $adminUser = $this->getUser();

            // Fermer le ticket
            $ticket->closeTicket($adminUser, $reason);

            // Ajouter les notes internes si fournies
            if ($internalNotes) {
                $currentNotes = $ticket->getInternalNotes() ?? '';
                $timestamp = (new \DateTime())->format('Y-m-d H:i:s');
                $newNote = "\n[{$timestamp}] {$adminUser->getFirstName()} {$adminUser->getLastName()}: {$internalNotes}";
                $ticket->setInternalNotes($currentNotes . $newNote);
            }

            $this->entityManager->persist($ticket);
            $this->entityManager->flush();

            // Log de l'action
            $this->logger->info('Support ticket closed', [
                'ticket_id' => $ticket->getId(),
                'subject' => $ticket->getSubject(),
                'closed_by' => $adminUser->getEmail(),
                'reason' => $reason,
                'days_open' => $ticket->getDaysOpen(),
                'total_responses' => $ticket->getConversationCount()
            ]);

            // Envoyer la notification de fermeture si demandé
            if ($sendNotification) {
                $this->supportTicketService->sendClosureNotification($ticket, $reason);
            }

            // Sérialiser la réponse
            $data = $this->serializer->normalize($ticket, 'json', [
                'groups' => ['support_ticket:read', 'support_ticket:detail']
            ]);

            return $this->json([
                'success' => true,
                'message' => 'Ticket fermé avec succès',
                'data' => $data
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error closing support ticket', [
                'ticket_id' => $id,
                'error' => $e->getMessage(),
                'admin_id' => $this->getUser()->getId()
            ]);

            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la fermeture: ' . $e->getMessage()
            ], 500);
        }
    }
}
