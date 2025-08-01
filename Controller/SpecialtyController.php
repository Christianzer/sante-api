<?php

namespace App\Controller;

use App\Entity\Specialty;
use App\Repository\SpecialtyRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/admin/specialties', name: 'admin_specialty_')]
class SpecialtyController extends AbstractController
{
    public function __construct(
        private SpecialtyRepository $specialtyRepository,
        private ValidatorInterface $validator
    ) {}

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        try {
            $search = $request->query->get('search');
            $category = $request->query->get('category');
            if ($category) {
                $specialties = $this->specialtyRepository->findByCategory($category);
            } else {
                $specialties = $this->specialtyRepository->findBySearchTerm($search);
            }


            return $this->json([
                'success' => true,
                'data' => $specialties,
                'total' => count($specialties)
            ], Response::HTTP_OK, [], ['groups' => ['specialty:read']]);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des spécialités',
                'error' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Specialty $specialty): JsonResponse
    {
        try {
            return $this->json([
                'success' => true,
                'data' => $specialty
            ], Response::HTTP_OK, [], ['groups' => ['specialty:read']]);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Spécialité non trouvée'
            ], Response::HTTP_NOT_FOUND);
        }
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            if (!$data) {
                return $this->json([
                    'success' => false,
                    'message' => 'Données JSON invalides'
                ], Response::HTTP_BAD_REQUEST);
            }

            $specialty = new Specialty();
            $specialty->setName($data['name'] ?? '')
                ->setDescription($data['description'] ?? null)
                ->setCode($data['code'] ?? null)
                ->setCategory($data['category'] ?? null)
                ->setIsActive($data['isActive'] ?? true);

            // Validation
            $errors = $this->validator->validate($specialty);
            if (count($errors) > 0) {
                $errorMessages = [];
                foreach ($errors as $error) {
                    $errorMessages[] = $error->getMessage();
                }

                return $this->json([
                    'success' => false,
                    'message' => 'Erreurs de validation',
                    'errors' => $errorMessages
                ], Response::HTTP_BAD_REQUEST);
            }

            $this->specialtyRepository->save($specialty, true);

            return $this->json([
                'success' => true,
                'message' => 'Spécialité créée avec succès',
                'data' => $specialty
            ], Response::HTTP_CREATED, [], ['groups' => ['specialty:read']]);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Erreur lors de la création de la spécialité',
                'error' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/{id}', name: 'update', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function update(Request $request, Specialty $specialty): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);

            if (!$data) {
                return $this->json([
                    'success' => false,
                    'message' => 'Données JSON invalides'
                ], Response::HTTP_BAD_REQUEST);
            }

            // Mise à jour des champs
            if (isset($data['name'])) {
                $specialty->setName($data['name']);
            }

            if (isset($data['description'])) {
                $specialty->setDescription($data['description']);
            }

            if (isset($data['code'])) {
                $specialty->setCode($data['code']);
            }

            if (isset($data['category'])) {
                $specialty->setCategory($data['category']);
            }

            if (isset($data['isActive'])) {
                $specialty->setIsActive($data['isActive']);
            }

            // Validation
            $errors = $this->validator->validate($specialty);
            if (count($errors) > 0) {
                $errorMessages = [];
                foreach ($errors as $error) {
                    $errorMessages[] = $error->getMessage();
                }

                return $this->json([
                    'success' => false,
                    'message' => 'Erreurs de validation',
                    'errors' => $errorMessages
                ], Response::HTTP_BAD_REQUEST);
            }

            $this->specialtyRepository->save($specialty, true);

            return $this->json([
                'success' => true,
                'message' => 'Spécialité mise à jour avec succès',
                'data' => $specialty
            ], Response::HTTP_OK, [], ['groups' => ['specialty:read']]);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour de la spécialité',
                'error' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Specialty $specialty): JsonResponse
    {
        try {
            // Vérifier si la spécialité peut être supprimée
            if (!$this->specialtyRepository->canBeDeleted($specialty)) {
                return $this->json([
                    'success' => false,
                    'message' => 'Cette spécialité ne peut pas être supprimée car elle est utilisée par des sage-femmes'
                ], Response::HTTP_CONFLICT);
            }

            $this->specialtyRepository->remove($specialty, true);

            return $this->json([
                'success' => true,
                'message' => 'Spécialité supprimée avec succès'
            ], Response::HTTP_OK);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Erreur lors de la suppression de la spécialité',
                'error' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/{id}/toggle', name: 'toggle', methods: ['PUT'], requirements: ['id' => '\d+'])]
    public function toggle(Specialty $specialty): JsonResponse
    {
        try {
            $specialty->setIsActive(!$specialty->isActive());
            $this->specialtyRepository->save($specialty, true);

            $status = $specialty->isActive() ? 'activée' : 'désactivée';

            return $this->json([
                'success' => true,
                'message' => "Spécialité {$status} avec succès",
                'data' => $specialty
            ], Response::HTTP_OK, [], ['groups' => ['specialty:read']]);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Erreur lors du changement de statut de la spécialité',
                'error' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/active', name: 'active', methods: ['GET'])]
    public function getActiveSpecialties(): JsonResponse
    {
        try {
            $specialties = $this->specialtyRepository->findActive();

            return $this->json([
                'success' => true,
                'data' => $specialties,
                'total' => count($specialties)
            ], Response::HTTP_OK, [], ['groups' => ['specialty:read']]);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des spécialités actives',
                'error' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }


    #[Route('/categories', name: 'categories', methods: ['GET'])]
    public function getCategories(): JsonResponse
    {
        try {
            $categories = $this->specialtyRepository->getDistinctCategories();

            return $this->json([
                'success' => true,
                'data' => $categories,
                'total' => count($categories)
            ], Response::HTTP_OK);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des catégories',
                'error' => $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
