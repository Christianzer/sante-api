<?php

namespace App\Controller;

use App\Service\LegalContentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Contrôleur public pour l'accès aux contenus légaux par les utilisateurs de l'application NalaCare
 */
#[Route('/api/legal', name: 'api_legal_')]
class LegalPublicContentController extends AbstractController
{
    public function __construct(
        private LegalContentService $legalContentService
    ) {}

    /**
     * Récupère tous les contenus légaux actifs
     */
    #[Route('', name: 'list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        try {
            $contents = $this->legalContentService->getAllActiveContents();

            $data = [];
            foreach ($contents as $content) {
                $data[] = [
                    'type' => $content->getContentType(),
                    'typeLabel' => $content->getContentTypeLabel(),
                    'title' => $content->getTitle(),
                    'content' => $content->getContent(),
                    'version' => $content->getVersion(),
                    'updatedAt' => $content->getUpdatedAt()->format('Y-m-d H:i:s')
                ];
            }

            return $this->json([
                'success' => true,
                'data' => $data
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération des contenus légaux'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Récupère les conditions générales d'utilisation
     */
    #[Route('/terms', name: 'terms', methods: ['GET'])]
    public function getTerms(): JsonResponse
    {
        return $this->getContentByType('terms');
    }

    /**
     * Récupère la politique de confidentialité
     */
    #[Route('/privacy', name: 'privacy', methods: ['GET'])]
    public function getPrivacy(): JsonResponse
    {
        return $this->getContentByType('privacy');
    }

    /**
     * Récupère les informations à propos de l'application
     */
    #[Route('/about', name: 'about', methods: ['GET'])]
    public function getAbout(): JsonResponse
    {
        return $this->getContentByType('about');
    }

    /**
     * Récupère un contenu par type
     */
    #[Route('/{type}', name: 'by_type', methods: ['GET'])]
    public function getByType(string $type): JsonResponse
    {
        return $this->getContentByType($type);
    }

    /**
     * Méthode privée pour récupérer un contenu par type
     */
    private function getContentByType(string $type): JsonResponse
    {
        try {
            $content = $this->legalContentService->getActiveContentByType($type);

            if (!$content) {
                return $this->json([
                    'error' => 'Contenu non trouvé',
                    'type' => $type
                ], Response::HTTP_NOT_FOUND);
            }

            return $this->json([
                'success' => true,
                'data' => [
                    'type' => $content->getContentType(),
                    'typeLabel' => $content->getContentTypeLabel(),
                    'title' => $content->getTitle(),
                    'content' => $content->getContent(),
                    'version' => $content->getVersion(),
                    'updatedAt' => $content->getUpdatedAt()->format('Y-m-d H:i:s')
                ]
            ]);

        } catch (\InvalidArgumentException $e) {
            return $this->json([
                'error' => 'Type de contenu invalide',
                'validTypes' => ['terms', 'privacy', 'about']
            ], Response::HTTP_BAD_REQUEST);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération du contenu'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
