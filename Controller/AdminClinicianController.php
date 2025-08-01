<?php

namespace App\Controller;

use App\Repository\ClinicianRepository;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Serializer\SerializerInterface;

class AdminClinicianController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClinicianRepository $clinicianRepository,
        private SerializerInterface $serializer,
        private LoggerInterface $logger,
        private NotificationService $notificationService
    ) {
    }

    public function validate(int $id, Request $request): JsonResponse
    {
        $midwife = $this->clinicianRepository->find($id);

        if (!$midwife) {
            return $this->json([
                'success' => false,
                'error' => 'Sage-femme non trouvée'
            ], 404);
        }

        if ($midwife->isVerified()) {
            return $this->json([
                'success' => false,
                'error' => 'Cette sage-femme est déjà validée'
            ], 400);
        }

        try {
            // Validation de la sage-femme
            $adminUser = $this->getUser();
            $midwife->validate();

            // Activation du compte utilisateur
            $midwife->getUser()->setIsActive(true);

            $this->entityManager->persist($midwife);
            $this->entityManager->flush();

            // Log de l'action
            $this->logger->info('Midwife validated by admin', [
                'midwife_id' => $midwife->getId(),
                'midwife_email' => $midwife->getUser()->getEmail(),
                'admin_id' => $adminUser->getId(),
                'admin_email' => $adminUser->getEmail(),
                'validated_at' => $midwife->getVerifiedAt()->format('Y-m-d H:i:s')
            ]);

            // Envoyer une notification à la sage-femme
            $this->notificationService->sendMidwifeValidationNotification($midwife);

            // Sérialiser la réponse
            $data = $this->serializer->normalize($midwife, 'json', [
                'groups' => ['midwife:read', 'midwife:detail']
            ]);

            return $this->json([
                'success' => true,
                'message' => 'Sage-femme validée avec succès',
                'data' => $data
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error validating midwife', [
                'midwife_id' => $id,
                'error' => $e->getMessage(),
                'admin_id' => $this->getUser()->getId()
            ]);

            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la validation: ' . $e->getMessage()
            ], 500);
        }
    }

    public function reject(int $id, Request $request): JsonResponse
    {
        $midwife = $this->clinicianRepository->find($id);

        if (!$midwife) {
            return $this->json([
                'success' => false,
                'error' => 'Sage-femme non trouvée'
            ], 404);
        }

        if ($midwife->isVerified()) {
            return $this->json([
                'success' => false,
                'error' => 'Impossible de rejeter une sage-femme déjà validée'
            ], 400);
        }

        // Récupérer la raison du rejet depuis le body de la requête
        $data = json_decode($request->getContent(), true);
        $rejectionReason = $data['reason'] ?? null;

        if (!$rejectionReason) {
            return $this->json([
                'success' => false,
                'error' => 'Une raison de rejet est requise'
            ], 400);
        }

        if (strlen($rejectionReason) < 10) {
            return $this->json([
                'success' => false,
                'error' => 'La raison de rejet doit contenir au moins 10 caractères'
            ], 400);
        }

        try {
            // Rejet de la sage-femme
            $adminUser = $this->getUser();
            $midwife->reject($rejectionReason);

            // Désactivation du compte utilisateur
            $midwife->getUser()->setIsActive(false);

            $this->entityManager->persist($midwife);
            $this->entityManager->flush();

            // Log de l'action
            $this->logger->info('Midwife rejected by admin', [
                'midwife_id' => $midwife->getId(),
                'midwife_email' => $midwife->getUser()->getEmail(),
                'admin_id' => $adminUser->getId(),
                'admin_email' => $adminUser->getEmail(),
                'rejection_reason' => $rejectionReason,
                'rejected_at' => $midwife->getUpdatedAt()->format('Y-m-d H:i:s')
            ]);

            // Envoyer une notification à la sage-femme
            $this->notificationService->sendMidwifeRejectionNotification($midwife, $rejectionReason);

            // Sérialiser la réponse
            $data = $this->serializer->normalize($midwife, 'json', [
                'groups' => ['midwife:read', 'midwife:detail']
            ]);

            return $this->json([
                'success' => true,
                'message' => 'Sage-femme rejetée avec succès',
                'data' => $data
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Error rejecting midwife', [
                'midwife_id' => $id,
                'error' => $e->getMessage(),
                'admin_id' => $this->getUser()->getId()
            ]);

            return $this->json([
                'success' => false,
                'error' => 'Erreur lors du rejet: ' . $e->getMessage()
            ], 500);
        }
    }


}
