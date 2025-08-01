<?php

namespace App\EventListener;

use App\Service\ApiResponseService;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use ApiPlatform\Validator\Exception\ValidationException;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Twig\Error\LoaderError;
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 0)]
class ApiExceptionListener
{
    public function __construct(
        private readonly ApiResponseService $apiResponseService,
        private readonly LoggerInterface $logger
    ) {}

    public function onKernelException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        $exception = $event->getThrowable();

        // Appliquer seulement aux routes API
        if (!str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }

        // Logger l'exception pour le debug
        $this->logger->error('API Exception: ' . $exception->getMessage(), [
            'exception' => $exception,
            'trace' => $exception->getTraceAsString(),
            'request_path' => $request->getPathInfo(),
            'request_method' => $request->getMethod()
        ]);

        $statusCode = 500;
        $errors = null;
        $customMessage = null;

        if ($exception instanceof HttpExceptionInterface) {
            $statusCode = $exception->getStatusCode();
            // Préserver le message original des exceptions HTTP
            $customMessage = $exception->getMessage();
        }

        // Gérer les erreurs de validation
        if ($exception instanceof ValidationFailedException) {
            $statusCode = 422;
            $errors = $this->formatValidationErrors($exception->getViolations());
        } elseif ($exception instanceof ValidationException) {
            $statusCode = 422;
            $errors = $this->formatValidationErrors($exception->getConstraintViolationList());
        } elseif ($exception instanceof RfcComplianceException) {
            $statusCode = 500;
            $customMessage = 'Erreur de configuration email: ' . $exception->getMessage();
        } elseif ($exception instanceof LoaderError) {
            $statusCode = 500;
            $customMessage = 'Erreur de template email: ' . $exception->getMessage();
        }

        if ($customMessage) {
            // Créer une réponse avec le message personnalisé
            $response = new JsonResponse([
                'status' => $statusCode,
                'message' => $customMessage,
                'timestamp' => (new \DateTime())->format('c'),
                'errors' => $errors
            ], $statusCode);
        } else {
            $messageKey = match($statusCode) {
                401 => 'response.authentication_required',
                403 => 'response.access_denied',
                404 => 'response.resource_not_found',
                409 => 'response.resource_conflict',
                422 => 'response.validation_errors',
                500 => 'response.internal_server_error',
                default => 'response.error'
            };

            $response = $this->apiResponseService->error(
                $messageKey,
                $statusCode,
                $errors
            );
        }

        $event->setResponse($response);
    }

    private function formatValidationErrors($violations): array
    {
        $errors = [];
        foreach ($violations as $violation) {
            $field = $violation->getPropertyPath();
            if (!isset($errors[$field])) {
                $errors[$field] = [];
            }
            $errors[$field][] = $violation->getMessage();
        }
        return $errors;
    }
}
