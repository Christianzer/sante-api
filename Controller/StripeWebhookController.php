<?php

namespace App\Controller;



use App\Entity\Subscription;
use App\Repository\SubscriptionRepository;
use App\Service\PaymentLinkService;
use App\Service\SubscriptionStripeService;
use Doctrine\ORM\EntityManagerInterface;
use Stripe\Event;
use Stripe\Webhook;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface;

#[Route('/webhooks')]
class StripeWebhookController extends AbstractController
{
    public function __construct(
        private SubscriptionRepository                             $subscriptionRepository,
        private SubscriptionStripeService                          $stripeService,
        private PaymentLinkService                                 $paymentLinkService,
        private EntityManagerInterface                             $entityManager,
        //private EventDispatcherInterface                           $eventDispatcher,
        private LoggerInterface                                    $logger,
        #[Autowire('%env(STRIPE_WEBHOOK_SECRET)%')] private string $webhookSecret
    )
    {
    }

    #[Route('/stripe', name: 'api_payments_stripe_webhook', methods: ['POST'])]
    public function handleStripeWebhook(Request $request): Response
    {
        $payload = $request->getContent();
        $sigHeader = $request->headers->get('stripe-signature');

        try {
            // Vérifier la signature du webhook
            $event = Webhook::constructEvent($payload, $sigHeader, $this->webhookSecret);
        } catch (\UnexpectedValueException $e) {
            $this->logger->error('Payload de webhook invalide', ['error' => $e->getMessage()]);
            return new Response('Invalid payload', 400);
        } catch (\Stripe\Exception\SignatureVerificationException $e) {
            $this->logger->error('Signature de webhook invalide', ['error' => $e->getMessage()]);
            return new Response('Invalid signature', 400);
        }

        $this->logger->info('Webhook Stripe reçu', [
            'event_type' => $event->type,
            'event_id' => $event->id,
        ]);

        try {
            switch ($event->type) {
                // Événements d'abonnement
                case 'customer.subscription.created':
                    $this->handleSubscriptionCreated($event);
                    break;

                case 'customer.subscription.updated':
                    $this->handleSubscriptionUpdated($event);
                    break;

                case 'customer.subscription.deleted':
                    $this->handleSubscriptionDeleted($event);
                    break;

                case 'customer.subscription.trial_will_end':
                    $this->handleTrialWillEnd($event);
                    break;

                // Événements de paiement (Payment Links)
                case 'payment_intent.succeeded':
                    $this->handlePaymentIntentSucceeded($event);
                    break;

                case 'payment_intent.payment_failed':
                    $this->handlePaymentIntentFailed($event);
                    break;

                case 'payment_intent.requires_action':
                    $this->handlePaymentIntentRequiresAction($event);
                    break;

                // Événements de facture
                case 'invoice.payment_succeeded':
                    $this->handleInvoicePaymentSucceeded($event);
                    break;

                case 'invoice.payment_failed':
                    $this->handleInvoicePaymentFailed($event);
                    break;

                case 'invoice.payment_action_required':
                    $this->handleInvoicePaymentActionRequired($event);
                    break;

                // Événements de checkout (si utilisé)
                case 'checkout.session.completed':
                    $this->handleCheckoutSessionCompleted($event);
                    break;

                default:
                    $this->logger->info('Type de webhook non géré', ['event_type' => $event->type]);
            }

            return new Response('OK', 200);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors du traitement du webhook', [
                'event_type' => $event->type,
                'event_id' => $event->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return new Response('Error processing webhook', 500);
        }


    }


    /**
     * Gère le succès d'un Payment Intent (Payment Links)
     */
    private function handlePaymentIntentSucceeded(Event $event): void
    {
        $paymentIntent = $event->data->object;
        $paymentIntentId = $paymentIntent->id;

        $this->logger->info('Payment Intent réussi', [
            'paymentIntent'=> $paymentIntent,
            'payment_intent_id' => $paymentIntentId,
            'amount' => $paymentIntent->amount / 100,
            'currency' => $paymentIntent->currency,
        ]);

        // Traiter le paiement via le service
        $payment = $this->paymentLinkService->handlePaymentSuccess($paymentIntentId);

        if ($payment) {
            $this->logger->info('Paiement traité avec succès via Payment Link', [
                'payment_id' => $payment->getId(),
                'subscription_id' => $payment->getSubscription()?->getId(),
                'amount' => $payment->getAmount(),
            ]);
        }
    }

