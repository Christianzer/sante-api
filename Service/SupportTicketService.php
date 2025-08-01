<?php

namespace App\Service;

use App\Entity\SupportTicket;
use App\Entity\User;
use App\Repository\SupportTicketRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;

class SupportTicketService
{
    public function __construct(
        private SupportTicketRepository $supportTicketRepository,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        private string $fromEmail = 'support@nalacare.com'
    ) {
    }

    public function sendResponseNotification(SupportTicket $ticket, string $response): void
    {
        try {
            $email = (new TemplatedEmail())
                ->from($this->fromEmail)
                ->to($ticket->getUser()->getEmail())
                ->subject('Réponse à votre demande de support - NalaCare')
                ->htmlTemplate('emails/support_response.html.twig')
                ->context([
                    'ticket' => $ticket,
                    'user' => $ticket->getUser(),
                    'response' => $response
                ]);

            $this->mailer->send($email);

            $this->logger->info('Support response notification sent', [
                'ticket_id' => $ticket->getId(),
                'user_email' => $ticket->getUser()->getEmail()
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to send support response notification', [
                'ticket_id' => $ticket->getId(),
                'error' => $e->getMessage()
            ]);
        }
    }

    public function sendClosureNotification(SupportTicket $ticket, ?string $reason): void
    {
        try {
            $email = (new TemplatedEmail())
                ->from($this->fromEmail)
                ->to($ticket->getUser()->getEmail())
                ->subject('Votre demande de support a été traitée - NalaCare')
                ->htmlTemplate('emails/support_closure.html.twig')
                ->context([
                    'ticket' => $ticket,
                    'user' => $ticket->getUser(),
                    'reason' => $reason
                ]);

            $this->mailer->send($email);

            $this->logger->info('Support closure notification sent', [
                'ticket_id' => $ticket->getId(),
                'user_email' => $ticket->getUser()->getEmail()
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to send support closure notification', [
                'ticket_id' => $ticket->getId(),
                'error' => $e->getMessage()
            ]);
        }
    }

    public function assignTicket(SupportTicket $ticket, User $admin): void
    {
        $ticket->setAssignedTo($admin);
        $ticket->setStatus('in_progress');
        $ticket->setUpdatedAt(new \DateTime());

        $this->entityManager->persist($ticket);
        $this->entityManager->flush();

        $this->logger->info('Support ticket assigned', [
            'ticket_id' => $ticket->getId(),
            'assigned_to' => $admin->getEmail()
        ]);
    }

    public function escalateTicket(SupportTicket $ticket, User $escalatedBy): void
    {
        $ticket->setPriority('urgent');
        $ticket->setAssignedTo($escalatedBy);
        $ticket->setStatus('in_progress');
        $ticket->addConversationMessage($escalatedBy, 'Ticket escaladé en priorité urgente', 'update');
        $ticket->setUpdatedAt(new \DateTime());

        $this->entityManager->persist($ticket);
        $this->entityManager->flush();

        $this->logger->warning('Support ticket escalated', [
            'ticket_id' => $ticket->getId(),
            'escalated_by' => $escalatedBy->getEmail(),
            'days_open' => $ticket->getDaysOpen()
        ]);
    }

    public function addInternalNote(SupportTicket $ticket, User $admin, string $note): void
    {
        $currentNotes = $ticket->getInternalNotes() ?? '';
        $timestamp = (new \DateTime())->format('Y-m-d H:i:s');
        $newNote = "\n[{$timestamp}] {$admin->getFirstName()} {$admin->getLastName()}: {$note}";
        $ticket->setInternalNotes($currentNotes . $newNote);
        $ticket->setUpdatedAt(new \DateTime());

        $this->entityManager->persist($ticket);
        $this->entityManager->flush();

        $this->logger->info('Internal note added to ticket', [
            'ticket_id' => $ticket->getId(),
            'added_by' => $admin->getEmail()
        ]);
    }

    public function getTicketStatistics(): array
    {
        return $this->supportTicketRepository->getStatistics();
    }

