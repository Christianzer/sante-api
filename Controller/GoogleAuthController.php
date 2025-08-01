<?php

namespace App\Controller;

use App\Service\GoogleCalendarService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/google-calendar', name: 'api_google_calendar_')]
class GoogleAuthController extends AbstractController
{
    public function __construct(
        private GoogleCalendarService $googleCalendarService,
        private EntityManagerInterface $entityManager
    ) {}

    #[Route('/auth-url', name: 'auth_url', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function getAuthUrl(): JsonResponse
    {
        $authUrl = $this->googleCalendarService->getAuthUrl();

        return new JsonResponse([
            'auth_url' => $authUrl
        ]);
    }

    #[Route('/callback', name: 'callback', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function handleCallback(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $code = $data['code'] ?? null;

        if (!$code) {
            return new JsonResponse(['error' => 'Code d\'autorisation manquant'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $token = $this->googleCalendarService->authenticate($code);

            if (isset($token['error'])) {
                return new JsonResponse(['error' => 'Erreur d\'authentification: ' . $token['error']], Response::HTTP_BAD_REQUEST);
            }

            // Sauvegarder le token pour l'utilisateur connecté
            $user = $this->getUser();
            $user->setGoogleAccessToken($token);
            $user->setGoogleCalendarEnabled(true);

            $this->entityManager->persist($user);
            $this->entityManager->flush();

            return new JsonResponse([
                'message' => 'Google Calendar connecté avec succès',
                'enabled' => true
            ]);

        } catch (\Exception $e) {
            return new JsonResponse(['error' => 'Erreur lors de l\'authentification: ' . $e->getMessage()], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    #[Route('/status', name: 'status', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function getStatus(): JsonResponse
    {
        $user = $this->getUser();

        return new JsonResponse([
            'enabled' => $user->isGoogleCalendarEnabled(),
            'has_token' => $user->getGoogleAccessToken() !== null
        ]);
    }

    #[Route('/disconnect', name: 'disconnect', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function disconnect(): JsonResponse
    {
        $user = $this->getUser();
        $user->setGoogleAccessToken(null);
        $user->setGoogleCalendarEnabled(false);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return new JsonResponse([
            'message' => 'Google Calendar déconnecté',
            'enabled' => false
        ]);
    }
}
