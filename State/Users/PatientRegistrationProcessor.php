<?php

namespace App\State\Users;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\DTO\User\PatientRegistrationDTO;
use App\Entity\User;
use App\Entity\Patient;
use App\Entity\Role;
use App\Repository\CityRepository;
use App\Repository\CountryRepository;
use App\Repository\RoleRepository;
use App\Service\EmailService;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class PatientRegistrationProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private CityRepository $cityRepository,
        private CountryRepository $countryRepository,
        private RoleRepository $roleRepository,
        private EmailService $emailService,
        private ApiResponseService $apiResponseService
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        if (!$data instanceof PatientRegistrationDTO) {
            throw new BadRequestHttpException('Données d\'inscription invalides');
        }

        // Vérifier si l'email existe déjà
        $existingUser = $this->entityManager->getRepository(User::class)
            ->findOneBy(['email' => $data->email]);

        if ($existingUser) {
            throw new BadRequestHttpException('Cette adresse email est déjà utilisée par un autre compte');
        }

        // Créer l'utilisateur patient
        $user = new User();
        $user->setEmail($data->email);
        $user->setFirstName($data->firstName);
        $user->setLastName($data->lastName);
        $user->setPhone($data->phone);
        $user->setAddress($data->address);
        $user->setPostalCode($data->postalCode);
        $user->setPreferredLanguage($data->preferredLanguage ?? 'fr');

        // Hasher le mot de passe
        $hashedPassword = $this->passwordHasher->hashPassword($user, $data->password);
        $user->setPassword($hashedPassword);

        // Gérer les relations géographiques
        if ($data->cityId) {
            $city = $this->cityRepository->find($data->cityId);
            if (!$city) {
                throw new NotFoundHttpException('La ville spécifiée n\'existe pas');
            }
            $user->setCity($city);
            $user->setCountry($city->getCountry());
        }

        // Assigner le rôle patient
        $patientRole = $this->roleRepository->findOneBy(['name' => 'ROLE_PATIENT']);
        if (!$patientRole) {
            throw new BadRequestHttpException('Le rôle patient n\'est pas configuré dans le système');
        }
        $user->setRole($patientRole);

        // Définir les propriétés de base
        $user->setIsActive(false); // Sera activé après confirmation email

        // Générer token de confirmation
        $confirmationToken = bin2hex(random_bytes(32));
        $user->setConfirmationToken($confirmationToken);

        // Créer le profil patient pour les données spécifiques
        $patient = new Patient();
        $patient->setUser($user);

        // Bio basique pour les patients
        $patient->setBio('Nouvelle patiente inscrite sur la plateforme NalaCare');

        $user->setPatient($patient);

        // Persister en base
        $this->entityManager->persist($user);
        $this->entityManager->persist($patient);
        $this->entityManager->flush();

        // Envoyer email de confirmation
        $this->emailService->sendPatientRegistrationConfirmation($user, $confirmationToken);

        // Retourner une réponse JSON de succès
        return $this->apiResponseService->success(
            ['userId' => $user->getId(), 'email' => $user->getEmail()],
            'patient_registration_success',
            201
        );
    }
}
