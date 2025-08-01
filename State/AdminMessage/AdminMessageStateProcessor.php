<?php

namespace App\State\AdminMessage;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\AdminMessage;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;

class AdminMessageStateProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private Security $security
    ) {
    }
    /**
     * @inheritDoc
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminMessage
    {
        if (!$data instanceof AdminMessage) {
            throw new \InvalidArgumentException('Expected AdminMessage entity');
        }

        $currentUser = $this->security->getUser();
        $isNewMessage = $data->getId() === null;

        if ($isNewMessage) {
            $data->setCreatedBy($currentUser);
            $data->setCreatedAt(new \DateTime());

            $this->logger->info('Admin message created', [
                'title' => $data->getTitle(),
                'target_type' => $data->getTargetType(),
                'created_by' => $currentUser->getEmail(),
                'priority' => $data->getPriority()
            ]);
        } else {
            // Vérification si le message peut être modifié
            if ($data->isIsSent()) {
                throw new \InvalidArgumentException('Impossible de modifier un message déjà envoyé');
            }

            $data->setUpdatedAt(new \DateTime());

            $this->logger->info('Admin message updated', [
                'message_id' => $data->getId(),
                'title' => $data->getTitle(),
                'updated_by' => $currentUser->getEmail()
            ]);
        }

        // Validation métier
        $this->validateBusinessRules($data);

        $this->entityManager->persist($data);
        $this->entityManager->flush();

        return $data;
    }


    private function validateBusinessRules(AdminMessage $message): void
    {
        // Validation de la date programmée
        if ($message->getScheduledAt() && $message->getScheduledAt() <= new \DateTime()) {
            throw new \InvalidArgumentException('La date de programmation doit être dans le futur');
        }

        // Validation du contenu selon la priorité
        if ($message->getPriority() === 'error' && strlen($message->getContent()) < 50) {
            throw new \InvalidArgumentException('Les messages d\'erreur doivent contenir au moins 50 caractères');
        }

        // Validation de la cohérence titre/contenu
        if (stripos($message->getContent(), $message->getTitle()) === false &&
            strlen($message->getTitle()) > 50) {
            throw new \InvalidArgumentException('Pour un titre long, le contenu doit mentionner le titre');
        }
    }
}
