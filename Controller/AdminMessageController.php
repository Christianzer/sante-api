<?php

namespace App\Controller;

use App\Repository\AdminMessageRepository;
use App\Service\MessageBroadcastService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

class AdminMessageController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AdminMessageRepository $adminMessageRepository,
        private SerializerInterface $serializer,
        private LoggerInterface $logger,
        private MessageBroadcastService $messageBroadcastService
    ) {
    }


    public function send(int $id, Request $request): JsonResponse
    {
        $message = $this->adminMessageRepository->find($id);

        if (!$message) {
            return $this->json([
                'success' => false,
                'error' => 'Message non trouvé'
            ], 404);
        }

        if ($message->isIsSent()) {
            return $this->json([
                'success' => false,
                'error' => 'Ce message a déjà été envoyé'
            ], 400);
        }


        if (!$message->isIsActive()) {
            return $this->json([
                'success' => false,
                'error' => 'Ce message est inactif et ne peut pas être envoyé'
            ], 400);
        }

        try {
            // Envoyer le message via le service
            $result = $this->messageBroadcastService->broadcastMessage($message);

            // Marquer le message comme envoyé
            $message->markAsSent($result['recipients_count'], $result['sent_count']);
            $this->entityManager->persist($message);
            $this->entityManager->flush();

            // Log de l'action
            $this->logger->info('Admin message sent', [
                'message_id' => $message->getId(),
                'title' => $message->getTitle(),
                'target_type' => $message->getTargetType(),
                'recipients_count' => $result['recipients_count'],
                'sent_count' => $result['sent_count'],
                'sent_by' => $this->getUser()->getEmail()
            ]);

            // Sérialiser la réponse
            $data = $this->serializer->normalize($message, 'json', [
                'groups' => ['admin_message:read', 'admin_message:detail']
            ]);

            return $this->json([
                'success' => true,
                'message' => 'Message envoyé avec succès',
                'data' => $data,
                'stats' => [
                    'recipients_count' => $result['recipients_count'],
                    'sent_count' => $result['sent_count'],
                    'failed_count' => $result['failed_count'],
                    'delivery_rate' => $message->getDeliveryRate()
                ]
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error sending admin message', [
                'message_id' => $id,
                'error' => $e->getMessage(),
                'sent_by' => $this->getUser()->getEmail()
            ]);

            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de l\'envoi: ' . $e->getMessage()
            ], 500);
        }
    }
}
