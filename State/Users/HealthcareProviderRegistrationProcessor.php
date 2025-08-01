<?php

namespace App\State\Users;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\DTO\User\ClinicianRegistrationDTO;
use App\Entity\User;
use App\Entity\Clinician;
use App\Entity\Role;
use App\Repository\CityRepository;
use App\Repository\CountryRepository;
use App\Repository\RoleRepository;
use App\Service\EmailService;
use App\Service\ApiResponseService;
use Symfony\Contracts\Translation\TranslatorInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class HealthcareProviderRegistrationProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private CityRepository $cityRepository,
        private CountryRepository $countryRepository,
        private RoleRepository $roleRepository,
        private EmailService $emailService,
        private TranslatorInterface $translator,
        private ApiResponseService $apiResponseService
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        if (!$data instanceof ClinicianRegistrationDTO) {
            throw new BadRequestHttpException(
                $this->translator->trans('validation.field_invalid', [], 'messages', 'fr')
            );
        }

        // Vérifier si l'email existe déjà
        $existingUser = $this->entityManager->getRepository(User::class)
            ->findOneBy(['email' => $data->email]);
        
        if ($existingUser) {
            throw new BadRequestHttpException(
                $this->translator->trans('validation.email_already_exists', [], 'messages', 'fr')
            );
        }

        // Vérifier si le numéro professionnel existe déjà
        $existingClinician = $this->entityManager->getRepository(Clinician::class)
            ->findOneBy(['inamiNumber' => $data->professionalId]);
        
        if ($existingClinician) {
            throw new BadRequestHttpException(
                'Ce numéro d\'identification professionnelle est déjà utilisé par un autre professionnel'
            );
        }

        // Créer l'utilisateur clinician
        $user = new User();
        $user->setEmail($data->email);
        $user->setFirstName($data->firstName);
        $user->setLastName($data->lastName);
        $user->setPhone($data->phone);
        $user->setAddress($data->address);
        $user->setPostalCode($data->postalCode);
        $user->setPreferredLanguage($data->preferredLanguage);

        // Hasher le mot de passe
        $hashedPassword = $this->passwordHasher->hashPassword($user, $data->password);
        $user->setPassword($hashedPassword);

        // Gérer les relations géographiques
        if ($data->cityId) {
            $city = $this->cityRepository->find($data->cityId);
            if (!$city) {
                throw new NotFoundHttpException(
                    $this->translator->trans('validation.city_not_found', [], 'messages', 'fr')
                );
            }
            $user->setCity($city);
            $user->setCountry($city->getCountry());
        }

        // Assigner le rôle prestataire de soins
        $providerRole = $this->roleRepository->findOneBy(['name' => 'ROLE_PROVIDER']);
        if (!$providerRole) {
            throw new BadRequestHttpException(
                'Le rôle prestataire de soins n\'est pas configuré dans le système'
            );
        }
        $user->setRole($providerRole);

        // Créer le profil clinician
        $clinician = new Clinician();
        $clinician->setUser($user);
        
        // Données spécifiques au clinician
        $clinician->setInamiNumber($data->professionalId);
        $clinician->setLanguages($data->languages);
        $clinician->setSpecialties($data->specialties);

        // Bio par défaut
        $clinician->setBio('Nouveau prestataire de soins inscrit sur NalaCare');
        
        // Le compte commence en attente de vérification
        $clinician->setIsVerified(false);
        $clinician->setAcceptingNewPatients(true);
        $user->setIsActive(false); // Activé après vérification
        
        $user->setClinician($clinician);

        // Persister en base
        $this->entityManager->persist($user);
        $this->entityManager->persist($clinician);
        $this->entityManager->flush();

        // Envoyer les emails de notification
        try {
            $this->emailService->sendHealthcareProviderRegistrationConfirmation($user);
            $this->emailService->sendAdminNewRegistrationNotification($user);
        } catch (\Exception $e) {
            // Log l'erreur mais ne pas faire échouer l'inscription
            error_log('Erreur envoi email inscription: ' . $e->getMessage());
        }

        // Retourner une réponse JSON de succès
        return $this->apiResponseService->success(
            ['userId' => $user->getId(), 'email' => $user->getEmail()],
            'healthcare_provider_registration_success',
            201
        );
    }
}