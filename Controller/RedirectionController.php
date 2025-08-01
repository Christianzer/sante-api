<?php

namespace App\Controller;

use App\Entity\Payment;
use App\Repository\PaymentRepository;
use App\Service\PaymentLinkService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/payments', name: 'api_payment_redirection')]
class RedirectionController extends AbstractController
{

    public function __construct(
        private PaymentLinkService $paymentLinkService,
        private PaymentRepository $paymentRepository,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Page de succès après paiement
     */
    #[Route('/success', name: 'success', methods: ['GET'])]
    public function paymentSuccess(Request $request): Response
    {
        $paymentId = $request->query->get('payment_id');
        $sessionId = $request->query->get('session_id'); // Stripe Checkout session
        $paymentIntentId = $request->query->get('payment_intent'); // Stripe Payment Intent

        $payment = null;
        $subscription = null;
        $clinician = null;

        try {
            // Essayer de trouver le paiement par différents moyens
            if ($paymentId) {
                $payment = $this->paymentRepository->find($paymentId);
            } elseif ($paymentIntentId) {
                $payment = $this->paymentRepository->findByStripePaymentIntentId($paymentIntentId);
            }

            if ($payment) {
                $subscription = $payment->getSubscription();
                $clinician = $subscription?->getClinician();

                // Vérifier et mettre à jour le statut si nécessaire
                if ($payment->getStatus() === Payment::STATUS_PENDING && $paymentIntentId) {
                    $this->paymentLinkService->handlePaymentSuccess($paymentIntentId);
                    $this->entityManager->refresh($payment);
                }

                $this->logger->info('Page de succès de paiement visitée', [
                    'payment_id' => $payment->getId(),
                    'user_agent' => $request->headers->get('User-Agent'),
                    'ip' => $request->getClientIp(),
                ]);
            }

        } catch (\Exception $e) {
            $this->logger->error('Erreur sur la page de succès de paiement', [
                'payment_id' => $paymentId,
                'error' => $e->getMessage(),
            ]);
        }

        return $this->render('payment/success.html.twig', [
            'payment' => $payment,
            'subscription' => $subscription,
            'clinician' => $clinician,
            'payment_id' => $paymentId,
        ]);
    }

    /**
     * Page d'erreur/annulation de paiement
     */
    #[Route('/error', name: 'error', methods: ['GET'])]
    public function paymentError(Request $request): Response
    {
        $paymentId = $request->query->get('payment_id');
        $error = $request->query->get('error');
        $errorDescription = $request->query->get('error_description');

        $payment = null;
        $subscription = null;

        try {
            if ($paymentId) {
                $payment = $this->paymentRepository->find($paymentId);
                $subscription = $payment?->getSubscription();
            }

            $this->logger->warning('Page d\'erreur de paiement visitée', [
                'payment_id' => $paymentId,
                'error' => $error,
                'error_description' => $errorDescription,
                'user_agent' => $request->headers->get('User-Agent'),
                'ip' => $request->getClientIp(),
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur sur la page d\'erreur de paiement', [
                'payment_id' => $paymentId,
                'error' => $e->getMessage(),
            ]);
        }

        return $this->render('payment/error.html.twig', [
            'payment' => $payment,
            'subscription' => $subscription,
            'error' => $error,
            'error_description' => $errorDescription,
            'payment_id' => $paymentId,
        ]);
    }

}

