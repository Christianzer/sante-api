<?php

namespace App\Controller;

use App\DTO\Payment\CreatePaymentLinkDTO;
use App\Entity\Payment;
use App\Repository\PaymentRepository;
use App\Repository\SubscriptionRepository;
use App\Service\PaymentLinkService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/payments', name: 'api_payment_')]
class PaymentController extends AbstractController
{
    public function __construct(
        private PaymentLinkService $paymentLinkService,
        private PaymentRepository $paymentRepository,
        private SubscriptionRepository $subscriptionRepository,
        private SerializerInterface $serializer,
        private ValidatorInterface $validator,
        private LoggerInterface $logger
    ) {
    }


    /**
     * Crée un Payment Link pour un abonnement
     */
    #[Route('/create', name: 'create_link', methods: ['POST'])]
    #[IsGranted('ROLE_PROVIDER')]
    public function createPaymentLink(Request $request): JsonResponse
    {
        try {
            $dto = $this->serializer->deserialize(
                $request->getContent(),
                CreatePaymentLinkDTO::class,
                'json'
            );

            $errors = $this->validator->validate($dto);
            if (count($errors) > 0) {
                $errorMessages = [];
                foreach ($errors as $error) {
                    $errorMessages[] = $error->getMessage();
                }
                return new JsonResponse([
                    'error' => 'Données invalides',
                    'details' => $errorMessages
                ], Response::HTTP_BAD_REQUEST);
            }

            // Vérifier que l'utilisateur peut créer un paiement pour cette souscription
            $subscription = $this->subscriptionRepository->find($dto->getSubscriptionId());

            if (!$subscription) {
                throw new NotFoundHttpException('Abonnement non trouvé');
            }

            $user = $this->getUser();




            if (!$this->isGranted('ROLE_PROVIDER') &&
                (!$user->getClinician() || $subscription->getClinician()->getId() !== $user->getClinician()->getId())) {
                return new JsonResponse([
                    'error' => 'Accès non autorisé'
                ], Response::HTTP_FORBIDDEN);
            }

            $result = $this->paymentLinkService->createPaymentLink($dto);

            //dd($result);

            $data = $this->serializer->serialize($result['payment'], 'json', [
                'groups' => ['payment:read']
            ]);

            return new JsonResponse([
                'message' => 'Lien de paiement créé avec succès',
                'payment' => json_decode($data),
                'payment_link_url' => $result['payment_link_url'],
                'expires_at' => $result['expires_at']?->format('Y-m-d H:i:s'),
            ], Response::HTTP_CREATED);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la création du lien de paiement', [
                'error' => $e->getMessage(),
                'user_id' => $this->getUser()?->getId(),
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la création du lien de paiement',
                'message' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Récupère le statut d'un Payment Link
     */
    #[Route('/link-status/{stripePaymentLinkId}', name: 'link_status', methods: ['GET'])]
    #[IsGranted('ROLE_PROVIDER')]
    public function getPaymentLinkStatus(string $stripePaymentLinkId): JsonResponse
    {
        try {
            // Vérifier que l'utilisateur a accès à ce Payment Link
            $payment = $this->paymentRepository->findOneBy([
                'stripePaymentLinkId' => $stripePaymentLinkId
            ]);

            if (!$payment) {
                throw new NotFoundHttpException('Lien de paiement non trouvé');
            }



            $user = $this->getUser();


            if (!$user instanceof \App\Entity\User) {
                throw new NotFoundHttpException('L\'utilisateur courant n\'est pas du type attendu ou n\'est pas connecté.');
            }


            if (!$this->isGranted('ROLE_PROVIDER') && !$payment->belongsToUser($user)) {
                return new JsonResponse([
                    'error' => 'Accès non autorisé'
                ], Response::HTTP_FORBIDDEN);
            }

            $status = $this->paymentLinkService->getPaymentLinkStatus($stripePaymentLinkId);

            return new JsonResponse([
                'payment_link_status' => $status
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération du statut du lien', [
                'stripe_payment_link_id' => $stripePaymentLinkId,
                'error' => $e->getMessage(),
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération du statut',
                'message' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Désactive un Payment Link
     */
    #[Route('/deactivate-link/{stripePaymentLinkId}', name: 'deactivate_link', methods: ['POST'])]
    #[IsGranted('ROLE_PROVIDER')]
    public function deactivatePaymentLink(string $stripePaymentLinkId): JsonResponse
    {
        try {
            // Vérifier que l'utilisateur a accès à ce Payment Link
            $payment = $this->paymentRepository->findOneBy([
                'stripePaymentLinkId' => $stripePaymentLinkId
            ]);

            if (!$payment) {
                throw new NotFoundHttpException('Lien de paiement non trouvé');
            }

            $user = $this->getUser();

            if (!$user instanceof \App\Entity\User) {
                throw new NotFoundHttpException('L\'utilisateur courant n\'est pas du type attendu ou n\'est pas connecté.');
            }

            if (!$this->isGranted('ROLE_PROVIDER') && !$payment->belongsToUser($user)) {
                return new JsonResponse([
                    'error' => 'Accès non autorisé'
                ], Response::HTTP_FORBIDDEN);
            }

            $success = $this->paymentLinkService->deactivatePaymentLink($stripePaymentLinkId);

            if ($success) {
                return new JsonResponse([
                    'message' => 'Lien de paiement désactivé avec succès'
                ]);
            } else {
                return new JsonResponse([
                    'error' => 'Erreur lors de la désactivation du lien'
                ], Response::HTTP_BAD_REQUEST);
            }

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la désactivation du lien', [
                'stripe_payment_link_id' => $stripePaymentLinkId,
                'error' => $e->getMessage(),
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la désactivation',
                'message' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Liste les paiements d'une sage-femme
     */
    #[Route('/my-payments', name: 'my_payments', methods: ['GET'])]
    #[IsGranted('ROLE_PROVIDER')]
    public function getMyPayments(Request $request): JsonResponse
    {
        try {
            $user = $this->getUser();
            $clinician = $user->getClinician();

            if (!$clinician) {
                return new JsonResponse([
                    'error' => 'Profil sage-femme non trouvé'
                ], Response::HTTP_NOT_FOUND);
            }

            $page = $request->query->getInt('page', 1);
            $limit = $request->query->getInt('limit', 10);
            $status = $request->query->get('status');

            $filters = ['clinician' => $clinician];
            if ($status) {
                $filters['status'] = $status;
            }

            $offset = ($page - 1) * $limit;
            $payments = $this->paymentRepository->findBy(
                $filters,
                ['createdAt' => 'DESC'],
                $limit,
                $offset
            );

            $total = $this->paymentRepository->count($filters);

            $data = $this->serializer->serialize($payments, 'json', [
                'groups' => ['payment:list']
            ]);

            return new JsonResponse([
                'payments' => json_decode($data),
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => ceil($total / $limit),
                ]
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des paiements', [
                'user_id' => $this->getUser()?->getId(),
                'error' => $e->getMessage(),
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération des paiements'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Récupère un paiement spécifique
     */
    #[Route('/{id}', name: 'show', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_PROVIDER')]
    public function getPayment(int $id): JsonResponse
    {
        try {
            $payment = $this->paymentRepository->find($id);

            if (!$payment) {
                throw new NotFoundHttpException('Paiement non trouvé');
            }

            $user = $this->getUser();
            if (!$user instanceof \App\Entity\User) {
                throw new NotFoundHttpException('L\'utilisateur courant n\'est pas du type attendu ou n\'est pas connecté.');
            }

            if (!$this->isGranted('ROLE_ADMIN') && !$payment->belongsToUser($user)) {
                return new JsonResponse([
                    'error' => 'Accès non autorisé'
                ], Response::HTTP_FORBIDDEN);
            }

            $data = $this->serializer->serialize($payment, 'json', [
                'groups' => ['payment:read']
            ]);

            return new JsonResponse([
                'payment' => json_decode($data)
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération du paiement', [
                'payment_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération du paiement'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}

