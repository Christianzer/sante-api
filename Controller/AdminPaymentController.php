<?php

namespace App\Controller;

use App\Entity\Payment;
use App\Repository\PaymentRepository;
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

#[Route('/api/admin/payments')]
#[IsGranted('ROLE_ADMIN')]
class AdminPaymentController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PaymentRepository $paymentRepository,
        private SerializerInterface $serializer,
        private LoggerInterface $logger
    ) {}

    /**
     * Liste tous les paiements avec filtres
     */
    #[Route('', name: 'list', methods: ['GET'])]
    public function listPayments(Request $request): JsonResponse
    {
        try {
            $page = $request->query->getInt('page', 1);
            $limit = $request->query->getInt('limit', 20);
            $status = $request->query->get('status');
            $currency = $request->query->get('currency');
            $search = $request->query->get('search');

            $criteria = [];
            if ($status) {
                $criteria['status'] = $status;
            }
            if ($currency) {
                $criteria['currency'] = strtoupper($currency);
            }

            $offset = ($page - 1) * $limit;
            $payments = $this->paymentRepository->findWithFilters($criteria, $search, $offset, $limit);
            $total = $this->paymentRepository->countWithFilters($criteria, $search);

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
            $this->logger->error('Erreur lors de la récupération des paiements admin', [
                'error' => $e->getMessage(),
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération des paiements'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }


    /**
     * Statistiques des paiements
     */
    #[Route('/stats', name: 'stats', methods: ['GET'])]
    public function getPaymentStats(): JsonResponse
    {
        try {
            $stats = $this->paymentRepository->getPaymentStatistics();

            return new JsonResponse([
                'stats' => $stats
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la récupération des statistiques de paiement', [
                'error' => $e->getMessage(),
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la récupération des statistiques'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/{paymentId}', name: 'admin_payment_details', methods: ['GET'])]
    public function getPaymentDetails(int $paymentId): JsonResponse
    {
        try {
            $payment = $this->paymentRepository->createQueryBuilder('p')
                ->leftJoin('p.subscription', 's')
                ->leftJoin('s.clinician', 'm')
                ->addSelect('s', 'm')
                ->where('p.id = :paymentId')
                ->setParameter('paymentId', $paymentId)
                ->getQuery()
                ->getOneOrNullResult();

            if (!$payment) {
                return $this->json([
                    'success' => false,
                    'error' => 'Paiement non trouvé'
                ], Response::HTTP_NOT_FOUND);
            }

            $subscription = $payment->getSubscription();
            $midwife = $subscription->getClinician();
            $usersClinican = $midwife->getUser();

            $paymentDetails = [
                'id' => $payment->getId(),
                'amount' => $payment->getAmount(),
                'currency' => $payment->getCurrency(),
                'status' => $payment->getStatus(),
                'payment_date' => $payment->getPaymentDate()?->format('Y-m-d H:i:s'),
                'created_at' => $payment->getCreatedAt()->format('Y-m-d H:i:s'),
                'updated_at' => $payment->getUpdatedAt()->format('Y-m-d H:i:s'),
                'stripe_payment_intent_id' => $payment->getStripePaymentIntentId(),
                'stripe_payment_link_id' => $payment->getStripePaymentLinkId(),
                'failure_reason' => $payment->getFailureReason(),
                'subscription' => [
                    'id' => $subscription->getId(),
                    'type' => $subscription->getPlanType(),
                    'status' => $subscription->getStatus(),
                    'price' => $subscription->getAmount(),
                    'start_date' => $subscription->getStartDate()?->format('Y-m-d'),
                    'end_date' => $subscription->getEndDate()?->format('Y-m-d')
                ],
                'midwife' => [
                    'id' => $midwife->getId(),
                    'first_name' => $usersClinican->getFirstName(),
                    'last_name' => $usersClinican->getLastName(),
                    'email' => $usersClinican->getEmail(),
                    'phone' => $usersClinican->getPhone(),
                    'inami_number' => $midwife->getInamiNumber(),
                    'address' => $usersClinican->getAddress()
                ]
            ];

            return $this->json([
                'success' => true,
                'payment' => $paymentDetails
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la récupération des détails du paiement'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/failed', name: 'admin_failed_payments', methods: ['GET'])]
    public function getFailedPayments(Request $request): JsonResponse
    {
        try {
            $page = max(1, $request->query->getInt('page', 1));
            $limit = min(100, max(10, $request->query->getInt('limit', 20)));

            $qb = $this->paymentRepository->createQueryBuilder('p')
                ->leftJoin('p.subscription', 's')
                ->leftJoin('s.clinician', 'm')
                ->addSelect('s', 'm')
                ->where('p.status = :status')
                ->setParameter('status', 'failed');

            $totalQuery = clone $qb;
            $total = $totalQuery->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();

            $failedPayments = $qb->orderBy('p.paymentDate', 'DESC')
                ->setFirstResult(($page - 1) * $limit)
                ->setMaxResults($limit)
                ->getQuery()
                ->getResult();

            $paymentData = [];
            foreach ($failedPayments as $payment) {
                $subscription = $payment->getSubscription();
                $midwife = $subscription->getClinician();
                $usersClinican = $midwife->getUser();

                $paymentData[] = [
                    'id' => $payment->getId(),
                    'amount' => $payment->getAmount(),
                    'currency' => $payment->getCurrency(),
                    'payment_date' => $payment->getPaymentDate()?->format('Y-m-d H:i:s'),
                    'failure_reason' => $payment->getFailureReason(),
                    'midwife' => [
                        'id' => $midwife->getId(),
                        'name' => $usersClinican->getFirstName() . ' ' . $usersClinican->getLastName(),
                        'email' => $usersClinican->getEmail()
                    ],
                    'subscription_type' => $subscription->getPlanType()
                ];
            }

            return $this->json([
                'success' => true,
                'data' => $paymentData,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $limit,
                    'total' => (int)$total,
                    'total_pages' => ceil($total / $limit)
                ]
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors de la récupération des paiements échoués'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Force le statut d'un paiement (admin seulement)
     */
    #[Route('/{id}/force-status', name: 'force_status', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function forcePaymentStatus(int $id, Request $request): JsonResponse
    {
        try {
            $payment = $this->paymentRepository->find($id);
            if (!$payment) {
                throw new NotFoundHttpException('Paiement non trouvé');
            }

            $requestData = json_decode($request->getContent(), true);
            $newStatus = $requestData['status'] ?? null;
            $reason = $requestData['reason'] ?? 'Modification manuelle par administrateur';

            if (!in_array($newStatus, [
                Payment::STATUS_PENDING,
                Payment::STATUS_SUCCEEDED,
                Payment::STATUS_FAILED,
                Payment::STATUS_CANCELLED,
                Payment::STATUS_REFUNDED
            ])) {
                return new JsonResponse([
                    'error' => 'Statut invalide'
                ], Response::HTTP_BAD_REQUEST);
            }

            $oldStatus = $payment->getStatus();
            $payment->setStatus($newStatus);

            if ($newStatus === Payment::STATUS_FAILED && isset($requestData['failure_reason'])) {
                $payment->setFailureReason($requestData['failure_reason']);
            }

            $this->entityManager->flush();

            $this->logger->info('Statut de paiement modifié manuellement', [
                'payment_id' => $payment->getId(),
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'reason' => $reason,
            ]);

            $data = $this->serializer->serialize($payment, 'json', [
                'groups' => ['payment:read']
            ]);

            return new JsonResponse([
                'message' => 'Statut du paiement mis à jour avec succès',
                'payment' => json_decode($data)
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Erreur lors de la modification du statut de paiement', [
                'payment_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return new JsonResponse([
                'error' => 'Erreur lors de la modification du statut',
                'message' => $e->getMessage()
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /*
    #[Route('/refund/{paymentId}', name: 'admin_refund_payment', methods: ['POST'])]
    public function refundPayment(Request $request, int $paymentId): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);
            $reason = $data['reason'] ?? 'Remboursement administrateur';
            $amount = $data['amount'] ?? null; // Remboursement partiel si spécifié

            $result = $this->paymentService->refundPayment($paymentId, $reason, $amount);

            return $this->json($result, $result['success'] ? Response::HTTP_OK : Response::HTTP_BAD_REQUEST);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => 'Erreur lors du remboursement'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
    */

}