    public function getTicketsByPriority(): array
    {
        return [
            'urgent' => $this->supportTicketRepository->findByPriority('urgent'),
            'high' => $this->supportTicketRepository->findByPriority('high'),
            'medium' => $this->supportTicketRepository->findByPriority('medium'),
            'low' => $this->supportTicketRepository->findByPriority('low')
        ];
    }

    public function getUnansweredTickets(): array
    {
        return $this->supportTicketRepository->findUnanswered();
    }

    public function getMyTickets(User $admin): array
    {
        return $this->supportTicketRepository->findAssignedTo($admin->getId());
    }

    public function generateTicketReport(SupportTicket $ticket): array
    {
        return [
            'basic_info' => [
                'id' => $ticket->getId(),
                'subject' => $ticket->getSubject(),
                'category' => $ticket->getCategoryLabel(),
                'priority' => $ticket->getPriorityLabel(),
                'status' => $ticket->getStatusLabel(),
                'created_at' => $ticket->getCreatedAt(),
                'updated_at' => $ticket->getUpdatedAt(),
                'days_open' => $ticket->getDaysOpen()
            ],
            'user_info' => [
                'name' => $ticket->getUserName(),
                'email' => $ticket->getUser()->getEmail(),
                'user_type' => $ticket->getUser()->getUserType(),
                'account_created' => $ticket->getUser()->getCreatedAt()
            ],
            'management' => [
                'assigned_to' => $ticket->getAssignedToName(),
                'closed_by' => $ticket->getClosedByName(),
                'first_response_at' => $ticket->getFirstResponseAt(),
                'last_response_at' => $ticket->getLastResponseAt(),
                'response_time_minutes' => $ticket->getResponseTimeMinutes(),
                'closed_at' => $ticket->getClosedAt()
            ],
            'content' => [
                'description' => $ticket->getDescription(),
                'admin_response' => $ticket->getAdminResponse(),
                'internal_notes' => $ticket->getInternalNotes(),
                'conversation_count' => $ticket->getConversationCount(),
                'attachment_count' => $ticket->getAttachmentCount()
            ],
            'satisfaction' => [
                'rating' => $ticket->getSatisfactionRating(),
                'feedback' => $ticket->getUserFeedback()
            ]
        ];
    }

    public function updateTicketPriority(SupportTicket $ticket, string $priority, User $admin): void
    {
        $oldPriority = $ticket->getPriority();
        $ticket->setPriority($priority);
        $ticket->addConversationMessage(
            $admin,
            "Priorité modifiée de {$oldPriority} à {$priority}",
            'update'
        );
        $ticket->setUpdatedAt(new \DateTime());

        $this->entityManager->persist($ticket);
        $this->entityManager->flush();

        $this->logger->info('Ticket priority updated', [
            'ticket_id' => $ticket->getId(),
            'old_priority' => $oldPriority,
            'new_priority' => $priority,
            'updated_by' => $admin->getEmail()
        ]);
    }

    public function bulkUpdateTickets(array $ticketIds, array $updates, User $admin): array
    {
        $tickets = $this->supportTicketRepository->findBy(['id' => $ticketIds]);
        $processedCount = 0;
        $errors = [];

        foreach ($tickets as $ticket) {
            try {
                if (isset($updates['status']) && !$ticket->isClosed()) {
                    $ticket->setStatus($updates['status']);
                }

                if (isset($updates['priority'])) {
                    $ticket->setPriority($updates['priority']);
                }

                if (isset($updates['assigned_to'])) {
                    $assignedAdmin = $this->entityManager->getRepository(User::class)
                        ->find($updates['assigned_to']);
                    if ($assignedAdmin) {
                        $ticket->setAssignedTo($assignedAdmin);
                    }
                }

                $ticket->setUpdatedAt(new \DateTime());
                $this->entityManager->persist($ticket);
                $processedCount++;

            } catch (\Exception $e) {
                $errors[] = [
                    'ticket_id' => $ticket->getId(),
                    'error' => $e->getMessage()
                ];
            }
        }

        $this->entityManager->flush();

        $this->logger->info('Bulk ticket update completed', [
            'processed_count' => $processedCount,
            'error_count' => count($errors),
            'updated_by' => $admin->getEmail()
        ]);

        return [
            'processed_count' => $processedCount,
            'errors' => $errors
        ];
    }
}
