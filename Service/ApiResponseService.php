<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class ApiResponseService
{
    public function __construct(
        private SerializerInterface $serializer,
        private TranslatorInterface $translator,
        private RequestStack $requestStack
    ) {}

    /**
     * Create a success response with data
     */
    public function success(
        mixed $data = null, 
        string $messageKey = 'response.success', 
        int $statusCode = 200,
        array $serializationGroups = [],
        array $messageParameters = []
    ): JsonResponse {
        $locale = $this->getLocaleFromRequest();
        
        $response = [
            'status' => $statusCode,
            'message' => $this->translator->trans($messageKey, $messageParameters, 'messages', $locale),
            'timestamp' => (new \DateTime())->format('c')
        ];

        if ($data !== null) {
            if (is_object($data) || is_array($data)) {
                $context = !empty($serializationGroups) ? ['groups' => $serializationGroups] : [];
                $serializedData = json_decode(
                    $this->serializer->serialize($data, 'json', $context), 
                    true
                );
                
                // Utilise 'data' pour un objet unique, 'datas' pour un array
                if (is_array($data) && !$this->isAssociativeArray($data)) {
                    $response['datas'] = $serializedData;
                } else {
                    $response['data'] = $serializedData;
                }
            } else {
                $response['data'] = $data;
            }
        }

        return new JsonResponse($response, $statusCode);
    }

    /**
     * Check if array is associative (object-like)
     */
    private function isAssociativeArray(array $array): bool
    {
        return array_keys($array) !== range(0, count($array) - 1);
    }

    /**
     * Create an error response
     */
    public function error(
        string $messageKey = 'response.error', 
        int $statusCode = 400,
        mixed $errors = null,
        array $messageParameters = []
    ): JsonResponse {
        $locale = $this->getLocaleFromRequest();
        
        $response = [
            'status' => $statusCode,
            'message' => $this->translator->trans($messageKey, $messageParameters, 'messages', $locale),
            'timestamp' => (new \DateTime())->format('c')
        ];

        if ($errors !== null) {
            $response['errors'] = $errors;
        }

        return new JsonResponse($response, $statusCode);
    }

    /**
     * Create a validation error response
     */
    public function validationError(
        ConstraintViolationListInterface $violations,
        string $messageKey = 'response.validation_errors'
    ): JsonResponse {
        $errors = [];
        foreach ($violations as $violation) {
            $field = $violation->getPropertyPath();
            if (!isset($errors[$field])) {
                $errors[$field] = [];
            }
            $errors[$field][] = $violation->getMessage();
        }

        return $this->error($messageKey, 400, $errors);
    }

    /**
     * Create a created response (201)
     */
    public function created(
        mixed $data = null, 
        string $messageKey = 'response.created',
        array $serializationGroups = [],
        array $messageParameters = []
    ): JsonResponse {
        return $this->success($data, $messageKey, 201, $serializationGroups, $messageParameters);
    }

    /**
     * Create a no content response (204)
     */
    public function noContent(string $messageKey = 'response.operation_completed'): JsonResponse
    {
        $locale = $this->getLocaleFromRequest();
        
        return new JsonResponse([
            'status' => 204,
            'message' => $this->translator->trans($messageKey, [], 'messages', $locale),
            'timestamp' => (new \DateTime())->format('c')
        ], 204);
    }

    /**
     * Create an unauthorized response (401)
     */
    public function unauthorized(string $messageKey = 'response.authentication_required'): JsonResponse
    {
        return $this->error($messageKey, 401);
    }

    /**
     * Create a forbidden response (403)
     */
    public function forbidden(string $messageKey = 'response.access_denied'): JsonResponse
    {
        return $this->error($messageKey, 403);
    }

    /**
     * Create a not found response (404)
     */
    public function notFound(string $messageKey = 'response.resource_not_found'): JsonResponse
    {
        return $this->error($messageKey, 404);
    }

    /**
     * Create a conflict response (409)
     */
    public function conflict(string $messageKey = 'response.resource_conflict'): JsonResponse
    {
        return $this->error($messageKey, 409);
    }

    /**
     * Create a server error response (500)
     */
    public function serverError(string $messageKey = 'response.internal_server_error'): JsonResponse
    {
        return $this->error($messageKey, 500);
    }

    /**
     * Create a paginated response
     */
    public function paginated(
        array $items,
        int $total,
        int $page,
        int $itemsPerPage,
        string $messageKey = 'response.success',
        array $serializationGroups = [],
        array $messageParameters = []
    ): JsonResponse {
        $locale = $this->getLocaleFromRequest();
        $totalPages = ceil($total / $itemsPerPage);
        
        $response = [
            'status' => 200,
            'message' => $this->translator->trans($messageKey, $messageParameters, 'messages', $locale),
            'timestamp' => (new \DateTime())->format('c')
        ];

        // Sérialise les items
        if (!empty($serializationGroups)) {
            $context = ['groups' => $serializationGroups];
            $serializedItems = json_decode(
                $this->serializer->serialize($items, 'json', $context), 
                true
            );
        } else {
            $serializedItems = $items;
        }

        $response['datas'] = $serializedItems;
        $response['pagination'] = [
            'total' => $total,
            'page' => $page,
            'itemsPerPage' => $itemsPerPage,
            'totalPages' => $totalPages,
            'hasNext' => $page < $totalPages,
            'hasPrevious' => $page > 1
        ];

        return new JsonResponse($response, 200);
    }

    /**
     * Create a multilingual response with i18n support
     */
    public function multilingual(
        mixed $data,
        string $locale = 'fr',
        array $translations = [],
        string $message = 'Success',
        array $serializationGroups = []
    ): JsonResponse {
        $response = [
            'status' => 200,
            'message' => $message,
            'locale' => $locale,
            'timestamp' => (new \DateTime())->format('c')
        ];

        if (!empty($translations)) {
            $response['translations'] = $translations;
        }

        if ($data !== null) {
            if (is_object($data) || is_array($data)) {
                $context = !empty($serializationGroups) ? ['groups' => $serializationGroups] : [];
                $response['data'] = json_decode(
                    $this->serializer->serialize($data, 'json', $context), 
                    true
                );
            } else {
                $response['data'] = $data;
            }
        }

        return new JsonResponse($response, 200);
    }

    /**
     * Extract locale from request headers
     */
    private function getLocaleFromRequest(): string
    {
        $request = $this->requestStack->getCurrentRequest();
        
        if (!$request) {
            return 'fr'; // Default locale
        }

        // Try X-Locale header first
        $locale = $request->headers->get('X-Locale');
        if ($locale && in_array($locale, ['fr', 'en', 'nl'])) {
            return $locale;
        }

        // Try Accept-Language header
        $acceptLanguage = $request->headers->get('Accept-Language');
        if ($acceptLanguage) {
            // Parse Accept-Language header (simplified)
            $languages = explode(',', $acceptLanguage);
            foreach ($languages as $language) {
                $lang = trim(explode(';', $language)[0]); // Remove quality values
                $lang = substr($lang, 0, 2); // Get language code only
                
                if (in_array($lang, ['fr', 'en', 'nl'])) {
                    return $lang;
                }
            }
        }

        return 'fr'; // Default fallback
    }

    /**
     * Get translated message for use by normalizers
     */
    public function getTranslatedMessage(string $messageKey, array $parameters = []): string
    {
        $locale = $this->getLocaleFromRequest();
        return $this->translator->trans($messageKey, $parameters, 'messages', $locale);
    }
}