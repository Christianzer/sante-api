<?php

namespace App\Service;

use App\Entity\Patient;
use App\Entity\User;
use App\Entity\Appointment;
use App\Entity\Subscription;
use App\DTO\Subscription\CancelSubscriptionDTO;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;
use Twig\Environment;
use DateTime;

class EmailService
{
    public function __construct(
        private MailerInterface $mailer,
        private Environment $twig,
        private string $fromEmail = 'noreply@nalacare.com',
        private string $fromName = 'NalaCare',
        private string $adminEmail = 'admin@nalacare.com'
    ) {}

    /**
     * Envoyer un email de confirmation d'inscription patient
     */
    public function sendPatientRegistrationConfirmation(User $patient, string $confirmationToken): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($patient->getEmail())
            ->subject('Confirmez votre inscription - NalaCare')
            ->html($this->twig->render('emails/patient_registration_confirmation.html.twig', [
                'patient' => $patient,
                'confirmationToken' => $confirmationToken,
                'confirmationUrl' => $this->buildConfirmationUrl($confirmationToken, $patient->getEmail()),
                'user_email' => $patient->getEmail()
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer un email de confirmation d'inscription professionnel de santé
     */
    public function sendHealthcareProviderRegistrationConfirmation(User $midwife, array $documents = []): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($midwife->getEmail())
            ->subject('Votre inscription professionnelle est en cours de vérification - NalaCare')
            ->html($this->twig->render('emails/healthcare_provider_registration_confirmation.html.twig', [
                'midwife' => $midwife,
                'documents' => $documents,
                'estimatedVerificationTime' => '24-48 heures'
            ]));

        $this->mailer->send($email);
    }

    /**
     * Notifier l'admin d'une nouvelle inscription
     */
    public function sendAdminNewRegistrationNotification(User $user): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($this->adminEmail)
            ->subject('[Admin] Nouvelle inscription - ' . $user->getUserType())
            ->html($this->twig->render('emails/admin_new_registration.html.twig', [
                'user' => $user,
                'userType' => $user->getUserType(),
                'registrationDate' => new \DateTime()
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer un email de réinitialisation de mot de passe
     */
    public function sendPasswordResetEmail(User $user, string $resetToken, $requestData): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($user->getEmail())
            ->subject('Réinitialisation de votre mot de passe - NalaCare')
            ->html($this->twig->render('emails/password_reset.html.twig', [
                'user' => $user,
                'resetToken' => $resetToken,
                'resetUrl' => $this->buildPasswordResetUrl($resetToken),
                'expiresAt' => (new \DateTime('+1 hour'))->format('H:i'),
                'language' => $requestData->language ?? 'fr'
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer un email de bienvenue
     */
    public function sendWelcomeEmail(User $user, string $language = 'fr'): void
    {
        $template = match($user->getUserType()) {
            'patient' => 'emails/welcome_patient.html.twig',
            'midwife' => 'emails/welcome_midwife.html.twig',
            default => 'emails/welcome_generic.html.twig'
        };

        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($user->getEmail())
            ->subject('Bienvenue sur NalaCare !')
            ->html($this->twig->render($template, [
                'user' => $user,
                'language' => $language
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer un guide de bienvenue pour les patients
     */
    public function sendPatientWelcomeGuide(User $patient): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($patient->getEmail())
            ->subject('Votre guide pour bien commencer - NalaCare')
            ->html($this->twig->render('emails/patient_welcome_guide.html.twig', [
                'patient' => $patient,
                'patientProfile' => $patient->getPatient()
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer un guide de bienvenue pour les sage-femmes
     */
    public function sendMidwifeWelcomeGuide(User $midwife): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($midwife->getEmail())
            ->subject('Votre guide professionnel - NalaCare')
            ->html($this->twig->render('emails/midwife_welcome_guide.html.twig', [
                'midwife' => $midwife,
                'specialties' => $midwife->getSpecialties() ?? []
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer un email de vérification en attente
     */
    public function sendMidwifeVerificationPendingEmail(User $midwife): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($midwife->getEmail())
            ->subject('Votre profil est en cours de vérification - NalaCare')
            ->html($this->twig->render('emails/midwife_verification_pending.html.twig', [
                'midwife' => $midwife,
                'estimatedTime' => '24-48 heures'
            ]));

        $this->mailer->send($email);
    }

    /**
     * S'inscrire à la newsletter
     */
    public function subscribeToNewsletter(string $email, string $language = 'fr'): void
    {
        // Ici vous pourriez intégrer avec un service de newsletter (Mailchimp, Sendinblue, etc.)
        $welcomeEmail = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($email)
            ->subject('Merci pour votre inscription à notre newsletter !')
            ->html($this->twig->render('emails/newsletter_welcome.html.twig', [
                'email' => $email,
                'language' => $language
            ]));

        $this->mailer->send($welcomeEmail);
    }

    /**
     * Envoyer une confirmation d'abonnement
     */
    public function sendSubscriptionConfirmation(Subscription $subscription): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($subscription->getClinician()->getUser()->getEmail())
            ->subject('Confirmation de votre abonnement - NalaCare')
            ->html($this->twig->render('emails/subscription_confirmation.html.twig', [
                'subscription' => $subscription,
                'plan' => $subscription->getPlanType(),
                'provider' => $subscription->getClinician()->getUser(),
                'amount' => $subscription->getAmount()
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer une notification de début d'essai gratuit
     */
    public function sendTrialStartedNotification(Subscription $subscription): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($subscription->getClinician()->getUser()->getEmail())
            ->subject('Votre période d\'essai gratuit a commencé - NalaCare')
            ->html($this->twig->render('emails/trial_started.html.twig', [
                'subscription' => $subscription,
                'plan' => $subscription->getPlanType(),
                'provider' => $subscription->getClinician()->getUser(),
                'trialEndDate' => $subscription->getTrialEndDate()
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer une confirmation d'annulation d'abonnement
     */
    public function sendCancellationConfirmation(Subscription $subscription, CancelSubscriptionDTO $data): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($subscription->getClinician()->getUser()->getEmail())
            ->subject('Confirmation d\'annulation de votre abonnement - NalaCare')
            ->html($this->twig->render('emails/cancellation_confirmation.html.twig', [
                'subscription' => $subscription,
                'provider' => $subscription->getClinician()->getUser(),
                'cancellationData' => $data,
                'cancellationReason' => $data->getCancellationReasonLabel(),
                'endDate' => $subscription->getEndDate()
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer les commentaires d'annulation à l'équipe admin
     */
    public function sendCancellationFeedbackToAdmin(Subscription $subscription, CancelSubscriptionDTO $data): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($this->adminEmail)
            ->subject('[Admin] Annulation d\'abonnement - Feedback utilisateur')
            ->html($this->twig->render('emails/admin_cancellation_feedback.html.twig', [
                'subscription' => $subscription,
                'provider' => $subscription->getClinician()->getUser(),
                'cancellationData' => $data,
                'feedback' => $data->feedback,
                'cancellationReason' => $data->cancellationReason
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer une alerte pour une satisfaction faible
     */
    public function sendLowSatisfactionAlert(Subscription $subscription, CancelSubscriptionDTO $data): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($this->adminEmail)
            ->subject('[URGENT] Satisfaction faible - Annulation d\'abonnement')
            ->html($this->twig->render('emails/admin_low_satisfaction_alert.html.twig', [
                'subscription' => $subscription,
                'provider' => $subscription->getClinician()->getUser(),
                'feedback' => $data->feedback,
                'cancellationReason' => $data->getCancellationReasonLabel()
            ]));

        $this->mailer->send($email);
    }

    /**
     * Construire l'URL de confirmation
     */
    private function buildConfirmationUrl(string $token, string $email): string
    {
        return "https://app.nalacare.com/confirm-account?token=" . urlencode($token) . "&email=" . urlencode($email);
    }

    /**
     * Construire l'URL de réinitialisation de mot de passe
     */
    private function buildPasswordResetUrl(string $token): string
    {
        return "https://app.nalacare.com/reset-password?token=" . urlencode($token);
    }

    /**
     * Envoyer un email de notification générique
     */
    public function sendNotification(string $to, string $subject, string $template, array $data = []): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($to)
            ->subject($subject)
            ->html($this->twig->render($template, $data));

        $this->mailer->send($email);
    }

    // Méthodes existantes pour rétrocompatibilité
    public function sendMidwifeRegistrationConfirmation(User $midwife): void
    {
        $this->sendHealthcareProviderRegistrationConfirmation($midwife);
    }

    public function sendMidwifeVerificationApproved(User $midwife, ?string $adminNotes = null): void
    {
        $this->sendMidwifeWelcomeGuide($midwife);
    }

    public function sendHealthcareProviderVerificationApproved(User $provider, ?string $adminNotes = null): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($provider->getEmail())
            ->subject('Votre profil professionnel a été approuvé - NalaCare')
            ->html($this->twig->render('emails/healthcare_provider_verification_approved.html.twig', [
                'provider' => $provider,
                'adminNotes' => $adminNotes,
                'approvalDate' => new \DateTime()
            ]));

        $this->mailer->send($email);
    }

    public function sendHealthcareProviderVerificationRejected(User $provider, string $adminNotes): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($provider->getEmail())
            ->subject('Vérification nécessaire pour votre profil - NalaCare')
            ->html($this->twig->render('emails/healthcare_provider_verification_rejected.html.twig', [
                'provider' => $provider,
                'adminNotes' => $adminNotes,
                'rejectionDate' => new \DateTime()
            ]));

        $this->mailer->send($email);
    }

    public function sendMidwifeVerificationRejected(User $midwife, string $adminNotes): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($midwife->getEmail())
            ->subject('Vérification nécessaire - NalaCare')
            ->html($this->twig->render('emails/midwife_verification_rejected.html.twig', [
                'midwife' => $midwife,
                'adminNotes' => $adminNotes
            ]));

        $this->mailer->send($email);
    }

    public function sendAdminNewVerificationRequest(User $midwife): void
    {
        $this->sendAdminNewRegistrationNotification($midwife);
    }

    /**
     * Envoyer une notification de demande de rendez-vous au provider
     */
    public function sendAppointmentRequestNotification(User $provider, Appointment $appointment): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($provider->getEmail())
            ->subject('Nouvelle demande de rendez-vous - NalaCare')
            ->html($this->twig->render('emails/appointment_request_notification.html.twig', [
                'provider' => $provider,
                'appointment' => $appointment,
                'patient' => $appointment->getPatient(),
                'appointmentDate' => $appointment->getAppointmentDate(),
                'duration' => $appointment->getDuration(),
                'notes' => $appointment->getNotes()
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer une confirmation de demande de rendez-vous au patient
     */
    public function sendAppointmentConfirmationToPatient(Patient $patient, Appointment $appointment): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($patient->getUser()->getEmail())
            ->subject('Confirmation de votre demande de rendez-vous - NalaCare')
            ->html($this->twig->render('emails/appointment_confirmation_patient.html.twig', [
                'patient' => $patient,
                'appointment' => $appointment,
                'provider' => $appointment->getProvider(),
                'appointmentDate' => $appointment->getAppointmentDate(),
                'duration' => $appointment->getDuration(),
                'status' => $appointment->getStatus()
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer une notification d'acceptation de rendez-vous au patient
     */
    public function sendAppointmentAcceptedNotification(User $patient, Appointment $appointment): void
    {
        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($patient->getEmail())
            ->subject('Votre rendez-vous a été confirmé - NalaCare')
            ->html($this->twig->render('emails/appointment_accepted.html.twig', [
                'patient' => $patient,
                'appointment' => $appointment,
                'provider' => $appointment->getProvider(),
                'appointmentDate' => $appointment->getAppointmentDate(),
                'duration' => $appointment->getDuration()
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer une notification d'annulation de rendez-vous
     */
    public function sendAppointmentCancelledNotification(User $recipient, Appointment $appointment, string $reason = null): void
    {
        $isPatient = $recipient->getId() === $appointment->getPatient()->getId();
        $subject = $isPatient ?
            'Votre rendez-vous a été annulé - NalaCare' :
            'Un rendez-vous a été annulé - NalaCare';

        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($recipient->getEmail())
            ->subject($subject)
            ->html($this->twig->render('emails/appointment_cancelled.html.twig', [
                'recipient' => $recipient,
                'appointment' => $appointment,
                'patient' => $appointment->getPatient(),
                'provider' => $appointment->getProvider(),
                'appointmentDate' => $appointment->getAppointmentDate(),
                'reason' => $reason,
                'isPatient' => $isPatient
            ]));

        $this->mailer->send($email);
    }

    /**
     * Envoyer un rappel de rendez-vous
     */
    public function sendAppointmentReminder(User $recipient, Appointment $appointment): void
    {
        $isPatient = $recipient->getId() === $appointment->getPatient()->getId();

        $email = (new Email())
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($recipient->getEmail())
            ->subject('Rappel: Rendez-vous demain - NalaCare')
            ->html($this->twig->render('emails/appointment_reminder.html.twig', [
                'recipient' => $recipient,
                'appointment' => $appointment,
                'patient' => $appointment->getPatient(),
                'provider' => $appointment->getProvider(),
                'appointmentDate' => $appointment->getAppointmentDate(),
                'duration' => $appointment->getDuration(),
                'isPatient' => $isPatient
            ]));

        $this->mailer->send($email);
    }
}
