<?php

namespace App\EventListener;

use App\Service\ApiResponseService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::RESPONSE, priority: 0)]
class ApiResponseListener
{
    public function __construct(
        private ApiResponseService $apiResponseService
    )
    {
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();

        // Appliquer seulement aux routes API
        if (!str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }

        // Appliquer seulement aux réponses JSON
        if (!$response instanceof JsonResponse) {
            return;
        }

        // Ne pas modifier les réponses déjà formatées
        $content = $response->getContent();
        if (!$content) {
            return;
        }

        $data = json_decode($content, true);
        if (!$data || (isset($data['status']) && isset($data['timestamp']))) {
            return; // Déjà formaté
        }

        // Formater la réponse
        $statusCode = $response->getStatusCode();
        $formattedResponse = $this->formatResponse($data, $statusCode, $request);

        $response->setContent(json_encode($formattedResponse));
    }

    private function formatResponse(array $data, int $statusCode, $request): array
    {
        $messageKey = match ($statusCode) {
            201 => 'response.created',
            204 => 'response.operation_completed',
            400, 422 => 'response.validation_errors',
            401 => 'response.authentication_required',
            403 => 'response.access_denied',
            404 => 'response.resource_not_found',
            409 => 'response.resource_conflict',
            500 => 'response.internal_server_error',
            default => 'response.success'
        };

        $response = [
            'status' => $statusCode,
            'message' => $this->apiResponseService->getTranslatedMessage($messageKey),
            'timestamp' => (new \DateTime())->format('c')
        ];

        // Gérer les différents types de données
        if ($statusCode === 204) {
            // No Content - pas de données
            return $response;
        }
        // Vérifier si c'est une collection API Platform
        if (isset($data['hydra:member'])) {
            $response['datas'] = $data['hydra:member'];

            // Ajouter la pagination
            if (isset($data['hydra:totalItems'])) {
                $page = $this->extractPageFromRequest($request);
                $itemsPerPage = $this->extractItemsPerPageFromRequest($request);
                $totalItems = $data['hydra:totalItems'];

                $response['pagination'] = [
                    'total' => $totalItems,
                    'page' => $page,
                    'itemsPerPage' => $itemsPerPage,
                    'totalPages' => ceil($totalItems / $itemsPerPage),
                    'hasNext' => isset($data['hydra:view']['hydra:next']),
                    'hasPrevious' => isset($data['hydra:view']['hydra:previous'])
                ];
            }
        } elseif ($this->isIndexedArray($data)) {
            $response['datas'] = $data;
        } else {
            $response['data'] = $data;
        }

        return $response;
    }

    private function isIndexedArray(array $array): bool
    {
        return array_keys($array) === range(0, count($array) - 1);
    }

    private function extractPageFromRequest($request): int
    {
        return max(1, (int)$request->query->get('page', 1));
    }

    private function extractItemsPerPageFromRequest($request): int
    {
        return max(1, min(100, (int)$request->query->get('itemsPerPage', 30)));
    }
}
