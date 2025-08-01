<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use OpenApi\Attributes as OA;

#[OA\Tag(name: 'Authentication')]
class SecurityController extends AbstractController
{
    #[Route('/api/auth/login', name: 'api_login', methods: ['POST'])]
    #[OA\Post(
        path: '/api/auth/login',
        summary: 'Connexion utilisateur',
        description: 'Authentifie un utilisateur et retourne un token JWT'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            type: 'object',
            required: ['username', 'password'],
            properties: [
                new OA\Property(property: 'username', type: 'string', format: 'email', example: 'user@example.com'),
                new OA\Property(property: 'password', type: 'string', format: 'password', example: 'motdepasse123')
            ]
        )
    )]
    #[OA\Response(
        response: 200,
        description: 'Connexion réussie',
        content: new OA\JsonContent(
            type: 'object',
            properties: [
                new OA\Property(property: 'token', type: 'string', example: 'eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9...'),
                new OA\Property(property: 'refresh_token', type: 'string', example: 'def502004a7d3456...'),
                new OA\Property(property: 'expires', type: 'integer', example: 1640995200)
            ]
        )
    )]
    #[OA\Response(
        response: 401,
        description: 'Identifiants incorrects',
        content: new OA\JsonContent(
            type: 'object',
            properties: [
                new OA\Property(property: 'code', type: 'integer', example: 401),
                new OA\Property(property: 'message', type: 'string', example: 'Invalid credentials.')
            ]
        )
    )]
    public function login(): JsonResponse
    {
        // Cette méthode ne sera jamais appelée car le firewall intercepte la requête
        // Elle sert uniquement pour la documentation OpenAPI
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }
}