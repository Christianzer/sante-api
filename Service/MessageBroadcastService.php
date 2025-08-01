<?php

namespace App\Service;
use App\Entity\AdminMessage;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\Recipient\Recipient;

class MessageBroadcastService
{
    public function __construct(
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private NotifierInterface $notifier,
        private LoggerInterface $logger,
        private string $fromEmail = 'noreply@nalacare.com'
    ) {
    }

    public function broadcastMessage(AdminMessage $message): array
    {
        // Récupérer les destinataires selon le type de cible
        $recipients = $this->getRecipients($message->getTargetType());
        $recipientsCount = count($recipients);
        $sentCount = 0;
        $failedCount = 0;
        $errors = [];

        $this->logger->info('Starting message broadcast', [
            'message_id' => $message->getId(),
            'title' => $message->getTitle(),
            'target_type' => $message->getTargetType(),
            'recipients_count' => $recipientsCount
        ]);

        // Envoyer à chaque destinataire
        foreach ($recipients as $recipient) {
            try {
                $this->sendToUser($message, $recipient);
                $sentCount++;
            } catch (\Exception $e) {
                $failedCount++;
                $errors[] = [
                    'user_id' => $recipient->getId(),
                    'email' => $recipient->getEmail(),
                    'error' => $e->getMessage()
                ];

                $this->logger->warning('Failed to send message to user', [
                    'message_id' => $message->getId(),
                    'user_id' => $recipient->getId(),
                    'email' => $recipient->getEmail(),
                    'error' => $e->getMessage()
                ]);
            }
        }

        $this->logger->info('Message broadcast completed', [
            'message_id' => $message->getId(),
            'recipients_count' => $recipientsCount,
            'sent_count' => $sentCount,
            'failed_count' => $failedCount
        ]);

        return [
            'recipients_count' => $recipientsCount,
            'sent_count' => $sentCount,
            'failed_count' => $failedCount,
            'errors' => $errors
        ];
    }

    private function getRecipients(string $targetType): array
    {
        switch ($targetType) {
            case 'patients':
                return $this->userRepository->findAllPatients();
            case 'midwives':
                return $this->userRepository->findAllClinicians();
            case 'all':
            default:
                return $this->userRepository->findActiveUsers();
        }
    }

    private function sendToUser(AdminMessage $message, User $user): void
    {
        // Envoyer par email
        $this->sendEmailNotification($message, $user);

        // Envoyer notification push (si service disponible)
        if ($this->shouldSendPushNotification($message)) {
            $this->sendPushNotification($message, $user);
        }

        // Créer une notification en base pour l'application mobile
        $this->createInAppNotification($message, $user);
    }

    private function sendEmailNotification(AdminMessage $message, User $user): void
    {
        $email = (new TemplatedEmail())
            ->from($this->fromEmail)
            ->to($user->getEmail())
            ->subject($this->getEmailSubject($message))
            ->htmlTemplate('emails/admin_message.html.twig')
            ->context([
                'message' => $message,
                'user' => $user,
                'priority' => $message->getPriority()
            ]);

        $this->mailer->send($email);
    }

    private function sendPushNotification(AdminMessage $message, User $user): void
    {
        try {
            $notification = (new Notification($message->getTitle(), ['email']))
                ->content($this->truncateContent($message->getContent(), 100))
                ->importance($this->mapPriorityToImportance($message->getPriority()));

            $recipient = new Recipient(
                $user->getEmail()
            );

            $this->notifier->send($notification, $recipient);


            // Note: Ici vous pourriez intégrer avec Firebase Cloud Messaging
            // ou un autre service de notifications push

            $this->logger->info('Push notification sent', [
                'message_id' => $message->getId(),
                'user_id' => $user->getId()
            ]);
        } catch (\Exception $e) {
            $this->logger->warning('Failed to send push notification', [
                'message_id' => $message->getId(),
                'user_id' => $user->getId(),
                'error' => $e->getMessage()
            ]);
        }
    }

    private function createInAppNotification(AdminMessage $message, User $user): void
    {
        // Créer une notification en base de données pour l'application mobile
        // Cette notification sera récupérée via l'API mobile

        $inAppNotification = new \App\Entity\UserNotification();
        $inAppNotification->setUser($user);
        $inAppNotification->setTitle($message->getTitle());
        $inAppNotification->setContent($message->getContent());
        $inAppNotification->setType('admin_message');
        $inAppNotification->setPriority($message->getPriority());
        $inAppNotification->setRelatedEntityType('AdminMessage');
        $inAppNotification->setRelatedEntityId($message->getId());
        $inAppNotification->setIsRead(false);
        $inAppNotification->setCreatedAt(new \DateTime());

        $this->entityManager->persist($inAppNotification);
        $this->entityManager->flush();
    }

    private function getEmailSubject(AdminMessage $message): string
    {
        $prefix = match($message->getPriority()) {
            'error' => '[URGENT] ',
            'warning' => '[IMPORTANT] ',
            'success' => '[INFO] ',
            default => ''
        };

        return $prefix . $message->getTitle();
    }

    private function shouldSendPushNotification(AdminMessage $message): bool
    {
        // Envoyer une notification push pour les messages importants
        return in_array($message->getPriority(), ['error', 'warning']);
    }

    private function mapPriorityToImportance(string $priority): string
    {
        return match($priority) {
            'error' => Notification::IMPORTANCE_URGENT,
            'warning' => Notification::IMPORTANCE_HIGH,
            'success' => Notification::IMPORTANCE_MEDIUM,
            default => Notification::IMPORTANCE_LOW
        };
    }

    private function truncateContent(string $content, int $maxLength): string
    {
        if (strlen($content) <= $maxLength) {
            return $content;
        }

        return substr($content, 0, $maxLength - 3) . '...';
    }
}
