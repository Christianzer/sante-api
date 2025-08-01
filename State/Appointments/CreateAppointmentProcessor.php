<?php

namespace App\State\Appointments;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Appointment;
use App\Entity\Patient;
use App\Entity\User;
use App\Service\EmailService;
use App\Service\GoogleCalendarService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

class CreateAppointmentProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Security $security,
        private GoogleCalendarService $googleCalendarService,
        private EmailService $emailService,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Appointment
    {
        if (!$data instanceof Appointment) {
            throw new BadRequestHttpException('Données invalides pour la création de rendez-vous');
        }

        $currentUser = $this->security->getUser();
        if (!$currentUser instanceof Patient) {
            throw new AccessDeniedHttpException('Authentification requise');
        }

        // 1. Auto-assignement du patient connecté
        if ($this->security->isGranted('ROLE_PATIENT')) {
            $data->setPatient($currentUser);
        }

        // 2. Vérifications de sécurité
        $this->validateAppointment($data, $currentUser);

        // 3. Vérifier que le provider est vérifié
        $this->validateProvider($data->getProvider());

        // 4. Détecter les conflits d'horaires
        $this->checkTimeConflicts($data);

        // 5. Vérifier la disponibilité du provider (si des créneaux sont définis)
        $this->checkProviderAvailability($data);

        // 6. Persister le rendez-vous
        $data->setCreatedAt(new \DateTime());
        $data->setUpdatedAt(new \DateTime());

        $this->entityManager->persist($data);
        $this->entityManager->flush();


        // Créer l'événement Google Calendar pour le provider si activé
        $provider = $data->getProvider();

        if ($provider && $provider->isGoogleCalendarEnabled() && $provider->getGoogleAccessToken()) {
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

        // 7. Envoyer les notifications email
        $this->sendNotifications($data);

        return $data;
    }

    private function validateAppointment(Appointment $appointment, Patient $currentUser): void
    {
        // Vérifier que le provider est fourni
        if (!$appointment->getProvider()) {
            throw new BadRequestHttpException('Le provider est obligatoire');
        }

        // Vérifier que le patient est fourni (auto-assigné ou fourni manuellement)
        if (!$appointment->getPatient()) {
            throw new BadRequestHttpException('Le patient est obligatoire');
        }

        // Vérifier que le patient et le provider sont différents
        if ($appointment->getPatient()->getId() === $appointment->getProvider()->getId()) {
            throw new BadRequestHttpException('Un provider ne peut pas prendre rendez-vous avec lui-même');
        }

        // Vérifier que seuls les patients peuvent créer des RDV pour eux-mêmes
        if ($this->security->isGranted('ROLE_PATIENT') &&
            $appointment->getPatient()->getId() !== $currentUser->getId()) {
            throw new AccessDeniedHttpException('Vous ne pouvez créer des rendez-vous que pour vous-même');
        }

        // Vérifier que la date est dans le futur
        if ($appointment->getAppointmentDate() <= new \DateTime()) {
            throw new BadRequestHttpException('La date du rendez-vous doit être dans le futur');
        }

        // Vérifier que la durée est valide
        if (!in_array($appointment->getDuration(), [30, 45, 60])) {
            throw new BadRequestHttpException('La durée doit être de 30, 45 ou 60 minutes');
        }
    }

    private function validateProvider(User $provider): void
    {
        // Vérifier que le provider a le bon rôle
        if (!$provider->getRole() || $provider->getRole()->getName() !== 'ROLE_PROVIDER') {
            throw new BadRequestHttpException('L\'utilisateur sélectionné n\'est pas un prestataire de soins');
        }

        // Vérifier que le provider est actif
        if (!$provider->getIsActive()) {
            throw new BadRequestHttpException('Ce prestataire n\'est pas disponible actuellement');
        }

        // Vérifier que le provider est vérifié
        $clinician = $provider->getClinician();
        if (!$clinician || !$clinician->isVerified()) {
            throw new BadRequestHttpException('Ce prestataire n\'est pas encore vérifié. Seuls les prestataires vérifiés peuvent accepter des rendez-vous.');
        }

        // Vérifier que le provider accepte de nouveaux patients
        if (!$clinician->isAcceptingNewPatients()) {
            throw new BadRequestHttpException('Ce prestataire n\'accepte pas de nouveaux patients actuellement');
        }
    }

    private function checkTimeConflicts(Appointment $newAppointment): void
    {
        $appointmentDate = $newAppointment->getAppointmentDate();
        $duration = $newAppointment->getDuration();

        // Calculer la fin du nouveau rendez-vous
        $endTime = clone $appointmentDate;
        $endTime->add(new \DateInterval('PT' . $duration . 'M'));

        // Chercher les conflits avec les RDV existants du provider
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('a')
           ->from(Appointment::class, 'a')
           ->where('a.provider = :provider')
           ->andWhere('a.status IN (:activeStatuses)')
           ->andWhere('(
               (a.appointmentDate < :endTime AND DATE_ADD(a.appointmentDate, a.duration, \'MINUTE\') > :startTime)
           )')
           ->setParameter('provider', $newAppointment->getProvider())
           ->setParameter('activeStatuses', ['scheduled', 'confirmed'])
           ->setParameter('startTime', $appointmentDate)
           ->setParameter('endTime', $endTime);

        $conflicts = $qb->getQuery()->getResult();

        if (!empty($conflicts)) {
            /** @var Appointment $conflict */
            $conflict = $conflicts[0];
            throw new BadRequestHttpException(
                sprintf(
                    'Ce créneau entre en conflit avec un rendez-vous existant le %s à %s',
                    $conflict->getAppointmentDate()->format('d/m/Y'),
                    $conflict->getAppointmentDate()->format('H:i')
                )
            );
        }
    }

    private function checkProviderAvailability(Appointment $appointment): void
    {
        // Cette méthode pourrait vérifier les créneaux de disponibilité du provider
        // Pour le moment, on fait une vérification basique sur les heures ouvrables

        $appointmentDate = $appointment->getAppointmentDate();
        $hour = (int)$appointmentDate->format('H');
        $dayOfWeek = (int)$appointmentDate->format('N'); // 1 = lundi, 7 = dimanche

        // Vérifier les heures ouvrables (8h-18h)
        if ($hour < 8 || $hour >= 18) {
            throw new BadRequestHttpException('Les rendez-vous ne sont possibles qu\'entre 8h et 18h');
        }

        // Vérifier les jours ouvrables (lundi à vendredi)
        if ($dayOfWeek > 5) {
            throw new BadRequestHttpException('Les rendez-vous ne sont possibles que du lundi au vendredi');
        }
    }

    private function sendNotifications(Appointment $appointment): void
    {
        try {
            // Notification au provider
            $this->emailService->sendAppointmentRequestNotification(
                $appointment->getProvider(),
                $appointment
            );

            // Confirmation au patient
            $this->emailService->sendAppointmentConfirmationToPatient(
                $appointment->getPatient(),
                $appointment
            );
        } catch (\Exception $e) {
            // Log l'erreur mais ne fait pas échouer la création du RDV
            error_log('Erreur envoi email: ' . $e->getMessage());
        }
    }
}
