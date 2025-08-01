<?php

namespace App\State\Calendar;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\DTO\TimeSlotManagementDTO;
use App\Entity\User;
use App\Entity\TimeSlot;
use App\Repository\TimeSlotRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class TimeSlotManagementProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TimeSlotRepository $timeSlotRepository,
        private Security $security
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): array
    {
        if (!$data instanceof TimeSlotManagementDTO) {
            throw new BadRequestHttpException('Données de gestion de créneaux invalides');
        }

        $user = $this->security->getUser();
        if (!$user instanceof User || !in_array('ROLE_PROVIDER', $user->getRoles())) {
            throw new AccessDeniedHttpException('Seuls les prestataires de soins peuvent gérer leurs créneaux');
        }

        return match($data->action) {
            'create' => $this->createTimeSlot($data, $user),
            'update' => $this->updateTimeSlot($data, $user),
            'mark_unavailable' => $this->markAsUnavailable($data, $user),
            'mark_available' => $this->markAsAvailable($data, $user),
            'delete' => $this->deleteTimeSlot($data, $user),
            'bulk_create' => $this->bulkCreateTimeSlots($data, $user),
            default => throw new BadRequestHttpException('Action non reconnue: ' . $data->action)
        };
    }

    private function createTimeSlot(TimeSlotManagementDTO $data, User $user): array
    {
        if (!$data->date || !$data->startTime || !$data->endTime) {
            throw new BadRequestHttpException('Date, heure de début et heure de fin sont requises');
        }

        $date = $data->getDateObject();
        $startTime = $data->getStartTimeObject();
        $endTime = $data->getEndTimeObject();

        if (!$date || !$startTime || !$endTime) {
            throw new BadRequestHttpException('Format de date/heure invalide');
        }

        $startDateTime = new \DateTime($data->date . ' ' . $data->startTime);
        $endDateTime = new \DateTime($data->date . ' ' . $data->endTime);

        if ($startDateTime >= $endDateTime) {
            throw new BadRequestHttpException('L\'heure de début doit être antérieure à l\'heure de fin');
        }

        if ($startDateTime < new \DateTime()) {
            throw new BadRequestHttpException('Impossible de créer un créneau dans le passé');
        }

        // Vérifier les conflits
        if (!$data->ignoreConflicts) {
            $conflicts = $this->timeSlotRepository->findConflictingSlots(
                $user, 
                $startDateTime, 
                $endDateTime
            );
            
            if (!empty($conflicts)) {
                throw new BadRequestHttpException('Ce créneau entre en conflit avec un créneau existant');
            }
        }

        $timeSlot = new TimeSlot();
        $timeSlot->setProvider($user);
        $timeSlot->setDate($date);
        $timeSlot->setStartTime($startDateTime);
        $timeSlot->setEndTime($endDateTime);
        $timeSlot->setDuration($data->duration ?? 30);
        $timeSlot->setAppointmentType($data->appointmentType ?? 'consultation');
        $timeSlot->setPrice($data->price);
        $timeSlot->setNotes($data->notes);
        $timeSlot->setAllowOnlineBooking($data->allowOnlineBooking);
        $timeSlot->setMaxBookings($data->maxBookings);
        $timeSlot->setStatus('available');

        $this->entityManager->persist($timeSlot);
        $this->entityManager->flush();

        return [
            'message' => 'Créneau créé avec succès',
            'timeslot' => $this->formatTimeSlotData($timeSlot)
        ];
    }

    private function updateTimeSlot(TimeSlotManagementDTO $data, User $user): array
    {
        $timeSlot = $this->getTimeSlotForUser($data->timeSlotId, $user);

        if ($data->date) {
            $date = $data->getDateObject();
            if ($date) {
                $timeSlot->setDate($date);
            }
        }

        if ($data->startTime && $data->endTime) {
            $startDateTime = new \DateTime(
                ($data->date ?? $timeSlot->getDate()->format('Y-m-d')) . ' ' . $data->startTime
            );
            $endDateTime = new \DateTime(
                ($data->date ?? $timeSlot->getDate()->format('Y-m-d')) . ' ' . $data->endTime
            );

            if ($startDateTime >= $endDateTime) {
                throw new BadRequestHttpException('L\'heure de début doit être antérieure à l\'heure de fin');
            }

            $timeSlot->setStartTime($startDateTime);
            $timeSlot->setEndTime($endDateTime);
        }

        if ($data->duration !== null) {
            $timeSlot->setDuration($data->duration);
        }

        if ($data->appointmentType !== null) {
            $timeSlot->setAppointmentType($data->appointmentType);
        }

        if ($data->price !== null) {
            $timeSlot->setPrice($data->price);
        }

        if ($data->notes !== null) {
            $timeSlot->setNotes($data->notes);
        }

        $timeSlot->setAllowOnlineBooking($data->allowOnlineBooking);
        $timeSlot->setMaxBookings($data->maxBookings);

        $this->entityManager->flush();

        return [
            'message' => 'Créneau mis à jour avec succès',
            'timeslot' => $this->formatTimeSlotData($timeSlot)
        ];
    }

    private function markAsUnavailable(TimeSlotManagementDTO $data, User $user): array
    {
        $timeSlot = $this->getTimeSlotForUser($data->timeSlotId, $user);

        if ($timeSlot->getStatus() === 'booked') {
            throw new BadRequestHttpException('Impossible de marquer comme indisponible un créneau déjà réservé');
        }

        $timeSlot->setStatus('unavailable');
        $timeSlot->setUnavailabilityReason($data->unavailabilityReason);

        $this->entityManager->flush();

        return [
            'message' => 'Créneau marqué comme indisponible',
            'timeslot' => $this->formatTimeSlotData($timeSlot)
        ];
    }

    private function markAsAvailable(TimeSlotManagementDTO $data, User $user): array
    {
        $timeSlot = $this->getTimeSlotForUser($data->timeSlotId, $user);

        $timeSlot->setStatus('available');
        $timeSlot->setUnavailabilityReason(null);

        $this->entityManager->flush();

        return [
            'message' => 'Créneau marqué comme disponible',
            'timeslot' => $this->formatTimeSlotData($timeSlot)
        ];
    }

    private function deleteTimeSlot(TimeSlotManagementDTO $data, User $user): array
    {
        $timeSlot = $this->getTimeSlotForUser($data->timeSlotId, $user);

        if ($timeSlot->getStatus() === 'booked') {
            throw new BadRequestHttpException('Impossible de supprimer un créneau déjà réservé');
        }

        $this->entityManager->remove($timeSlot);
        $this->entityManager->flush();

        return [
            'message' => 'Créneau supprimé avec succès'
        ];
    }

    private function bulkCreateTimeSlots(TimeSlotManagementDTO $data, User $user): array
    {
        if (!$data->startDate || !$data->endDate || empty($data->daysOfWeek) || empty($data->timeRanges)) {
            throw new BadRequestHttpException('Date de début, date de fin, jours de la semaine et créneaux horaires sont requis pour la création en lot');
        }

        $startDate = $data->getStartDateObject();
        $endDate = $data->getEndDateObject();

        if (!$startDate || !$endDate) {
            throw new BadRequestHttpException('Format de date invalide');
        }

        if ($startDate >= $endDate) {
            throw new BadRequestHttpException('La date de début doit être antérieure à la date de fin');
        }

        $createdSlots = [];
        $currentDate = clone $startDate;

        while ($currentDate <= $endDate) {
            $dayOfWeek = (int) $currentDate->format('N'); // 1=Monday, 7=Sunday

            if (in_array($dayOfWeek, $data->daysOfWeek)) {
                foreach ($data->timeRanges as $timeRange) {
                    if (!isset($timeRange['start']) || !isset($timeRange['end'])) {
                        continue;
                    }

                    $startDateTime = new \DateTime($currentDate->format('Y-m-d') . ' ' . $timeRange['start']);
                    $endDateTime = new \DateTime($currentDate->format('Y-m-d') . ' ' . $timeRange['end']);

                    // Vérifier les conflits si demandé
                    if (!$data->ignoreConflicts) {
                        $conflicts = $this->timeSlotRepository->findConflictingSlots(
                            $user, 
                            $startDateTime, 
                            $endDateTime
                        );
                        
                        if (!empty($conflicts)) {
                            continue; // Ignorer ce créneau en cas de conflit
                        }
                    }

                    $timeSlot = new TimeSlot();
                    $timeSlot->setProvider($user);
                    $timeSlot->setDate($currentDate);
                    $timeSlot->setStartTime($startDateTime);
                    $timeSlot->setEndTime($endDateTime);
                    $timeSlot->setDuration($data->duration ?? 30);
                    $timeSlot->setAppointmentType($data->appointmentType ?? 'consultation');
                    $timeSlot->setPrice($data->price);
                    $timeSlot->setNotes($data->notes);
                    $timeSlot->setAllowOnlineBooking($data->allowOnlineBooking);
                    $timeSlot->setMaxBookings($data->maxBookings);
                    $timeSlot->setStatus('available');

                    $this->entityManager->persist($timeSlot);
                    $createdSlots[] = $timeSlot;
                }
            }

            $currentDate->modify('+1 day');
        }

        $this->entityManager->flush();

        return [
            'message' => count($createdSlots) . ' créneaux créés avec succès',
            'created_count' => count($createdSlots),
            'timeslots' => array_map([$this, 'formatTimeSlotData'], $createdSlots)
        ];
    }

    private function getTimeSlotForUser(int $timeSlotId, User $user): TimeSlot
    {
        $timeSlot = $this->timeSlotRepository->find($timeSlotId);

        if (!$timeSlot) {
            throw new NotFoundHttpException('Créneau non trouvé');
        }

        if ($timeSlot->getProvider()->getId() !== $user->getId()) {
            throw new AccessDeniedHttpException('Vous n\'avez pas accès à ce créneau');
        }

        return $timeSlot;
    }

    private function formatTimeSlotData(TimeSlot $timeSlot): array
    {
        return [
            'id' => $timeSlot->getId(),
            'date' => $timeSlot->getDate()->format('Y-m-d'),
            'start_time' => $timeSlot->getStartTime()->format('H:i'),
            'end_time' => $timeSlot->getEndTime()->format('H:i'),
            'duration' => $timeSlot->getDuration(),
            'appointment_type' => $timeSlot->getAppointmentType(),
            'price' => $timeSlot->getPrice(),
            'notes' => $timeSlot->getNotes(),
            'status' => $timeSlot->getStatus(),
            'allow_online_booking' => $timeSlot->getAllowOnlineBooking(),
            'max_bookings' => $timeSlot->getMaxBookings(),
            'current_bookings' => $timeSlot->getCurrentBookings(),
            'remaining_slots' => $timeSlot->getRemainingSlots(),
            'unavailability_reason' => $timeSlot->getUnavailabilityReason(),
            'created_at' => $timeSlot->getCreatedAt()->format('Y-m-d H:i:s'),
            'updated_at' => $timeSlot->getUpdatedAt()->format('Y-m-d H:i:s')
        ];
    }
}