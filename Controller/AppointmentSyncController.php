<?php

namespace App\Controller;

use App\Entity\Appointment;
use App\Repository\AppointmentRepository;
use App\Service\GoogleCalendarService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/appointments', name: 'api_appointments_')]
class AppointmentSyncController extends AbstractController
{
    public function __construct(
        private GoogleCalendarService $googleCalendarService,
        private EntityManagerInterface $entityManager,
        private AppointmentRepository $appointmentRepository,
        private ValidatorInterface $validator
    ) {}

    #[Route('/bulk-sync-google-calendar', name: 'bulk_sync_google_calendar', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function bulkSyncToGoogleCalendar(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        // Validation des données d'entrée
        $constraint = new Assert\Collection([
            'appointment_ids' => new Assert\Required([
                new Assert\Type('array'),
                new Assert\Count(min: 1, max: 50), // Limite à 50 rendez-vous max
                new Assert\All([
                    new Assert\Type('integer'),
                    new Assert\Positive()
                ])
            ])
        ]);

        $violations = $this->validator->validate($data, $constraint);
        if (count($violations) > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[] = $violation->getMessage();
            }
            return new JsonResponse(['errors' => $errors], Response::HTTP_BAD_REQUEST);
        }

        $appointmentIds = array_unique($data['appointment_ids']); // Supprimer les doublons
        $user = $this->getUser();

        $results = [
            'total' => count($appointmentIds),
            'success' => 0,
            'failed' => 0,
            'details' => []
        ];

        foreach ($appointmentIds as $appointmentId) {
            try {
                $appointment = $this->appointmentRepository->find($appointmentId);

                if (!$appointment) {
                    $results['failed']++;
                    $results['details'][] = [
                        'id' => $appointmentId,
                        'status' => 'error',
                        'message' => 'Rendez-vous non trouvé'
                    ];
                    continue;
                }

                // Vérifier les permissions
                $provider = $appointment->getProvider();
                if ($user !== $provider && $user !== $appointment->getPatient() && !$this->isGranted('ROLE_ADMIN')) {
                    $results['failed']++;
                    $results['details'][] = [
                        'id' => $appointmentId,
                        'status' => 'error',
                        'message' => 'Accès refusé pour ce rendez-vous'
                    ];
                    continue;
                }

                // Vérifier que Google Calendar est activé pour le provider
                if (!$provider->isGoogleCalendarEnabled() || !$provider->getGoogleAccessToken()) {
                    $results['failed']++;
                    $results['details'][] = [
                        'id' => $appointmentId,
                        'status' => 'error',
                        'message' => 'Google Calendar non configuré pour ce praticien'
                    ];
                    continue;
                }

                // Synchroniser le rendez-vous
                $syncResult = $this->syncSingleAppointment($appointment);

                if ($syncResult['success']) {
                    $results['success']++;
                    $results['details'][] = [
                        'id' => $appointmentId,
                        'status' => 'success',
                        'message' => $syncResult['message'],
                        'google_event_id' => $syncResult['google_event_id'] ?? null
                    ];
                } else {
                    $results['failed']++;
                    $results['details'][] = [
                        'id' => $appointmentId,
                        'status' => 'error',
                        'message' => $syncResult['message']
                    ];
                }

            } catch (\Exception $e) {
                $results['failed']++;
                $results['details'][] = [
                    'id' => $appointmentId,
                    'status' => 'error',
                    'message' => 'Erreur inattendue: ' . $e->getMessage()
                ];
            }
        }

        // Sauvegarder toutes les modifications en une fois
        $this->entityManager->flush();

        return new JsonResponse([
            'message' => "Synchronisation terminée: {$results['success']} succès, {$results['failed']} échecs",
            'results' => $results
        ]);
    }

    private function syncSingleAppointment(Appointment $appointment): array
    {
        $provider = $appointment->getProvider();

        try {
            if ($appointment->getGoogleEventId()) {
                // Mettre à jour l'événement existant
                $success = $this->googleCalendarService->updateCalendarEvent(
                    $appointment->getGoogleEventId(),
                    $appointment,
                    $provider->getGoogleAccessToken()
                );

                if ($success) {
                    return [
                        'success' => true,
                        'message' => 'Événement Google Calendar mis à jour',
                        'google_event_id' => $appointment->getGoogleEventId()
                    ];
                } else {
                    // Supprimer la référence si la mise à jour échoue et réessayer de créer
                    $appointment->setGoogleEventId(null);

                    $googleEventId = $this->googleCalendarService->createCalendarEvent(
                        $appointment,
                        $provider->getGoogleAccessToken()
                    );

                    if ($googleEventId) {
                        $appointment->setGoogleEventId($googleEventId);
                        return [
                            'success' => true,
                            'message' => 'Événement recréé dans Google Calendar',
                            'google_event_id' => $googleEventId
                        ];
                    } else {
                        return [
                            'success' => false,
                            'message' => 'Échec de la mise à jour et de la recréation'
                        ];
                    }
                }
            } else {
                // Créer un nouvel événement
                $googleEventId = $this->googleCalendarService->createCalendarEvent(
                    $appointment,
                    $provider->getGoogleAccessToken()
                );

                if ($googleEventId) {
                    $appointment->setGoogleEventId($googleEventId);
                    return [
                        'success' => true,
                        'message' => 'Événement créé dans Google Calendar',
                        'google_event_id' => $googleEventId
                    ];
                } else {
                    return [
                        'success' => false,
                        'message' => 'Échec de la création de l\'événement'
                    ];
                }
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => 'Erreur lors de la synchronisation: ' . $e->getMessage()
            ];
        }
    }
}