    /**
     * Gère l'échec d'un Payment Intent
     */
    private function handlePaymentIntentFailed(Event $event): void
    {
        $paymentIntent = $event->data->object;
        $paymentIntentId = $paymentIntent->id;
        $failureReason = $paymentIntent->last_payment_error?->message ?? 'Paiement échoué';

        $this->logger->error('Payment Intent échoué', [
            'payment_intent_id' => $paymentIntentId,
            'failure_reason' => $failureReason,
        ]);

        // Traiter l'échec via le service
        $payment = $this->paymentLinkService->handlePaymentFailure($paymentIntentId, $failureReason);

        if ($payment) {
            $this->logger->info('Échec de paiement traité via Payment Link', [
                'payment_id' => $payment->getId(),
                'failure_reason' => $failureReason,
            ]);
        }
    }

    /**
     * Gère les Payment Intent nécessitant une action
     */
    private function handlePaymentIntentRequiresAction(Event $event): void
    {
        $paymentIntent = $event->data->object;
        $paymentIntentId = $paymentIntent->id;

        $this->logger->info('Payment Intent nécessite une action', [
            'payment_intent_id' => $paymentIntentId,
            'next_action' => $paymentIntent->next_action?->type ?? 'unknown',
        ]);

        // Optionnel : notifier l'utilisateur qu'une action est requise
        // Cela peut être géré côté frontend avec le client secret
    }

    /**
     * Gère la completion d'une session checkout (si utilisé en complément)
     */
    private function handleCheckoutSessionCompleted(Event $event): void
    {
        $session = $event->data->object;
        $sessionId = $session->id;

        $this->logger->info('Session Checkout complétée', [
            'session_id' => $sessionId,
            'payment_status' => $session->payment_status,
            'amount_total' => $session->amount_total / 100,
        ]);

        // Traiter selon les métadonnées de la session
        if (isset($session->metadata['payment_id'])) {
            $paymentIntent = $session->payment_intent;
            if ($paymentIntent) {
                $this->paymentLinkService->handlePaymentSuccess($paymentIntent);
            }
        }
    }

    /**
     * Gère la création d'un abonnement sur Stripe
     */
    private function handleSubscriptionCreated(Event $event): void
    {
        $stripeSubscription = $event->data->object;
        $stripeSubscriptionId = $stripeSubscription->id;

        $this->logger->info('Abonnement créé sur Stripe', [
            'stripe_subscription_id' => $stripeSubscriptionId,
            'status' => $stripeSubscription->status,
        ]);

        // L'abonnement devrait déjà exister en base, créé par notre API
        $subscription = $this->subscriptionRepository->findOneBy([
            'stripeSubscriptionId' => $stripeSubscriptionId
        ]);

        if ($subscription) {
            $this->stripeService->syncSubscriptionStatus($subscription);
            $this->entityManager->flush();
        }
    }

    /**
     * Gère la mise à jour d'un abonnement sur Stripe
     */
    private function handleSubscriptionUpdated(Event $event): void
    {
        $stripeSubscription = $event->data->object;
        $stripeSubscriptionId = $stripeSubscription->id;

        $subscription = $this->subscriptionRepository->findOneBy([
            'stripeSubscriptionId' => $stripeSubscriptionId
        ]);

        if (!$subscription) {
            $this->logger->warning('Abonnement non trouvé pour la mise à jour', [
                'stripe_subscription_id' => $stripeSubscriptionId
            ]);
            return;
        }

        $oldStatus = $subscription->getStatus();
        $this->stripeService->syncSubscriptionStatus($subscription);
        $newStatus = $subscription->getStatus();

        $this->entityManager->flush();

        $this->logger->info('Abonnement mis à jour depuis Stripe', [
            'subscription_id' => $subscription->getId(),
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
        ]);

        /*
        // Déclencher des événements selon les changements
        if ($oldStatus !== $newStatus) {
            $this->eventDispatcher->dispatch(new SubscriptionUpdatedEvent(
                $subscription,
                ['status' => [$oldStatus, $newStatus]]
            ));

            if ($newStatus === Subscription::STATUS_CANCELED) {
                $this->eventDispatcher->dispatch(new SubscriptionCanceledEvent(
                    $subscription,
                    'Annulé via Stripe',
                    true
                ));
            }
        }
        */
    }

