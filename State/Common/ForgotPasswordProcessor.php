<?php

namespace App\State\Common;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\DTO\Auth\ForgotPasswordDTO;
use App\Entity\User;
use App\Service\ApiResponseService;
use App\Service\EmailService;
use Symfony\Contracts\Translation\TranslatorInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class ForgotPasswordProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EmailService $emailService,
        private ApiResponseService $apiResponseService,
        private TranslatorInterface $translator
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        if (!$data instanceof ForgotPasswordDTO) {
            throw new BadRequestHttpException(
                $this->translator->trans('validation.field_invalid', [], 'messages', 'fr')
            );
        }

        // Vérifier le captcha si fourni
        if ($data->captchaToken && !$this->verifyCaptcha($data->captchaToken)) {
            throw new BadRequestHttpException(
                $this->translator->trans('validation.captcha_invalid', [], 'messages', $data->language)
            );
        }

        try {
            // Rechercher l'utilisateur par email
            $user = $this->entityManager->getRepository(User::class)
                ->findOneBy(['email' => $data->email]);

            // Toujours renvoyer la même réponse pour éviter l'énumération d'emails
            $responseMessage = $this->translator->trans(
                'password_reset_sent', 
                ['%email%' => $data->email],
                'messages',
                $data->language
            ) ?: 'Si cette adresse email existe dans notre système, vous recevrez un lien de réinitialisation dans quelques minutes.';

            if ($user) {
                // Vérifier que le compte est actif
                if (!$user->getIsActive()) {
                    // Ne pas révéler que le compte est désactivé
                    return $this->apiResponseService->success(
                        ['message' => $responseMessage],
                        $responseMessage,
                        200
                    );
                }

                // Vérifier les limites de fréquence (max 3 demandes par heure)
                if ($this->isRateLimited($user)) {
                    throw new BadRequestHttpException(
                        'Trop de demandes de réinitialisation. Veuillez attendre avant de refaire une demande.'
                    );
                }

                // Générer un token de réinitialisation
                $resetToken = $this->generateSecureToken();
                $expiresAt = new \DateTime('+1 hour'); // Token valide 1 heure

                // Sauvegarder le token (vous pourriez créer une entité PasswordResetToken)
                $user->setPasswordResetToken($resetToken);
                $user->setPasswordResetExpiresAt($expiresAt);
                $user->setPasswordResetRequestedAt(new \DateTime());

                // Incrémenter le compteur de demandes
                $currentCount = $user->getPasswordResetCount() ?? 0;
                $user->setPasswordResetCount($currentCount + 1);

                $this->entityManager->flush();

                // Envoyer l'email de réinitialisation
                try {
                    $this->emailService->sendPasswordResetEmail($user, $resetToken, $data);
                    
                    // Logger la demande pour sécurité
                    $this->logPasswordResetRequest($user);

                } catch (\Exception $e) {
                    // Logger l'erreur mais ne pas faire échouer la demande
                    error_log('Erreur envoi email reset password: ' . $e->getMessage());
                }
            }

            // Toujours renvoyer une réponse positive (même si l'email n'existe pas)
            return $this->apiResponseService->success(
                [
                    'message' => $responseMessage,
                    'email' => $data->email,
                    'language' => $data->language,
                    'estimatedDelivery' => '2-5 minutes',
                    'expiresIn' => '1 hour',
                    'nextSteps' => [
                        'Vérifiez votre boîte email et vos spams',
                        'Cliquez sur le lien de réinitialisation dans l\'email',
                        'Choisissez un nouveau mot de passe sécurisé',
                        'Connectez-vous avec votre nouveau mot de passe'
                    ]
                ],
                $responseMessage,
                200
            );

        } catch (BadRequestHttpException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new BadRequestHttpException(
                'Une erreur s\'est produite lors de la demande de réinitialisation: ' . $e->getMessage()
            );
        }
    }

    private function generateSecureToken(): string
    {
        // Générer un token sécurisé de 64 caractères
        return bin2hex(random_bytes(32));
    }

    private function isRateLimited(User $user): bool
    {
        $lastRequest = $user->getPasswordResetRequestedAt();
        $resetCount = $user->getPasswordResetCount() ?? 0;

        if (!$lastRequest) {
            return false;
        }

        // Limite: max 3 demandes par heure
        $oneHourAgo = new \DateTime('-1 hour');
        if ($lastRequest > $oneHourAgo && $resetCount >= 3) {
            return true;
        }

        // Reset le compteur si plus d'une heure s'est écoulée
        if ($lastRequest <= $oneHourAgo) {
            $user->setPasswordResetCount(0);
        }

        return false;
    }

    private function verifyCaptcha(string $captchaToken): bool
    {
        // Ici vous pourriez intégrer avec un service captcha (reCAPTCHA, hCaptcha, etc.)
        // Pour l'instant, on accepte tous les tokens non vides
        return !empty($captchaToken);
    }

    private function logPasswordResetRequest(User $user): void
    {
        $logData = [
            'user_id' => $user->getId(),
            'email' => $user->getEmail(),
            'timestamp' => (new \DateTime())->format('c')
        ];

        error_log('Password reset requested: ' . json_encode($logData));
    }
}