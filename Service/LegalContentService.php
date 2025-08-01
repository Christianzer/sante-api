<?php

namespace App\Service;

use App\Entity\LegalContent;
use App\Repository\LegalContentRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Service de gestion des contenus légaux pour l'application NalaCare
 */
class LegalContentService
{
    public function __construct(
        private LegalContentRepository $legalContentRepository,
        private EntityManagerInterface $entityManager
    ) {}

    /**
     * Récupère le contenu légal actif par type
     */
    public function getActiveContentByType(string $type): ?LegalContent
    {
        if (!in_array($type, LegalContent::TYPES)) {
            throw new \InvalidArgumentException("Type de contenu invalide: {$type}");
        }

        return $this->legalContentRepository->findActiveByType($type);
    }

    /**
     * Récupère tous les contenus légaux actifs
     */
    public function getAllActiveContents(): array
    {
        return $this->legalContentRepository->findAllActive();
    }

    /**
     * Récupère tous les contenus légaux groupés par type
     */
    public function getContentsGroupedByType(): array
    {
        return $this->legalContentRepository->findAllGroupedByType();
    }

    /**
     * Crée un nouveau contenu légal
     */
    public function createContent(string $type, string $title, string $content, string $version): LegalContent
    {
        if (!in_array($type, LegalContent::TYPES)) {
            throw new \InvalidArgumentException("Type de contenu invalide: {$type}");
        }

        if ($this->legalContentRepository->versionExists($type, $version)) {
            throw new \InvalidArgumentException("La version {$version} existe déjà pour le type {$type}");
        }

        $legalContent = new LegalContent();
        $legalContent->setContentType($type)
            ->setTitle($title)
            ->setContent($content)
            ->setVersion($version);

        $this->entityManager->persist($legalContent);
        $this->entityManager->flush();

        return $legalContent;
    }

    /**
     * Met à jour un contenu légal existant
     */
    public function updateContent(
        LegalContent $legalContent,
        ?string $title = null,
        ?string $content = null,
        ?string $version = null
    ): LegalContent {
        if ($title !== null) {
            $legalContent->setTitle($title);
        }

        if ($content !== null) {
            $legalContent->setContent($content);
        }

        if ($version !== null) {
            if ($this->legalContentRepository->versionExists(
                $legalContent->getContentType(),
                $version,
                $legalContent->getId()
            )) {
                throw new \InvalidArgumentException(
                    "La version {$version} existe déjà pour le type {$legalContent->getContentType()}"
                );
            }
            $legalContent->setVersion($version);
        }

        $this->entityManager->flush();

        return $legalContent;
    }

    /**
     * Publie un contenu légal (le rend actif)
     */
    public function publishContent(LegalContent $legalContent): LegalContent
    {
        if (!$legalContent->canBePublished()) {
            throw new \InvalidArgumentException(
                'Le contenu ne peut pas être publié (titre, contenu ou version manquant)'
            );
        }

        // Désactiver toutes les autres versions de ce type
        $this->legalContentRepository->deactivateAllByType($legalContent->getContentType());

        // Activer cette version
        $legalContent->setIsActive(true);
        $this->entityManager->flush();

        return $legalContent;
    }

    /**
     * Désactive un contenu légal
     */
    public function unpublishContent(LegalContent $legalContent): LegalContent
    {
        $legalContent->setIsActive(false);
        $this->entityManager->flush();

        return $legalContent;
    }

    /**
     * Supprime définitivement un contenu légal
     */
    public function deleteContent(LegalContent $legalContent): void
    {
        $this->entityManager->remove($legalContent);
        $this->entityManager->flush();
    }

    /**
     * Récupère la dernière version d'un type de contenu
     */
    public function getLatestVersionByType(string $type): ?LegalContent
    {
        if (!in_array($type, LegalContent::TYPES)) {
            throw new \InvalidArgumentException("Type de contenu invalide: {$type}");
        }

        return $this->legalContentRepository->findLatestByType($type);
    }

    /**
     * Récupère toutes les versions d'un type de contenu
     */
    public function getAllVersionsByType(string $type): array
    {
        if (!in_array($type, LegalContent::TYPES)) {
            throw new \InvalidArgumentException("Type de contenu invalide: {$type}");
        }

        return $this->legalContentRepository->findAllVersionsByType($type);
    }

    /**
     * Vérifie si une version existe pour un type donné
     */
    public function versionExists(string $type, string $version, ?int $excludeId = null): bool
    {
        return $this->legalContentRepository->versionExists($type, $version, $excludeId);
    }

    /**
     * Récupère les statistiques des contenus légaux
     */
    public function getStatistics(): array
    {
        return $this->legalContentRepository->getStatistics();
    }

    /**
     * Initialise les contenus légaux par défaut pour NalaCare
     */
    public function initializeDefaultContents(): void
    {
        $defaultContents = [
            [
                'type' => LegalContent::TYPE_TERMS,
                'title' => 'Conditions générales d\'utilisation - NalaCare',
                'content' => $this->getDefaultTermsContent(),
                'version' => '1.0'
            ],
            [
                'type' => LegalContent::TYPE_PRIVACY,
                'title' => 'Politique de confidentialité - NalaCare',
                'content' => $this->getDefaultPrivacyContent(),
                'version' => '1.0'
            ],
            [
                'type' => LegalContent::TYPE_ABOUT,
                'title' => 'À propos de NalaCare',
                'content' => $this->getDefaultAboutContent(),
                'version' => '1.0'
            ]
        ];

        foreach ($defaultContents as $contentData) {
            // Vérifier si le contenu existe déjà
            $existing = $this->legalContentRepository->findActiveByType($contentData['type']);
            if (!$existing) {
                $content = $this->createContent(
                    $contentData['type'],
                    $contentData['title'],
                    $contentData['content'],
                    $contentData['version']
                );
                $this->publishContent($content);
            }
        }
    }

