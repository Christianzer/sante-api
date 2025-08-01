<?php

namespace App\Service;

use App\Entity\Clinician;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

class NotificationService
{
    public function __construct(
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        private string $fromEmail = 'noreply@nalacare.com',
        private string $fromName = 'NalaCare',

    ) {
    }

    public function sendMidwifeValidationNotification(Clinician $clinician): void
    {
        try {
            $email = (new TemplatedEmail())
                ->from(new Address($this->fromEmail, $this->fromName))
                ->to($clinician->getUser()->getEmail())
                ->subject('Validation de votre compte NalaCare')
                ->htmlTemplate('emails/midwife_validation.html.twig')
                ->context([
                    'midwife' => $clinician,
                    'user' => $clinician->getUser()
                ]);

            $this->mailer->send($email);

            $this->logger->info('Validation email sent to midwife', [
                'midwife_id' => $clinician->getId(),
                'email' => $clinician->getUser()->getEmail()
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to send validation email to midwife', [
                'midwife_id' => $clinician->getId(),
                'email' => $clinician->getUser()->getEmail(),
                'error' => $e->getMessage()
            ]);
        }
    }

    public function sendMidwifeRejectionNotification(Clinician $clinician, string $reason): void
    {
        try {
            $email = (new TemplatedEmail())
                ->from(new Address($this->fromEmail, $this->fromName))
                ->to($clinician->getUser()->getEmail())
                ->subject('Mise à jour de votre candidature NalaCare')
                ->htmlTemplate('emails/midwife_rejection.html.twig')
                ->context([
                    'midwife' => $clinician,
                    'user' => $clinician->getUser(),
                    'rejectionReason' => $reason
                ]);

            $this->mailer->send($email);

            $this->logger->info('Rejection email sent to midwife', [
                'midwife_id' => $clinician->getId(),
                'email' => $clinician->getUser()->getEmail()
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to send rejection email to midwife', [
                'midwife_id' => $clinician->getId(),
                'email' => $clinician->getUser()->getEmail(),
                'error' => $e->getMessage()
            ]);
        }
    }
}
