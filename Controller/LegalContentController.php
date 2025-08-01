<?php

namespace App\Controller;

use App\Entity\LegalContent;
use App\Repository\LegalContentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;


#[Route('api/admin/legal-content', name: 'admin_legal_content_')]
class LegalContentController extends AbstractController
{
    public function __construct(
        private LegalContentRepository $legalContentRepository,
        private EntityManagerInterface $entityManager,
        private ValidatorInterface $validator
    ) {}

    /**
     * Liste du contenu légal
     */
    #[Route('', name: 'list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        try {
            $type = $request->query->get('type');
            $activeOnly = $request->query->getBoolean('active_only', false);

            if ($type) {
                // Filtrer par type spécifique
                if (!in_array($type, LegalContent::TYPES)) {
                    return $this->json([
                        'error' => 'Type de contenu invalide',
                        'valid_types' => LegalContent::TYPES
                    ], Response::HTTP_BAD_REQUEST);
                }

                if ($activeOnly) {
                    $content = $this->legalContentRepository->findActiveByType($type);
                    $contents = $content ? [$content] : [];
                } else {
                    $contents = $this->legalContentRepository->findAllVersionsByType($type);
                }
            } else {
                // Tous les contenus
                if ($activeOnly) {
                    $contents = $this->legalContentRepository->findAllActive();
                } else {
                    $contents = $this->legalContentRepository->findAll();
                }
            }

            $data = [];
            foreach ($contents as $content) {
                $data[] = [
                    'id' => $content->getId(),
                    'contentType' => $content->getContentType(),
                    'contentTypeLabel' => $content->getContentTypeLabel(),
                    'title' => $content->getTitle(),
                    'content' => $content->getContent(),
                    'version' => $content->getVersion(),
                    'isActive' => $content->isActive(),
                    'canBePublished' => $content->canBePublished(),
                    'createdAt' => $content->getCreatedAt()->format('Y-m-d H:i:s'),
                    'updatedAt' => $content->getUpdatedAt()->format('Y-m-d H:i:s'),
                ];
            }