    /**
     * Contenu par défaut des conditions générales d'utilisation
     */
    private function getDefaultTermsContent(): string
    {
        return "# Conditions générales d'utilisation - NalaCare

## 1. Objet
NalaCare est une application mobile de mise en relation entre les patientes et les sage-femmes agréées pour des suivis postnatals à domicile.

## 2. Acceptation des conditions
En utilisant l'application NalaCare, vous acceptez pleinement et sans réserve les présentes conditions générales d'utilisation.

## 3. Services proposés
L'application permet :
- La recherche géolocalisée de sage-femmes agréées
- La prise de rendez-vous pour des consultations postnatales à domicile
- La messagerie sécurisée entre patientes et sage-femmes
- La gestion des rendez-vous et des disponibilités

## 4. Inscription et compte utilisateur
### Pour les patientes :
- L'inscription est gratuite
- Les informations fournies doivent être exactes et à jour

### Pour les sage-femmes :
- L'inscription nécessite un numéro INAMI valide
- Un abonnement mensuel ou annuel est requis après la période d'essai de 2 mois

## 5. Responsabilités
### NalaCare s'engage à :
- Fournir une plateforme sécurisée
- Protéger les données personnelles conformément au RGPD
- Faciliter la mise en relation

### Les utilisateurs s'engagent à :
- Utiliser l'application de manière responsable
- Respecter les autres utilisateurs
- Fournir des informations exactes

## 6. Tarification
- L'utilisation pour les patientes est gratuite
- Les sage-femmes paient un abonnement après la période d'essai
- Les tarifs sont affichés dans l'application

## 7. Protection des données
Vos données personnelles sont protégées conformément à notre politique de confidentialité.

## 8. Modification des conditions
Ces conditions peuvent être modifiées à tout moment. Les utilisateurs seront informés des changements.

## 9. Contact
Pour toute question : support@nalacare.com

Date de dernière mise à jour : " . date('d/m/Y');
    }

    /**
     * Contenu par défaut de la politique de confidentialité
     */
    private function getDefaultPrivacyContent(): string
    {
        return "# Politique de confidentialité - NalaCare

## 1. Introduction
NalaCare s'engage à protéger votre vie privée et vos données personnelles conformément au Règlement Général sur la Protection des Données (RGPD).

## 2. Responsable du traitement
Sanga Coulibaly
Application NalaCare

## 3. Données collectées
### Pour les patientes :
- Nom, prénom, adresse
- Numéro de téléphone
- Informations sur l'accouchement et le post-partum
- Données de localisation (pour la recherche de sage-femmes)

### Pour les sage-femmes :
- Informations professionnelles (nom, prénom, numéro INAMI)
- Adresse et zone d'intervention
- Spécialités et langues parlées
- Données de paiement pour l'abonnement

## 4. Finalités du traitement
- Mise en relation entre patientes et sage-femmes
- Gestion des rendez-vous
- Communication via la messagerie intégrée
- Amélioration de nos services

## 5. Base légale
- Exécution du contrat de service
- Intérêt légitime pour l'amélioration des services
- Consentement pour certaines fonctionnalités

## 6. Conservation des données
Les données sont conservées pendant la durée nécessaire aux finalités pour lesquelles elles ont été collectées, conformément aux obligations légales.

## 7. Vos droits
Vous disposez des droits suivants :
- Droit d'accès à vos données
- Droit de rectification
- Droit à l'effacement
- Droit à la portabilité
- Droit d'opposition

## 8. Sécurité
Nous mettons en place des mesures techniques et organisationnelles appropriées pour protéger vos données.

## 9. Cookies et technologies similaires
L'application utilise des technologies nécessaires à son fonctionnement.

## 10. Contact
Pour exercer vos droits ou pour toute question : privacy@nalacare.com

Date de dernière mise à jour : " . date('d/m/Y');
    }

    /**
     * Contenu par défaut de la page à propos
     */
    private function getDefaultAboutContent(): string
    {
        return "# À propos de NalaCare

## Notre mission
NalaCare facilite l'accès aux soins postnatals à domicile en mettant en relation les jeunes mamans avec des sage-femmes agréées dans leur région.

## Comment ça marche ?

### Pour les patientes :
1. **Inscrivez-vous** gratuitement sur l'application
2. **Recherchez** une sage-femme près de chez vous
3. **Prenez rendez-vous** en quelques clics
4. **Communiquez** de manière sécurisée
5. **Recevez des soins** de qualité à domicile

### Pour les sage-femmes :
1. **Inscrivez-vous** avec votre numéro INAMI
2. **Profitez** de 2 mois d'essai gratuits
3. **Gérez** vos disponibilités et spécialités
4. **Recevez** des demandes de rendez-vous
5. **Développez** votre patientèle

## Nos valeurs
- **Sécurité** : Protection des données personnelles
- **Qualité** : Sage-femmes agréées et vérifiées
- **Accessibilité** : Service disponible en français, anglais et néerlandais
- **Proximité** : Soins à domicile dans votre région

## Fonctionnalités principales
- Recherche géolocalisée avec filtres avancés
- Prise de rendez-vous en temps réel
- Messagerie sécurisée intégrée
- Gestion complète des disponibilités
- Notifications automatiques
- Interface multilingue

## Contact
- **Email** : contact@nalacare.com
- **Support** : support@nalacare.com

## Développé avec ❤️
NalaCare est développé pour améliorer l'accompagnement postnatal et faciliter l'accès aux soins de qualité.

Version de l'application : 1.0
Date de dernière mise à jour : " . date('d/m/Y');
    }
}