    /**
     * Gère la suppression d'un abonnement sur Stripe
     */
    private function handleSubscriptionDeleted(Event $event): void
    {
        $stripeSubscription = $event->data->object;
        $stripeSubscriptionId = $stripeSubscription->id;

        $subscription = $this->subscriptionRepository->findOneBy([
            'stripeSubscriptionId' => $stripeSubscriptionId
        ]);

        if (!$subscription) {
            $this->logger->warning('Abonnement non trouvé pour la suppression', [
                'stripe_subscription_id' => $stripeSubscriptionId
            ]);
            return;
        }

        $subscription->setStatus(Subscription::STATUS_CANCELED);
        $subscription->setCanceledAt(new \DateTime());
        $subscription->setEndDate(new \DateTime());

        $this->entityManager->flush();

        $this->logger->info('Abonnement supprimé depuis Stripe', [
            'subscription_id' => $subscription->getId(),
        ]);

        /*
        $this->eventDispatcher->dispatch(new SubscriptionCanceledEvent(
            $subscription,
            'Supprimé via Stripe',
            true
        ));
        */
    }

    /**
     * Gère l'alerte de fin de période d'essai
     */
    private function handleTrialWillEnd(Event $event): void
    {
        $stripeSubscription = $event->data->object;
        $stripeSubscriptionId = $stripeSubscription->id;

        $subscription = $this->subscriptionRepository->findOneBy([
            'stripeSubscriptionId' => $stripeSubscriptionId
        ]);

        if (!$subscription) {
            $this->logger->warning('Abonnement non trouvé pour l\'alerte de fin d\'essai', [
                'stripe_subscription_id' => $stripeSubscriptionId
            ]);
            return;
        }

        $this->logger->info('Alerte de fin de période d\'essai', [
            'subscription_id' => $subscription->getId(),
            'trial_end' => $subscription->getTrialEndDate()?->format('Y-m-d H:i:s'),
        ]);

        //$this->eventDispatcher->dispatch(new TrialExpiredEvent($subscription));
    }

    /**
     * Gère le succès d'un paiement de facture (abonnements récurrents)
     */
    private function handleInvoicePaymentSucceeded(Event $event): void
    {
        $invoice = $event->data->object;
        $stripeSubscriptionId = $invoice->subscription;

        if (!$stripeSubscriptionId) {
            return; // Pas un paiement d'abonnement
        }

        $subscription = $this->subscriptionRepository->findOneBy([
            'stripeSubscriptionId' => $stripeSubscriptionId
        ]);

        if (!$subscription) {
            $this->logger->warning('Abonnement non trouvé pour le paiement réussi', [
                'stripe_subscription_id' => $stripeSubscriptionId
            ]);
            return;
        }

        $this->logger->info('Paiement de facture réussi', [
            'subscription_id' => $subscription->getId(),
            'invoice_id' => $invoice->id,
            'amount' => $invoice->amount_paid / 100,
            'currency' => $invoice->currency,
        ]);

        // Réactiver l'abonnement s'il était en impayé
        if (in_array($subscription->getStatus(), [
            Subscription::STATUS_PAST_DUE,
            Subscription::STATUS_UNPAID
        ])) {
            $oldStatus = $subscription->getStatus();
            $subscription->setStatus(Subscription::STATUS_ACTIVE);
            $this->entityManager->flush();

            /*
            $this->eventDispatcher->dispatch(new SubscriptionUpdatedEvent(
                $subscription,
                ['status' => [$oldStatus, Subscription::STATUS_ACTIVE]]
            ));
            */
        }

        // Mettre à jour la date de fin pour le prochain cycle
        $this->updateSubscriptionEndDate($subscription, $invoice);
    }