            return $this->json([
                'success' => true,
                'data' => $data,
                'count' => count($data)
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération des contenus légaux',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Contenu par type
     */
    #[Route('/{type}', name: 'get_by_type', methods: ['GET'])]
    public function getByType(string $type, Request $request): JsonResponse
    {
        try {
            if (!in_array($type, LegalContent::TYPES)) {
                return $this->json([
                    'error' => 'Type de contenu invalide',
                    'valid_types' => LegalContent::TYPES
                ], Response::HTTP_BAD_REQUEST);
            }

            $activeOnly = $request->query->getBoolean('active_only', false);
            $version = $request->query->get('version');

            if ($version) {
                // Version spécifique
                $content = $this->legalContentRepository->findOneBy([
                    'contentType' => $type,
                    'version' => $version
                ]);
            } elseif ($activeOnly) {
                // Version active
                $content = $this->legalContentRepository->findActiveByType($type);
            } else {
                // Version la plus récente
                $content = $this->legalContentRepository->findLatestByType($type);
            }

            if (!$content) {
                return $this->json([
                    'error' => 'Contenu non trouvé'
                ], Response::HTTP_NOT_FOUND);
            }

            return $this->json([
                'success' => true,
                'data' => [
                    'id' => $content->getId(),
                    'contentType' => $content->getContentType(),
                    'contentTypeLabel' => $content->getContentTypeLabel(),
                    'title' => $content->getTitle(),
                    'content' => $content->getContent(),
                    'version' => $content->getVersion(),
                    'isActive' => $content->isActive(),
                    'canBePublished' => $content->canBePublished(),
                    'createdAt' => $content->getCreatedAt()->format('Y-m-d H:i:s'),
                    'updatedAt' => $content->getUpdatedAt()->format('Y-m-d H:i:s'),
                ]
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération du contenu',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Modifier le contenu
     */
    #[Route('/{type}', name: 'update', methods: ['PUT'])]
    public function update(string $type, Request $request): JsonResponse
    {
        try {
            if (!in_array($type, LegalContent::TYPES)) {
                return $this->json([
                    'error' => 'Type de contenu invalide',
                    'valid_types' => LegalContent::TYPES
                ], Response::HTTP_BAD_REQUEST);
            }

            $data = json_decode($request->getContent(), true);

            if (!$data) {
                return $this->json([
                    'error' => 'Données JSON invalides'
                ], Response::HTTP_BAD_REQUEST);
            }

            // Récupérer le contenu existant ou créer un nouveau
            $id = $data['id'] ?? null;
            if ($id) {
                $content = $this->legalContentRepository->find($id);
                if (!$content || $content->getContentType() !== $type) {
                    return $this->json([
                        'error' => 'Contenu non trouvé'
                    ], Response::HTTP_NOT_FOUND);
                }
            } else {
                $content = new LegalContent();
                $content->setContentType($type);
            }

            // Mettre à jour les champs
            if (isset($data['title'])) {
                $content->setTitle($data['title']);
            }

            if (isset($data['content'])) {
                $content->setContent($data['content']);
            }

            if (isset($data['version'])) {
                // Vérifier l'unicité de la version
                if ($this->legalContentRepository->versionExists($type, $data['version'], $content->getId())) {
                    return $this->json([
                        'error' => 'Cette version existe déjà pour ce type de contenu'
                    ], Response::HTTP_CONFLICT);
                }
                $content->setVersion($data['version']);
            }

            // Validation
            $errors = $this->validator->validate($content);
            if (count($errors) > 0) {
                $errorMessages = [];
                foreach ($errors as $error) {
                    $errorMessages[] = $error->getMessage();
                }
                return $this->json([
                    'error' => 'Données invalides',
                    'violations' => $errorMessages
                ], Response::HTTP_BAD_REQUEST);
            }

            $this->entityManager->persist($content);
            $this->entityManager->flush();

            return $this->json([
                'success' => true,
                'message' => 'Contenu mis à jour avec succès',
                'data' => [
                    'id' => $content->getId(),
                    'contentType' => $content->getContentType(),
                    'contentTypeLabel' => $content->getContentTypeLabel(),
                    'title' => $content->getTitle(),
                    'content' => $content->getContent(),
                    'version' => $content->getVersion(),
                    'isActive' => $content->isActive(),
                    'canBePublished' => $content->canBePublished(),
                    'createdAt' => $content->getCreatedAt()->format('Y-m-d H:i:s'),
                    'updatedAt' => $content->getUpdatedAt()->format('Y-m-d H:i:s'),
                ]
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la mise à jour du contenu',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Publier une version
     */
    #[Route('/{type}/publish', name: 'publish', methods: ['POST'])]
    public function publish(string $type, Request $request): JsonResponse
    {
        try {
            if (!in_array($type, LegalContent::TYPES)) {
                return $this->json([
                    'error' => 'Type de contenu invalide',
                    'valid_types' => LegalContent::TYPES
                ], Response::HTTP_BAD_REQUEST);
            }

            $data = json_decode($request->getContent(), true);
            $contentId = $data['id'] ?? null;
            $version = $data['version'] ?? null;

            // Trouver le contenu à publier
            if ($contentId) {
                $content = $this->legalContentRepository->find($contentId);
            } elseif ($version) {
                $content = $this->legalContentRepository->findOneBy([
                    'contentType' => $type,
                    'version' => $version
                ]);
            } else {
                // Publier la version la plus récente
                $content = $this->legalContentRepository->findLatestByType($type);
            }

            if (!$content) {
                return $this->json([
                    'error' => 'Contenu non trouvé'
                ], Response::HTTP_NOT_FOUND);
            }

            if ($content->getContentType() !== $type) {
                return $this->json([
                    'error' => 'Le contenu ne correspond pas au type demandé'
                ], Response::HTTP_BAD_REQUEST);
            }

            // Vérifier que le contenu peut être publié
            if (!$content->canBePublished()) {
                return $this->json([
                    'error' => 'Le contenu ne peut pas être publié (titre, contenu ou version manquant)'
                ], Response::HTTP_BAD_REQUEST);
            }

            // Si le contenu est déjà actif, pas besoin de faire quoi que ce soit
            if ($content->isActive()) {
                return $this->json([
                    'success' => true,
                    'message' => 'Le contenu est déjà publié',
                    'data' => [
                        'id' => $content->getId(),
                        'contentType' => $content->getContentType(),
                        'version' => $content->getVersion(),
                        'isActive' => $content->isActive()
                    ]
                ]);
            }

            // Désactiver toutes les autres versions de ce type
            $this->legalContentRepository->deactivateAllByType($type);

            // Activer cette version
            $content->setIsActive(true);
            $this->entityManager->flush();

            return $this->json([
                'success' => true,
                'message' => 'Contenu publié avec succès',
                'data' => [
                    'id' => $content->getId(),
                    'contentType' => $content->getContentType(),
                    'contentTypeLabel' => $content->getContentTypeLabel(),
                    'title' => $content->getTitle(),
                    'version' => $content->getVersion(),
                    'isActive' => $content->isActive(),
                    'publishedAt' => $content->getUpdatedAt()->format('Y-m-d H:i:s')
                ]
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la publication du contenu',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Obtenir les statistiques des contenus légaux
     */
    #[Route('/stats', name: 'stats', methods: ['GET'])]
    public function getStatistics(): JsonResponse
    {
        try {
            $stats = $this->legalContentRepository->getStatistics();

            return $this->json([
                'success' => true,
                'data' => $stats
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la récupération des statistiques',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Supprimer un contenu (soft delete en le désactivant)
     */
    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        try {
            $content = $this->legalContentRepository->find($id);

            if (!$content) {
                return $this->json([
                    'error' => 'Contenu non trouvé'
                ], Response::HTTP_NOT_FOUND);
            }

            // Soft delete en désactivant
            $content->setIsActive(false);
            $this->entityManager->flush();

            return $this->json([
                'success' => true,
                'message' => 'Contenu désactivé avec succès'
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur lors de la suppression du contenu',
                'message' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
