<?php

namespace App\Service;

use Google\Client;
use Google\Service\Calendar;
use Google\Service\Calendar\Event;
use Google\Service\Calendar\EventDateTime;
use App\Entity\Appointment;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class GoogleCalendarService
{
    private Client $googleClient;

    public function __construct(
        #[Autowire('%env(GOOGLE_CLIENT_ID)%')] private string $clientId,
        #[Autowire('%env(GOOGLE_CLIENT_SECRET)%')] private string $clientSecret,
        #[Autowire('%env(GOOGLE_REDIRECT_URI)%')] private string $redirectUri,
    ) {
        $this->googleClient = new Client();
        $this->googleClient->setClientId($this->clientId);
        $this->googleClient->setClientSecret($this->clientSecret);
        $this->googleClient->setRedirectUri($this->redirectUri);
        $this->googleClient->addScope(Calendar::CALENDAR);
        $this->googleClient->setAccessType('offline');
        $this->googleClient->setPrompt('select_account consent');
    }

    public function getAuthUrl(): string
    {
        return $this->googleClient->createAuthUrl();
    }

    public function authenticate(string $code): array
    {
        $token = $this->googleClient->fetchAccessTokenWithAuthCode($code);
        return $token;
    }

    public function setAccessToken(array $token): void
    {
        $this->googleClient->setAccessToken($token);

        // Refresh token if expired
        if ($this->googleClient->isAccessTokenExpired()) {
            $refreshToken = $this->googleClient->getRefreshToken();
            if ($refreshToken) {
                $this->googleClient->fetchAccessTokenWithRefreshToken($refreshToken);
            }
        }
    }

    public function createCalendarEvent(Appointment $appointment, array $accessToken): ?string
    {
        try {
            $this->setAccessToken($accessToken);
            $calendarService = new Calendar($this->googleClient);

            $event = new Event([
                'summary' => 'Rendez-vous médical - ' . $appointment->getPatient()->getUser()->getFirstName() . ' ' . $appointment->getPatient()->getUser()->getLastName(),
                'description' => $this->buildEventDescription($appointment),
                'start' => new EventDateTime([
                    'dateTime' => $appointment->getAppointmentDate()->format('c'),
                    'timeZone' => 'Europe/Paris',
                ]),
                'end' => new EventDateTime([
                    'dateTime' => $appointment->getAppointmentDate()
                        ->modify('+' . $appointment->getDuration() . ' minutes')
                        ->format('c'),
                    'timeZone' => 'Europe/Paris',
                ]),
                'attendees' => [
                    ['email' => $appointment->getPatient()->getUser()->getEmail()],
                    ['email' => $appointment->getProvider()->getEmail()],
                ],
                'reminders' => [
                    'useDefault' => false,
                    'overrides' => [
                        ['method' => 'email', 'minutes' => 24 * 60], // 24h avant
                        ['method' => 'popup', 'minutes' => 30], // 30min avant
                    ],
                ],
            ]);

            $createdEvent = $calendarService->events->insert('primary', $event);
            return $createdEvent->getId();

        } catch (\Exception $e) {
            // Log l'erreur
            error_log('Erreur création événement Google Calendar: ' . $e->getMessage());
            return null;
        }
    }

    public function updateCalendarEvent(string $eventId, Appointment $appointment, array $accessToken): bool
    {
        try {
            $this->setAccessToken($accessToken);
            $calendarService = new Calendar($this->googleClient);

            $event = $calendarService->events->get('primary', $eventId);

            $event->setSummary('Rendez-vous médical - ' . $appointment->getPatient()->getUser()->getFirstName() . ' ' . $appointment->getPatient()->getUser()->getLastName());
            $event->setDescription($this->buildEventDescription($appointment));

            $start = new EventDateTime([
                'dateTime' => $appointment->getAppointmentDate()->format('c'),
                'timeZone' => 'Europe/Paris',
            ]);
            $event->setStart($start);

            $end = new EventDateTime([
                'dateTime' => $appointment->getAppointmentDate()
                    ->modify('+' . $appointment->getDuration() . ' minutes')
                    ->format('c'),
                'timeZone' => 'Europe/Paris',
            ]);
            $event->setEnd($end);

            $calendarService->events->update('primary', $eventId, $event);
            return true;

        } catch (\Exception $e) {
            error_log('Erreur mise à jour événement Google Calendar: ' . $e->getMessage());
            return false;
        }
    }

    public function deleteCalendarEvent(string $eventId, array $accessToken): bool
    {
        try {
            $this->setAccessToken($accessToken);
            $calendarService = new Calendar($this->googleClient);

            $calendarService->events->delete('primary', $eventId);
            return true;

        } catch (\Exception $e) {
            error_log('Erreur suppression événement Google Calendar: ' . $e->getMessage());
            return false;
        }
    }

    private function buildEventDescription(Appointment $appointment): string
    {
        $description = "Rendez-vous médical\n\n";
        $description .= "Patient: " . $appointment->getPatient()->getUser()->getFirstName() . ' ' . $appointment->getPatient()->getUser()->getLastName() . "\n";
        $description .= "Praticien: " . $appointment->getProvider()->getFirstName() . ' ' . $appointment->getProvider()->getLastName() . "\n";
        $description .= "Durée: " . $appointment->getDuration() . " minutes\n";
        $description .= "Statut: " . $appointment->getStatus() . "\n";

        if ($appointment->getNotes()) {
            $description .= "\nNotes: " . $appointment->getNotes();
        }

        return $description;
    }
}
