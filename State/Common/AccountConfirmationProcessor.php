<?php

namespace App\State\Common;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\DTO\Auth\AccountConfirmationDTO;
use App\Entity\User;
use App\Service\ApiResponseService;
use App\Service\EmailService;
use Symfony\Contracts\Translation\TranslatorInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Psr\Log\LoggerInterface;

class AccountConfirmationProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EmailService           $emailService,
        private ApiResponseService     $apiResponseService,
        private TranslatorInterface    $translator,
        private ValidatorInterface     $validator,
        private ?LoggerInterface       $logger = null
    )
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        if (!$data instanceof AccountConfirmationDTO) {
            throw new BadRequestHttpException(
                $this->translator->trans('validation.field_invalid')
            );
        }

        // Debug: Vérifier les données reçues
        $this->logger?->info('Données reçues dans le processor', [
            'confirmationToken' => $data->confirmationToken,
            'data_class' => get_class($data)
        ]);

        // Valider les données d'entrée
        $violations = $this->validator->validate($data);
        if (count($violations) > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $field = $violation->getPropertyPath();
                if (!isset($errors[$field])) {
                    $errors[$field] = [];
                }
                $errors[$field][] = $violation->getMessage();
            }

            $this->logger?->error('Erreurs de validation', [
                'violations' => $errors,
                'token_recu' => $data->confirmationToken
            ]);

            return $this->apiResponseService->error(
                'Les données fournies sont invalides',
                422,
                $errors
            );
        }

        // Vérifier que le token n'est pas null
        if (empty($data->confirmationToken)) {
            return $this->apiResponseService->error(
                'Le token de confirmation est obligatoire',
                400,
                [
                    'confirmationToken' => ['Le token est obligatoire']
                ]
            );
        }

        try {
            // Rechercher l'utilisateur par token de confirmation uniquement
            $user = $this->findUserByToken($data->confirmationToken);

            if (!$user) {
                throw new NotFoundHttpException(
                    $this->translator->trans('validation.token_invalid', [], 'messages', 'fr')
                );
            }

            // Vérifier que le token n'a pas expiré
            if ($this->isTokenExpired($user)) {
                throw new BadRequestHttpException(
                    $this->translator->trans('validation.token_expired', [], 'messages', 'fr')
                );
            }

            // Vérifier que le compte n'est pas déjà confirmé
            if ($this->isAccountAlreadyConfirmed($user)) {
                return $this->apiResponseService->success(
                    [
                        'message' => 'Votre compte est déjà confirmé'
                    ],
                    'Compte déjà confirmé',
                    200
                );
            }

            // Confirmer le compte
            $this->confirmAccount($user);

            // Envoyer les emails de bienvenue
            $this->sendWelcomeEmails($user);

            // Préparer la réponse
            $responseData = [
                'message' => $this->getConfirmationMessage($user, 'fr')
            ];

            return $this->apiResponseService->success(
                $responseData,
                'Compte confirmé avec succès',
                200
            );

        } catch (BadRequestHttpException|NotFoundHttpException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new BadRequestHttpException(
                'Une erreur s\'est produite lors de la confirmation: ' . $e->getMessage()
            );
        }
    }

    private function findUserByToken(string $token): ?User
    {
        return $this->entityManager->getRepository(User::class)
            ->findOneBy([
                'confirmationToken' => $token
            ]);
    }

    private function isTokenExpired(User $user): bool
    {
        // Plus de vérification d'expiration car le champ a été supprimé
        // Les tokens sont maintenant valides indéfiniment jusqu'à utilisation
        return false;
    }

    private function isAccountAlreadyConfirmed(User $user): bool
    {
        // Vérifier si le token de confirmation existe encore
        // Si pas de token, le compte est déjà confirmé
        return empty($user->getConfirmationToken());
    }

    private function confirmAccount(User $user): void
    {
        // Activer le compte si c'est un patient
        if ($user->getUserType() === 'patient') {
            $user->setIsActive(true);
        }

        // Pour les professionnels de santé, activer seulement si déjà vérifié par l'admin
        if ($user->getUserType() === 'provider' && $user->getIsVerified()) {
            $user->setIsActive(true);
        }

        // Supprimer le token de confirmation
        $user->setConfirmationToken(null);
        
        // Marquer la date de confirmation si la méthode existe
        if (method_exists($user, 'setConfirmedAt')) {
            $user->setConfirmedAt(new \DateTime());
        }

        $this->entityManager->flush();
    }

    private function sendWelcomeEmails(User $user): void
    {
        try {
            // Email de bienvenue principal avec langue par défaut
            $this->emailService->sendWelcomeEmail($user, $user->getPreferredLanguage() ?? 'fr');

            // Email spécifique selon le type d'utilisateur
            if ($user->getUserType() === 'patient') {
                $this->emailService->sendPatientWelcomeGuide($user);
            } elseif ($user->getUserType() === 'provider') {
                if ($user->getIsVerified()) {
                    $this->emailService->sendProviderWelcomeGuide($user);
                } else {
                    $this->emailService->sendProviderVerificationPendingEmail($user);
                }
            }

        } catch (\Exception $e) {
            // Logger l'erreur mais ne pas faire échouer la confirmation
            $this->logger?->warning('Erreur envoi emails de bienvenue', [
                'user_id' => $user->getId(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    private function getConfirmationMessage(User $user, string $language): string
    {
        if ($user->getUserType() === 'patient') {
            return $this->translator->trans('patient_account_confirmed', [], 'messages', $language) ?:
                'Félicitations ! Votre compte patient a été confirmé. Vous pouvez maintenant accéder à toutes les fonctionnalités.';
        }

        if ($user->getUserType() === 'provider') {
            if ($user->getIsVerified()) {
                return $this->translator->trans('provider_account_confirmed', [], 'messages', $language) ?:
                    'Votre compte professionnel a été confirmé. Vous pouvez maintenant commencer à utiliser la plateforme.';
            } else {
                return $this->translator->trans('provider_email_confirmed_pending_verification', [], 'messages', $language) ?:
                    'Votre email a été confirmé. Votre profil professionnel est en cours de vérification par notre équipe.';
            }
        }

        return 'Votre compte a été confirmé avec succès.';
    }
}
