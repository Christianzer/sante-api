<?php

namespace App\State\Appointments;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Appointment;
use App\Entity\User;
use App\Service\EmailService;
use App\Service\GoogleCalendarService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class UpdateAppointmentProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Security $security,
        private GoogleCalendarService $googleCalendarService,
        private EmailService $emailService
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Appointment
    {
        if (!$data instanceof Appointment) {
            throw new BadRequestHttpException('Données invalides pour la mise à jour du rendez-vous');
        }

        $currentUser = $this->security->getUser();
        if (!$currentUser instanceof User) {
            throw new AccessDeniedHttpException('Authentification requise');
        }

        // Récupérer l'entité originale pour comparer les changements
        $originalAppointment = $this->entityManager->getRepository(Appointment::class)
            ->find($data->getId());

        if (!$originalAppointment) {
            throw new BadRequestHttpException('Rendez-vous introuvable');
        }

        $previousStatus = $originalAppointment->getStatus();
        $newStatus = $data->getStatus();

        // Vérifier les permissions
        $this->validateUpdatePermissions($data, $currentUser);

        // Vérifier les transitions de statut autorisées
        $this->validateStatusTransition($previousStatus, $newStatus, $currentUser);

        // Mettre à jour les timestamps
        $data->setUpdatedAt(new \DateTime());

        // Persister les changements
        $this->entityManager->flush();

        // Mettre à jour l'événement Google Calendar si nécessaire
        $provider = $data->getProvider();
        if ($provider && $provider->isGoogleCalendarEnabled() && $provider->getGoogleAccessToken()) {

            if ($data->getGoogleEventId()) {
                // Mettre à jour l'événement existant
                $success = $this->googleCalendarService->updateCalendarEvent(
                    $data->getGoogleEventId(),
                    $data,
                    $provider->getGoogleAccessToken()
                );

                // Si la mise à jour échoue, supprimer la référence
                if (!$success) {
                    $data->setGoogleEventId(null);
                    $this->entityManager->persist($data);
                    $this->entityManager->flush();
                }
            } else {
                // Créer un nouvel événement si pas encore synchronisé
                $googleEventId = $this->googleCalendarService->createCalendarEvent(
                    $data,
                    $provider->getGoogleAccessToken()
                );

                if ($googleEventId) {
                    $data->setGoogleEventId($googleEventId);
                    $this->entityManager->persist($data);
                    $this->entityManager->flush();
                }
            }
        }


        // Envoyer les notifications appropriées selon le changement de statut
        $this->handleStatusChangeNotifications($data, $previousStatus, $newStatus);


        return $data;
    }

    private function validateUpdatePermissions(Appointment $appointment, User $currentUser): void
    {
        $isPatient = $appointment->getPatient()->getId() === $currentUser->getId();
        $isProvider = $appointment->getProvider()->getId() === $currentUser->getId();
        $isAdmin = $this->security->isGranted('ROLE_ADMIN');

        if (!$isPatient && !$isProvider && !$isAdmin) {
            throw new AccessDeniedHttpException('Vous n\'avez pas l\'autorisation de modifier ce rendez-vous');
        }
    }

    private function validateStatusTransition(string $previousStatus, string $newStatus, User $currentUser): void
    {
        // Définir les transitions autorisées selon le rôle
        $allowedTransitions = [
            'ROLE_PATIENT' => [
                'scheduled' => ['cancelled'],  // Patient peut annuler
                'confirmed' => ['cancelled'],  // Patient peut annuler même confirmé
                'cancelled' => [],             // Pas de retour en arrière
                'completed' => [],             // Pas de modification
                'no_show' => []               // Pas de modification
            ],
            'ROLE_PROVIDER' => [
                'scheduled' => ['confirmed', 'cancelled'], // Provider peut confirmer ou refuser
                'confirmed' => ['cancelled', 'completed', 'no_show'], // Provider peut gérer l'après
                'cancelled' => [],             // Pas de retour en arrière
                'completed' => [],             // Status final
                'no_show' => []               // Status final
            ],
            'ROLE_ADMIN' => [
                'scheduled' => ['confirmed', 'cancelled', 'completed', 'no_show'],
                'confirmed' => ['cancelled', 'completed', 'no_show'],
                'cancelled' => ['scheduled', 'confirmed'], // Admin peut réactiver
                'completed' => ['cancelled'],   // Admin peut corriger
                'no_show' => ['completed', 'cancelled'] // Admin peut corriger
            ]
        ];

        // Récupérer le rôle principal de l'utilisateur
        $userRole = $this->security->isGranted('ROLE_ADMIN') ? 'ROLE_ADMIN' :
                   ($this->security->isGranted('ROLE_PROVIDER') ? 'ROLE_PROVIDER' : 'ROLE_PATIENT');

        $allowed = $allowedTransitions[$userRole][$previousStatus] ?? [];

        if (!in_array($newStatus, $allowed)) {
            throw new BadRequestHttpException(
                sprintf(
                    'Transition de statut non autorisée: de "%s" vers "%s" pour le rôle %s',
                    $previousStatus,
                    $newStatus,
                    $userRole
                )
            );
        }
    }

    private function handleStatusChangeNotifications(Appointment $appointment, string $previousStatus, string $newStatus): void
    {
        // Ne rien faire si le statut n'a pas changé
        if ($previousStatus === $newStatus) {
            return;
        }

        try {
            switch ($newStatus) {
                case 'confirmed':
                    // Provider a accepté → notifier le patient
                    $this->emailService->sendAppointmentAcceptedNotification(
                        $appointment->getPatient()->getUser(),
                        $appointment
                    );
                    break;

                case 'cancelled':
                    // Quelqu'un a annulé → notifier l'autre partie
                    $currentUser = $this->security->getUser();
                    $isPatientCancelling = $appointment->getPatient()->getId() === $currentUser->getId();

                    if ($isPatientCancelling) {
                        // Patient annule → notifier le provider
                        $this->emailService->sendAppointmentCancelledNotification(
                            $appointment->getProvider(),
                            $appointment,
                            'Annulation par le patient'
                        );
                    } else {
                        // Provider/Admin annule → notifier le patient
                        $this->emailService->sendAppointmentCancelledNotification(
                            $appointment->getPatient()->getUser(),
                            $appointment,
                            'Annulation par le prestataire'
                        );
                    }
                    break;

                case 'completed':
                    // RDV terminé → pas de notification automatique pour le moment
                    break;

                case 'no_show':
                    // Patient ne s'est pas présenté → pas de notification automatique
                    break;
            }
        } catch (\Exception $e) {
            // Log l'erreur mais ne fait pas échouer la mise à jour
            error_log('Erreur envoi email notification: ' . $e->getMessage());
        }
    }
}
