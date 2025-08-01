<?php

namespace App\Controller;

use App\DTO\Auth\LoginDTO;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class AuthController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface      $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private JWTTokenManagerInterface    $jwtManager,
        private SerializerInterface         $serializer,
        private ValidatorInterface          $validator
    )
    {
    }

    #[Route('/api/auth/login', name: 'auth_login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        $content = $request->getContent();
        if (empty($content)) {
            throw new BadRequestHttpException('Request body cannot be empty');
        }

        try {
            $data = $this->serializer->deserialize($content, LoginDTO::class, 'json');
        } catch (\Exception $e) {
            throw new BadRequestHttpException('Invalid JSON format: ' . $e->getMessage());
        }

        // Validate the DTO
        $errors = $this->validator->validate($data);
        if (count($errors) > 0) {
            $errorMessages = [];
            foreach ($errors as $error) {
                $errorMessages[$error->getPropertyPath()] = $error->getMessage();
            }
            return new JsonResponse([
                'status' => 422,
                'message' => 'Validation errors',
                'errors' => $errorMessages
            ], 422);
        }

        // Rechercher l'utilisateur par email
        $user = $this->entityManager->getRepository(User::class)
            ->findOneBy(['email' => $data->email]);

        if (!$user) {
            throw new UnauthorizedHttpException(
                'Bearer',
                'Identifiants incorrects'
            );
        }

        // Vérifier le mot de passe
        if (!$this->passwordHasher->isPasswordValid($user, $data->password)) {
            throw new UnauthorizedHttpException(
                'Bearer',
                'Identifiants incorrects'
            );
        }

        // Vérifier que le compte est actif
        if (!$user->getIsActive()) {
            throw new UnauthorizedHttpException(
                'Bearer',
                'Votre compte est désactivé. Veuillez contacter l\'administration.'
            );
        }

        // Vérifier que le compte est vérifié (pour les professionnels de santé)
        if ($user->getUserType() === 'provider' && !$user->getIsVerified()) {
            throw new UnauthorizedHttpException(
                'Bearer',
                'Votre compte est en attente de vérification. Vous recevrez un email de confirmation une fois votre profil validé.'
            );
        }

        // Générer le token JWT
        $token = $this->jwtManager->create($user);

        // Mettre à jour les informations de connexion
        try {
            $this->updateLoginInfo($user, $data);
        } catch (\Exception $e) {
            // Log l'erreur mais continue
            error_log('Erreur mise à jour login info: ' . $e->getMessage());
        }

        // Préparer la réponse de connexion
        $response = [
            'token' => $token,
            'user' => [
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'firstName' => $user->getFirstName(),
                'lastName' => $user->getLastName(),
                'userType' => $user->getUserType(),
                'roles' => $user->getRoles(),
                'isActive' => $user->getIsActive(),
                'preferredLanguage' => $user->getPreferredLanguage(),
                'hasActiveSubscription' => false, // Simplified for now
            ],
        ];

        return new JsonResponse($response);
    }

    private function updateLoginInfo(User $user, LoginDTO $data): void
    {
        $user->setLastLoginAt(new \DateTime());

        // Mettre à jour la langue préférée si fournie
        if ($data->preferredLanguage !== 'fr') {
            $user->setPreferredLanguage($data->preferredLanguage);
        }

        // Incrémenter le compteur de connexions
        $currentCount = $user->getLoginCount() ?? 0;
        $user->setLoginCount($currentCount + 1);

        $this->entityManager->flush();
    }

    private function hasActiveSubscription(User $user): bool
    {
        if ($user->getUserType() !== 'provider') {
            return false;
        }

        $subscription = $this->entityManager->getRepository('App\\Entity\\Subscription')
            ->createQueryBuilder('s')
            ->where('s.user = :user')
            ->andWhere('s.status IN (:statuses)')
            ->setParameter('user', $user)
            ->setParameter('statuses', ['trialing', 'active'])
            ->getQuery()
            ->getOneOrNullResult();

        return $subscription !== null;
    }

    #[Route('/api/me', name: 'auth_me', methods: ['GET'])]
    public function me(): JsonResponse
    {
        $user = $this->getUser();

        if (!$user) {
            throw new UnauthorizedHttpException('', 'User not authenticated');
        }

        $userProfile = null;
        $profileData = null;

        // Récupérer les données du profil selon le type d'utilisateur
        if ($user->getUserType() === 'patient') {
            $userProfile = $this->entityManager->getRepository('App\\Entity\\Patient')
                ->findOneBy(['user' => $user]);
            if ($userProfile) {
                $profileData = [
                    'birthDate' => $userProfile->getBirthDate()?->format('Y-m-d'),
                    'latitude' => $userProfile->getLatitude(),
                    'longitude' => $userProfile->getLongitude(),
                    'bio' => $userProfile->getBio(),
                    'allergies' => $userProfile->getAllergies(),
                    'numberOfChildren' => $userProfile->getNumberOfChildren()
                ];
            }
        } elseif ($user->getUserType() === 'provider') {
            $userProfile = $this->entityManager->getRepository('App\\Entity\\Clinician')
                ->findOneBy(['user' => $user]);
            if ($userProfile) {
                $profileData = [
                    'birthDate' => $userProfile->getBirthDate()?->format('Y-m-d'),
                    'latitude' => $userProfile->getLatitude(),
                    'longitude' => $userProfile->getLongitude(),
                    'bio' => $userProfile->getBio(),
                    'inamiNumber' => $userProfile->getInamiNumber(),
                    'languages' => $userProfile->getLanguages(),
                    'specialties' => $userProfile->getSpecialties(),
                    'conventionalRates' => $userProfile->getConventionalRates(),
                    'experienceYears' => $userProfile->getExperienceYears(),
                    'acceptingNewPatients' => $userProfile->isAcceptingNewPatients(),
                    'isVerified' => $userProfile->isVerified(),
                    'verifiedAt' => $userProfile->getVerifiedAt()?->format('c')
                ];
            }
        }

        return $this->json([
            'status' => 200,
            'message' => 'Profil utilisateur récupéré avec succès',
            'timestamp' => (new \DateTime())->format('c'),
            'data' => [
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'firstName' => $user->getFirstName(),
                'lastName' => $user->getLastName(),
                'address' => $user->getAddress(),
                'postalCode' => $user->getPostalCode(),
                'phone' => $user->getPhone(),
                'profilePhoto' => $user->getProfilePhoto(),
                'isActive' => $user->getIsActive(),
                'preferredLanguage' => $user->getPreferredLanguage(),
                'userType' => $user->getUserType(),
                'roles' => $user->getRoles(),
                'createdAt' => $user->getCreatedAt()?->format('c'),
                'updatedAt' => $user->getUpdatedAt()?->format('c'),
                'lastLoginAt' => $user->getLastLoginAt()?->format('c'),
                'confirmedAt' => $user->getConfirmedAt()?->format('c'),
                'hasActiveSubscription' => $this->hasActiveSubscription($user),
                'city' => $user->getCity() ? [
                    'id' => $user->getCity()->getId(),
                    'name' => $user->getCity()->getName()
                ] : null,
                'country' => $user->getCountry() ? [
                    'id' => $user->getCountry()->getId(),
                    'name' => $user->getCountry()->getName(),
                    'code' => $user->getCountry()->getCode()
                ] : null,
                'profile' => $profileData
            ]
        ]);
    }
}