    /**
     * Gère l'échec d'un paiement de facture
     */
    private function handleInvoicePaymentFailed(Event $event): void
    {
        $invoice = $event->data->object;
        $stripeSubscriptionId = $invoice->subscription;

        if (!$stripeSubscriptionId) {
            return;
        }

        $subscription = $this->subscriptionRepository->findOneBy([
            'stripeSubscriptionId' => $stripeSubscriptionId
        ]);

        if (!$subscription) {
            $this->logger->warning('Abonnement non trouvé pour l\'échec de paiement', [
                'stripe_subscription_id' => $stripeSubscriptionId
            ]);
            return;
        }

        $this->logger->error('Échec de paiement de facture', [
            'subscription_id' => $subscription->getId(),
            'invoice_id' => $invoice->id,
            'attempt_count' => $invoice->attempt_count,
            'next_payment_attempt' => $invoice->next_payment_attempt,
        ]);

        // Mettre à jour le statut selon le nombre de tentatives
        $oldStatus = $subscription->getStatus();
        if ($invoice->attempt_count >= 3) {
            $subscription->setStatus(Subscription::STATUS_UNPAID);
        } else {
            $subscription->setStatus(Subscription::STATUS_PAST_DUE);
        }

        $this->entityManager->flush();

        /*
        $this->eventDispatcher->dispatch(new PaymentFailedEvent(
            $subscription,
            $invoice->last_finalization_error?->message ?? 'Échec de paiement de facture'
        ));

        $this->eventDispatcher->dispatch(new SubscriptionUpdatedEvent(
            $subscription,
            ['status' => [$oldStatus, $subscription->getStatus()]]
        ));
        */
    }

    /**
     * Gère les paiements de facture nécessitant une action
     */
    private function handleInvoicePaymentActionRequired(Event $event): void
    {
        $invoice = $event->data->object;
        $stripeSubscriptionId = $invoice->subscription;

        if (!$stripeSubscriptionId) {
            return;
        }

        $subscription = $this->subscriptionRepository->findOneBy([
            'stripeSubscriptionId' => $stripeSubscriptionId
        ]);

        if (!$subscription) {
            $this->logger->warning('Abonnement non trouvé pour l\'action de paiement requise', [
                'stripe_subscription_id' => $stripeSubscriptionId
            ]);
            return;
        }

        $this->logger->info('Action de paiement requise pour facture', [
            'subscription_id' => $subscription->getId(),
            'invoice_id' => $invoice->id,
        ]);

        // Mettre à jour le statut
        $oldStatus = $subscription->getStatus();
        $subscription->setStatus(Subscription::STATUS_INCOMPLETE);
        $this->entityManager->flush();

        /*
        $this->eventDispatcher->dispatch(new SubscriptionUpdatedEvent(
            $subscription,
            ['status' => [$oldStatus, Subscription::STATUS_INCOMPLETE]]
        ));
        */
    }

    /**
     * Met à jour la date de fin d'abonnement selon le cycle de facturation
     */
    private function updateSubscriptionEndDate(Subscription $subscription, $invoice): void
    {
        if (!$invoice->lines || !$invoice->lines->data) {
            return;
        }

        $lineItem = $invoice->lines->data[0];
        if ($lineItem->period && $lineItem->period->end) {
            $endDate = (new \DateTime())->setTimestamp($lineItem->period->end);
            $subscription->setEndDate($endDate);
            $this->entityManager->flush();

            $this->logger->info('Date de fin d\'abonnement mise à jour', [
                'subscription_id' => $subscription->getId(),
                'new_end_date' => $endDate->format('Y-m-d H:i:s'),
            ]);
        }
    }

}
