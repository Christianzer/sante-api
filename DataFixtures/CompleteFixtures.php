<?php

namespace App\DataFixtures;

use App\Entity\AdminMessage;
use App\Entity\Country;
use App\Entity\City;
use App\Entity\LegalContent;
use App\Entity\Payment;
use App\Entity\Role;
use App\Entity\Specialty;
use App\Entity\Subscription;
use App\Entity\SupportTicket;
use App\Entity\User;
use App\Entity\Patient;
use App\Entity\Clinician;
use App\Entity\Appointment;
use App\Entity\UserReport;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;


class CompleteFixtures extends Fixture
{
    private UserPasswordHasherInterface $passwordHasher;

    public function __construct(UserPasswordHasherInterface $passwordHasher)
    {
        $this->passwordHasher = $passwordHasher;
    }

    public function load(ObjectManager $manager): void
    {
        // 1. Create base data
        $roles = $this->createRoles($manager);
        $country = $this->createCountry($manager);
        $this->createLegalContent($manager);
        $city = $this->createCity($manager, $country);

        $manager->flush();

        // 2. Create users by role
        $admin = $this->createAdminUser($manager, $roles['admin'], $city, $country);
        $patients = $this->createPatients($manager, $roles['patient'], $city, $country);
        $providers = $this->createProviders($manager, $roles['provider'], $city, $country);

        $manager->flush();

        // 3. Create appointments
        $patientObjects = $manager->getRepository(Patient::class)->findAll();
        $this->createAppointments($manager, $patientObjects, $providers);
        $this->CreateAdminMessage($manager, $roles['admin'], $city, $country);

        $manager->flush();


        // 4. Create additional data
        $this->createUserReport($manager);
        $this->createSupportTicket($manager);
        //$this->createSubscription($manager);
        //$this->createPayments($manager);

        $manager->flush();

    }

    private function createRoles(ObjectManager $manager): array
    {
        $adminRole = new Role();
        $adminRole->setName('ROLE_ADMIN');
        $adminRole->setDescription('Administrator');
        $manager->persist($adminRole);

        $patientRole = new Role();
        $patientRole->setName('ROLE_PATIENT');
        $patientRole->setDescription('Patient');
        $manager->persist($patientRole);

        $providerRole = new Role();
        $providerRole->setName('ROLE_PROVIDER');
        $providerRole->setDescription('Healthcare Provider');
        $manager->persist($providerRole);

        return [
            'admin' => $adminRole,
            'patient' => $patientRole,
            'provider' => $providerRole
        ];
    }

    private function createCountry(ObjectManager $manager): Country
    {
        $country = new Country();
        $country->setName('Belgium');
        $country->setCode('BE');
        $country->setIso3('BEL');
        $country->setPhoneCode('+32');
        $country->setIsActive(true);
        $manager->persist($country);

        return $country;
    }

    private function createCity(ObjectManager $manager, Country $country): City
    {
        $city = new City();
        $city->setName('Brussels');
        $city->setCountry($country);
        $city->setIsActive(true);
        $manager->persist($city);

        return $city;
    }

    private function createAdminUser(ObjectManager $manager, Role $role, City $city, Country $country): User
    {
        $admin = new User();
        $admin->setEmail('admin@nalacare.com');
        $admin->setPassword($this->passwordHasher->hashPassword($admin, 'Test123!'));
        $admin->setFirstName('Admin');
        $admin->setLastName('User');
        $admin->setAddress('Admin Street 1');
        $admin->setPostalCode('1000');
        $admin->setPhone('+32123456789');
        $admin->setPreferredLanguage('fr');
        $admin->setIsActive(true);
        $admin->setRole($role);
        $admin->setCity($city);
        $admin->setCountry($country);
        $admin->setConfirmedAt(new \DateTime());
        $admin->setCreatedAt(new \DateTime());
        $admin->setUpdatedAt(new \DateTime());
        $manager->persist($admin);

        return $admin;
    }

    private function CreateAdminMessage(ObjectManager $manager, Role $role, City $city, Country $country): void{

        $admin = new User();
        $admin->setEmail('aka@nalacare.com');
        $admin->setPassword($this->passwordHasher->hashPassword($admin, '12345'));
        $admin->setFirstName('Admin');
        $admin->setLastName('User');
        $admin->setAddress('Admin Street 1');
        $admin->setPostalCode('1000');
        $admin->setPhone('+32123456789');
        $admin->setPreferredLanguage('fr');
        $admin->setIsActive(true);
        $admin->setRole($role);
        $admin->setCity($city);
        $admin->setCountry($country);
        $admin->setConfirmedAt(new \DateTime());
        $admin->setCreatedAt(new \DateTime());
        $admin->setUpdatedAt(new \DateTime());
        $manager->persist($admin);


        // Message 1 - Brouillon
        $message1 = new AdminMessage();
        $message1->setTitle('Bienvenue sur NalaCare');
        $message1->setContent('Nous sommes ravis de vous accueillir sur notre plateforme. Découvrez tous nos services pour un suivi postnatal de qualité.');
        $message1->setTargetType('all');
        $message1->setCreatedBy($admin);
        $message1->setPriority('info');
        $message1->setIsActive(true);
        $message1->setIsSent(false);
        $manager->persist($message1);

        // Message 2 - Envoyé
        $message2 = new AdminMessage();
        $message2->setTitle('Mise à jour de nos conditions d\'utilisation');
        $message2->setContent('Nous avons mis à jour nos conditions d\'utilisation. Veuillez prendre connaissance des nouveaux termes qui entrent en vigueur le 1er janvier.');
        $message2->setTargetType('all');
        $message2->setCreatedBy($admin);
        $message2->setPriority('warning');
        $message2->setIsActive(true);
        $message2->setIsSent(true);
        $message2->setSentAt(new \DateTime('-1 week'));
        $message2->setRecipientsCount(150);
        $message2->setSentCount(148);
        $manager->persist($message2);

        // Message 3 - Pour les sage-femmes seulement
        $message3 = new AdminMessage();
        $message3->setTitle('Nouvelle fonctionnalité de planning');
        $message3->setContent('Une nouvelle fonctionnalité de gestion de planning avancée est maintenant disponible dans votre tableau de bord. Elle vous permet de mieux organiser vos rendez-vous et d\'optimiser votre temps.');
        $message3->setTargetType('midwives');
        $message3->setCreatedBy($admin);
        $message3->setPriority('success');
        $message3->setIsActive(true);
        $message3->setIsSent(true);
        $message3->setSentAt(new \DateTime('-3 days'));
        $message3->setRecipientsCount(25);
        $message3->setSentCount(25);
        $manager->persist($message3);

        // Message 4 - Programmé
        $message4 = new AdminMessage();
        $message4->setTitle('Maintenance programmée du système');
        $message4->setContent('Une maintenance du système aura lieu ce weekend de 2h à 6h du matin. Durant cette période, l\'application pourrait être temporairement indisponible.');
        $message4->setTargetType('all');
        $message4->setCreatedBy($admin);
        $message4->setPriority('warning');
        $message4->setIsActive(true);
        $message4->setIsSent(false);
        $message4->setScheduledAt(new \DateTime('+2 days'));
        $manager->persist($message4);

        // Message 5 - Urgent (erreur)
        $message5 = new AdminMessage();
        $message5->setTitle('Problème technique résolu');
        $message5->setContent('Le problème technique rencontré hier soir a été entièrement résolu. Toutes les fonctionnalités de l\'application sont maintenant opérationnelles. Nous nous excusons pour la gêne occasionnée et vous remercions de votre patience.');
        $message5->setTargetType('all');
        $message5->setCreatedBy($admin);
        $message5->setPriority('error');
        $message5->setIsActive(true);
        $message5->setIsSent(true);
        $message5->setSentAt(new \DateTime('-2 days'));
        $message5->setRecipientsCount(200);
        $message5->setSentCount(195);
        $manager->persist($message5);

        $manager->flush();

    }

    private function createPatients(ObjectManager $manager, Role $role, City $city, Country $country): array
    {
        $patientsData = [
            [
                'email' => 'patient1@example.com',
                'firstName' => 'Marie',
                'lastName' => 'Dubois',
                'address' => 'Patient Street 1',
                'postalCode' => '1000',
                'phone' => '+32123456781',
                'HasMutuelle' => true,
                'MutuelleName' => 'Mutualité Chrétienne',
                'bio' => 'Maman avec 1 enfant, première expérience avec NalaCare',
                'numberOfChildren' => 1
            ],
            [
                'email' => 'patient2@example.com',
                'firstName' => 'Sophie',
                'lastName' => 'Martin',
                'address' => 'Patient Street 2',
                'postalCode' => '1050',
                'phone' => '+32123456782',
                'HasMutuelle' => false,
                'bio' => 'Jeune maman de 28 ans, première grossesse',
                'numberOfChildren' => 1
            ],
            [
                'email' => 'patient3@example.com',
                'firstName' => 'Emma',
                'lastName' => 'Laurent',
                'address' => 'Patient Street 3',
                'postalCode' => '1060',
                'phone' => '+32123456783',
                'HasMutuelle' => true,
                'MutuelleName' => 'Mutualité AGECI',
                'bio' => 'Maman expérimentée de 32 ans, deuxième enfant',
                'numberOfChildren' => 2
            ]
        ];

        $patients = [];
        foreach ($patientsData as $patientData) {
            $patient = new User();
            $patient->setEmail($patientData['email']);
            $patient->setPassword($this->passwordHasher->hashPassword($patient, 'Test123!'));
            $patient->setFirstName($patientData['firstName']);
            $patient->setLastName($patientData['lastName']);
            $patient->setAddress($patientData['address']);
            $patient->setPostalCode($patientData['postalCode']);
            $patient->setPhone($patientData['phone']);
            $patient->setPreferredLanguage('fr');
            $patient->setIsActive(true);
            $patient->setRole($role);
            $patient->setCity($city);
            $patient->setCountry($country);
            $patient->setConfirmedAt(new \DateTime());
            $patient->setCreatedAt(new \DateTime());
            $patient->setUpdatedAt(new \DateTime());
            $manager->persist($patient);

            $patientProfile = new Patient();
            $patientProfile->setUser($patient);
            $patientProfile->setBio($patientData['bio']);
            $patientProfile->setNumberOfChildren($patientData['numberOfChildren']);
            $patientProfile->setHasMutuelle($patientData['HasMutuelle']);
            if ($patientData['HasMutuelle']){
                $patientProfile->setMutuelleName($patientData['MutuelleName']);
            }
            $patientProfile->setCreatedAt(new \DateTime());
            $patientProfile->setUpdatedAt(new \DateTime());
            $manager->persist($patientProfile);

            $patients[] = $patient;
        }

        return $patients;
    }

    private function createProviders(ObjectManager $manager, Role $role, City $city, Country $country): array
    {
        $specialties = $this->createSpecialties($manager);

        $providersData = [
            [
                'email' => 'midwife1@example.com',
                'firstName' => 'Dr. Anne',
                'lastName' => 'Vermeulen',
                'address' => 'Provider Street 1',
                'postalCode' => '1000',
                'phone' => '+32123456791',
                'preferredLanguage' => 'fr',
                'bio' => 'Sage-femme certifiée avec 8 ans d\'expérience en soins postnataux',
                'inamiNumber' => 'BE000000003',
                'languages' => ['fr', 'nl', 'en'],
                'experienceYears' => 8,
                'specialties' => $specialties['consultation_postpartum'],
                'acceptingNewPatients' => true,
                'isVerified' => true
            ],
            [
                'email' => 'midwife2@example.com',
                'firstName' => 'Dr. Lisa',
                'lastName' => 'De Smet',
                'address' => 'Provider Street 2',
                'postalCode' => '1000',
                'phone' => '+32123456792',
                'preferredLanguage' => 'nl',
                'bio' => 'Sage-femme spécialisée en allaitement maternel et soins néonataux',
                'inamiNumber' => 'BE000000004',
                'languages' => ['nl', 'fr', 'en'],
                'experienceYears' => 12,
                'specialties' => $specialties['allaitement'],
                'acceptingNewPatients' => true,
                'isVerified' => true
            ],
            [
                'email' => 'midwife3@example.com',
                'firstName' => 'Dr. Sarah',
                'lastName' => 'Janssens',
                'address' => 'Provider Street 3',
                'postalCode' => '1070',
                'phone' => '+32123456793',
                'preferredLanguage' => 'fr',
                'bio' => 'Nouvelle sage-femme diplômée, en attente de vérification administrative',
                'inamiNumber' => 'BE000000005',
                'languages' => ['fr', 'en'],
                'experienceYears' => 2,
                'specialties' => $specialties['reeducation_perinee'],
                'acceptingNewPatients' => false,
                'isVerified' => false
            ]
        ];

        $providers = [];

        foreach ($providersData as $providerData) {
            $provider = new User();
            $provider->setEmail($providerData['email']);
            $provider->setPassword($this->passwordHasher->hashPassword($provider, 'Test123!'));
            $provider->setFirstName($providerData['firstName']);
            $provider->setLastName($providerData['lastName']);
            $provider->setAddress($providerData['address']);
            $provider->setPostalCode($providerData['postalCode']);
            $provider->setPhone($providerData['phone']);
            $provider->setPreferredLanguage($providerData['preferredLanguage']);
            $provider->setIsActive(true);
            $provider->setRole($role);
            $provider->setCity($city);
            $provider->setCountry($country);
            $provider->setConfirmedAt(new \DateTime());
            $provider->setCreatedAt(new \DateTime());
            $provider->setUpdatedAt(new \DateTime());
            $manager->persist($provider);

            $clinician = new Clinician();
            $clinician->setUser($provider);
            $clinician->setBio($providerData['bio']);
            $clinician->setInamiNumber($providerData['inamiNumber']);
            $clinician->setLanguages($providerData['languages']);
            $clinician->addSpecialty($providerData['specialties']);
            $clinician->setExperienceYears($providerData['experienceYears']);
            $clinician->setAcceptingNewPatients($providerData['acceptingNewPatients']);
            $clinician->setIsVerified($providerData['isVerified']);
            $clinician->setVerifiedAt($providerData['isVerified'] ? new \DateTime() : null);
            $clinician->setCreatedAt(new \DateTime());
            $clinician->setUpdatedAt(new \DateTime());
            $manager->persist($clinician);

            $providers[] = $provider;
        }

        return $providers;
    }


    private function createAppointments(ObjectManager $manager, array $patients, array $providers): void
    {
        $appointmentsData = [
            // Rendez-vous passés
            [$patients[0], $providers[0], '2025-06-15 09:00:00', 60, 'completed', 'Première consultation postnatale - tout va bien'],
            [$patients[0], $providers[0], '2025-06-20 14:00:00', 45, 'completed', 'Suivi allaitement - conseils prodigués'],
            [$patients[1], $providers[1], '2025-06-18 10:30:00', 60, 'completed', 'Consultation initiale - accouchement récent'],
            [$patients[2], $providers[0], '2025-06-22 16:00:00', 30, 'cancelled', 'Annulé - enfant malade'],

            // Rendez-vous confirmés
            [$patients[0], $providers[0], '2025-07-02 11:00:00', 45, 'confirmed', 'Suivi routine - contrôle cicatrisation'],
            [$patients[1], $providers[1], '2025-07-03 15:30:00', 60, 'confirmed', 'Consultation allaitement - difficultés'],
            [$patients[2], $providers[1], '2025-07-04 09:30:00', 45, 'confirmed', 'Suivi post-accouchement deuxième enfant'],

            // Rendez-vous en attente
            [$patients[0], $providers[1], '2025-07-08 14:00:00', 60, 'scheduled', 'Consultation avec nouveau prestataire'],
            [$patients[1], $providers[0], '2025-07-10 10:00:00', 45, 'scheduled', 'Suivi troubles du sommeil bébé'],
            [$patients[2], $providers[0], '2025-07-12 16:30:00', 30, 'scheduled', 'Consultation urgente - questions allaitement'],

            // Rendez-vous futurs
            [$patients[0], $providers[0], '2025-07-15 11:30:00', 45, 'scheduled', 'Consultation de suivi mensuel'],
            [$patients[1], $providers[1], '2025-07-18 14:30:00', 60, 'scheduled', 'Bilan complet 2 mois post-accouchement']
        ];

        foreach ($appointmentsData as $aptData) {
            $appointment = new Appointment();
            $appointment->setPatient($aptData[0]);
            $appointment->setProvider($aptData[1]);
            $appointment->setAppointmentDate(new \DateTime($aptData[2]));
            $appointment->setDuration($aptData[3]);
            $appointment->setStatus($aptData[4]);
            $appointment->setNotes($aptData[5]);
            $appointment->setIsAdditional(false);
            $appointment->setCreatedAt(new \DateTime());
            $appointment->setUpdatedAt(new \DateTime());
            $manager->persist($appointment);
        }
    }



    private function createUserReport(ObjectManager $manager): void
    {
        $users = $manager->getRepository(User::class)->findAll();
        $admin = $manager->getRepository(User::class)->findOneBy(['email' => 'admin@nalacare.com']);
        // Signalement 1 - En attente
        $report1 = new UserReport();
        $report1->setReporterUser($users[0]);
        $report1->setReportedUser($users[1]);
        $report1->setReportType('inappropriate_behavior');
        $report1->setDescription('Cette sage-femme a eu un comportement inapproprié lors de notre rendez-vous. Elle était désagréable et peu professionnelle.');
        $report1->setStatus('pending');
        $report1->setPriority('medium');
        $report1->setCategory('professional_conduct');
        $manager->persist($report1);

        // Signalement 2 - En cours
        $report2 = new UserReport();
        $report2->setReporterUser($users[1]);
        $report2->setReportedUser($users[2]);
        $report2->setReportType('harassment');
        $report2->setDescription('Cette utilisatrice m\'envoie des messages inappropriés de manière répétée malgré mes demandes d\'arrêt.');
        $report2->setStatus('in_progress');
        $report2->setPriority('high');
        $report2->setAssignedTo($admin);
        $report2->setAdminNotes('[2024-12-20 10:30] Admin: Investigation en cours, demande de preuves supplémentaires.');
        $report2->setEvidence([
            [
                'type' => 'screenshot',
                'content' => 'Capture d\'écran des messages inappropriés',
                'timestamp' => '2024-12-19 15:30:00',
                'added_by' => $users[1]->getEmail()
            ]
        ]);
        $manager->persist($report2);

        // Signalement 3 - Résolu
        $report3 = new UserReport();
        $report3->setReporterUser($users[2]);
        $report3->setReportedUser($users[0]);
        $report3->setReportType('fake_profile');
        $report3->setDescription('Ce profil semble être faux. Les informations ne correspondent pas et les photos semblent issues d\'internet.');
        $report3->setStatus('resolved');
        $report3->setPriority('medium');
        $report3->setResolvedAt(new \DateTime('-3 days'));
        $report3->setResolvedBy($admin);
        $report3->setResolutionDetails('Après vérification, le profil était effectivement faux. Le compte a été suspendu et l\'utilisateur contacté.');
        $report3->setAdminNotes('[2024-12-17 14:00] Admin: Vérification INAMI négative. [2024-12-17 16:30] Admin: Profil suspendu et utilisateur notifié.');
        $manager->persist($report3);

        // Signalement 4 - Escaladé
        $report4 = new UserReport();
        $report4->setReporterUser($users[0]);
        $report4->setReportType('safety_concern');
        $report4->setDescription('Je signale un problème de sécurité dans l\'application. Mes données personnelles semblent avoir été compromises.');
        $report4->setStatus('escalated');
        $report4->setPriority('critical');
        $report4->setAssignedTo($admin);
        $report4->setAdminNotes('[2024-12-20 09:00] Admin: Escaladé au niveau sécurité. Investigation technique en cours.');
        $manager->persist($report4);

        // Signalement 5 - Rejeté
        $report5 = new UserReport();
        $report5->setReporterUser($users[1]);
        $report5->setReportedUser($users[2]);
        $report5->setReportType('spam');
        $report5->setDescription('Cette utilisatrice envoie trop de messages.');
        $report5->setStatus('rejected');
        $report5->setPriority('low');
        $report5->setResolvedAt(new \DateTime('-1 week'));
        $report5->setResolvedBy($admin);
        $report5->setResolutionDetails('Après investigation, les messages envoyés sont dans le cadre normal d\'utilisation de l\'application.');
        $manager->persist($report5);

        // Signalement 6 - Problème technique
        $report6 = new UserReport();
        $report6->setReporterUser($users[2]);
        $report6->setReportType('technical_issue');
        $report6->setDescription('L\'application plante systématiquement quand j\'essaie d\'accéder à mon historique de rendez-vous.');
        $report6->setStatus('in_progress');
        $report6->setPriority('medium');
        $report6->setCategory('bug_report');
        $report6->setAdminNotes('[2024-12-20 11:00] Admin: Problème reproduit, transfert à l\'équipe technique.');
        $manager->persist($report6);

        $manager->flush();
    }

    private function CreateSupportTicket (ObjectManager $manager): void
    {
        $users = $manager->getRepository(User::class)->findAll();
        $admin = $manager->getRepository(User::class)->findOneBy(['email' => 'admin@nalacare.com']);
        // Ticket 1 - Ouvert, priorité haute
        $ticket1 = new SupportTicket();
        $ticket1->setUser($users[0]);
        $ticket1->setSubject('Impossible de se connecter à mon compte');
        $ticket1->setDescription('Bonjour, je n\'arrive plus à me connecter à mon compte depuis hier. J\'ai essayé de réinitialiser mon mot de passe mais je ne reçois pas l\'email. Pouvez-vous m\'aider ?');
        $ticket1->setCategory('login_difficulty');
        $ticket1->setPriority('high');
        $ticket1->setStatus('open');
        $manager->persist($ticket1);

        // Ticket 2 - En cours avec réponse
        $ticket2 = new SupportTicket();
        $ticket2->setUser($users[1]);
        $ticket2->setSubject('Problème de paiement pour mon abonnement');
        $ticket2->setDescription('Ma carte bancaire a été débitée mais mon abonnement n\'apparaît pas comme actif. Le paiement date d\'il y a 2 jours. Pouvez-vous vérifier ?');
        $ticket2->setCategory('payment_problem');
        $ticket2->setPriority('medium');
        $ticket2->setStatus('in_progress');
        $ticket2->setAssignedTo($admin);
        $ticket2->setFirstResponseAt(new \DateTime('-1 day'));
        $ticket2->setLastResponseAt(new \DateTime('-1 day'));
        $ticket2->setResponseTimeMinutes(120);
        $ticket2->setAdminResponse('Bonjour, nous avons bien reçu votre paiement. Il y a eu un délai technique dans l\'activation. Votre abonnement est maintenant actif. Merci de vérifier et de nous tenir informés.');
        $ticket2->addConversationMessage($admin, 'Bonjour, nous avons bien reçu votre paiement. Il y a eu un délai technique dans l\'activation. Votre abonnement est maintenant actif. Merci de vérifier et de nous tenir informés.', 'response');
        $manager->persist($ticket2);

        // Ticket 3 - Résolu
        $ticket3 = new SupportTicket();
        $ticket3->setUser($users[2]);
        $ticket3->setSubject('Bug dans l\'affichage des rendez-vous');
        $ticket3->setDescription('Les rendez-vous ne s\'affichent pas correctement dans mon calendrier. Certains apparaissent en double et d\'autres manquent.');
        $ticket3->setCategory('technical_bug');
        $ticket3->setPriority('medium');
        $ticket3->setStatus('resolved');
        $ticket3->setAssignedTo($admin);
        $ticket3->setClosedBy($admin);
        $ticket3->setFirstResponseAt(new \DateTime('-5 days'));
        $ticket3->setLastResponseAt(new \DateTime('-3 days'));
        $ticket3->setClosedAt(new \DateTime('-2 days'));
        $ticket3->setResponseTimeMinutes(180);
        $ticket3->setAdminResponse('Le problème a été identifié et corrigé par notre équipe technique. Merci de redémarrer l\'application pour voir les changements.');
        $ticket3->addConversationMessage($admin, 'Nous avons identifié le problème. Notre équipe technique travaille dessus.', 'response');
        $ticket3->addConversationMessage($admin, 'Le problème a été corrigé par notre équipe technique. Merci de redémarrer l\'application pour voir les changements.', 'response');
        $ticket3->setSatisfactionRating(5);
        $ticket3->setUserFeedback('Merci beaucoup, le problème est résolu !');
        $manager->persist($ticket3);

        // Ticket 4 - Urgent
        $ticket4 = new SupportTicket();
        $ticket4->setUser($users[0]);
        $ticket4->setSubject('Données personnelles exposées');
        $ticket4->setDescription('URGENT : Je pense que mes données personnelles sont visibles par d\'autres utilisateurs. Quand je me connecte, je vois des informations qui ne sont pas les miennes.');
        $ticket4->setCategory('account_issue');
        $ticket4->setPriority('urgent');
        $ticket4->setStatus('in_progress');
        $ticket4->setAssignedTo($admin);
        $ticket4->setInternalNotes('[2024-12-20 10:00] Admin: Escaladé à l\'équipe sécurité. Investigation en cours.');
        $manager->persist($ticket4);

        // Ticket 5 - Demande de fonctionnalité
        $ticket5 = new SupportTicket();
        $ticket5->setUser($users[1]);
        $ticket5->setSubject('Ajout d\'une fonctionnalité de rappel automatique');
        $ticket5->setDescription('Il serait pratique d\'avoir des rappels automatiques par SMS pour les rendez-vous. Est-ce que cette fonctionnalité peut être ajoutée ?');
        $ticket5->setCategory('feature_request');
        $ticket5->setPriority('low');
        $ticket5->setStatus('open');
        $manager->persist($ticket5);

        // Ticket 6 - Fermé sans résolution
        $ticket6 = new SupportTicket();
        $ticket6->setUser($users[2]);
        $ticket6->setSubject('Question sur les tarifs');
        $ticket6->setDescription('Où puis-je trouver les informations sur les tarifs des sage-femmes ?');
        $ticket6->setCategory('general_question');
        $ticket6->setPriority('low');
        $ticket6->setStatus('closed');
        $ticket6->setAssignedTo($admin);
        $ticket6->setClosedBy($admin);
        $ticket6->setFirstResponseAt(new \DateTime('-1 week'));
        $ticket6->setClosedAt(new \DateTime('-1 week'));
        $ticket6->setResponseTimeMinutes(60);
        $ticket6->setAdminResponse('Vous pouvez trouver ces informations dans la section');
        $manager->persist($ticket6);

        $manager->flush();
    }


    private function createSpecialties(ObjectManager $manager): array
    {
        $specialtiesData = [
            'consultation_postpartum' => [
                'name' => 'Consultation postpartum',
                'code' => 'POSTPARTUM',
                'description' => 'Suivi médical de la mère après l\'accouchement, surveillance de la cicatrisation et de la récupération',
                'category' => 'CONSULTATION',
            ],
            'allaitement' => [
                'code' => 'LACTATION',
                'name' => 'Consultation allaitement / Consultante en lactation',
                'description' => 'Accompagnement et conseils pour l\'allaitement maternel, résolution des difficultés de lactation',
                'category' => 'CONSULTATION',
            ],
            'reeducation_perinee' => [
                'code' => 'PERINEAL_REHAB',
                'name' => 'Rééducation du périnée',
                'description' => 'Rééducation périnéale et pelvienne après l\'accouchement pour retrouver le tonus musculaire',
                'category' => 'REEDUCATION',
            ],
            'yoga_postnatal' => [
                'code' => 'YOGA_POSTNATAL',
                'name' => 'Yoga postnatal',
                'description' => 'Cours de yoga adaptés aux jeunes mamans pour la récupération physique et le bien-être',
                'category' => 'BIEN_ETRE',
            ]
        ];

        $specialties = [];
        foreach ($specialtiesData as $key => $data) {
            $specialty = new Specialty();
            $specialty->setName($data['name']);
            $specialty->setDescription($data['description']);
            $specialty->setCode($data['code']);
            $specialty->setCategory($data['category']);
            $specialty->setIsActive(true);
            $manager->persist($specialty);
            $specialties[$key] = $specialty;
        }

        return $specialties;
    }

    private function CreateSubscription (ObjectManager $manager): void
    {
        $users = $manager->getRepository(Clinician::class)->findAll();



        $plans = [
            'monthly' => [
                'amount' => '29.99',
                'type' => Subscription::PLAN_TYPE_MONTHLY
            ],
            'annual' => [
                'amount' => '299.99',
                'type' => Subscription::PLAN_TYPE_ANNUAL
            ]
        ];

        $subscriptionData = [
            [
                'plan' => 'monthly',
                'status' => Subscription::STATUS_ACTIVE,
                'stripe_subscription_id' => 'sub_test_active_monthly_001',
                'stripe_customer_id' => 'cus_test_001',
                'days_offset' => -15, // Créé il y a 15 jours
                'with_trial' => true
            ],
            [
                'plan' => 'annual',
                'status' => Subscription::STATUS_ACTIVE,
                'stripe_subscription_id' => 'sub_test_active_annual_001',
                'stripe_customer_id' => 'cus_test_002',
                'days_offset' => -45, // Créé il y a 45 jours
                'with_trial' => false
            ],
            [
                'plan' => 'monthly',
                'status' => Subscription::STATUS_TRIALING,
                'stripe_subscription_id' => 'sub_test_trial_001',
                'stripe_customer_id' => 'cus_test_003',
                'days_offset' => -10, // En période d'essai
                'with_trial' => true
            ],
        ];


        foreach ($subscriptionData as $index => $data) {
            $user = $users[$index];



            if (!$user instanceof Clinician) {
                continue;
            }



            $plan = $plans[$data['plan']];

            $subscription = new Subscription();
            $subscription->setClinician($user);
            $subscription->setPlanType($plan['type']);
            $subscription->setAmount($plan['amount']);
            $subscription->setCurrency(Subscription::CURRENCY_EUR);
            $subscription->setPaymentMethod(Subscription::PAYMENT_METHOD_STRIPE);
            $subscription->setStatus($data['status']);
            $subscription->setStripeSubscriptionId($data['stripe_subscription_id']);
            $subscription->setStripeCustomerId($data['stripe_customer_id']);

            // Dates de création et de début
            $createdAt = new \DateTime();
            $createdAt->modify($data['days_offset'] . ' days');
            $subscription->setCreatedAt($createdAt);
            $subscription->setStartDate($createdAt);

            // Période d'essai
            if ($data['with_trial']) {
                $trialEnd = clone $createdAt;
                $trialEnd->add(new \DateInterval('P60D')); // 2 mois d'essai
                $subscription->setTrialEndDate($trialEnd);
            }

            // Date de fin selon le type d'abonnement
            $endDate = clone $createdAt;
            if ($plan['type'] === Subscription::PLAN_TYPE_MONTHLY) {
                $endDate->add(new \DateInterval('P1M'));
            } else {
                $endDate->add(new \DateInterval('P1Y'));
            }
            $subscription->setEndDate($endDate);

            // Gestion des abonnements annulés
            if ($data['status'] === Subscription::STATUS_CANCELED && isset($data['canceled_days_ago'])) {
                $canceledAt = new \DateTime();
                $canceledAt->modify('-' . $data['canceled_days_ago'] . ' days');
                $subscription->setCanceledAt($canceledAt);
                $subscription->setEndDate($canceledAt); // Annulation immédiate
            }

            $manager->persist($subscription);
        }

        $manager->flush();

    }


    private function createPayments(ObjectManager $manager): void
    {
        $subscriptions = $manager->getRepository(Subscription::class)->findAll();

        foreach ($subscriptions as $subscription) {
            $this->createPaymentsForSubscription($manager, $subscription);
        }
    }


    private function createPaymentsForSubscription(ObjectManager $manager, Subscription $subscription): void
    {
        $subscriptionAge = $subscription->getStartDate()->diff(new \DateTime())->days;
        $planType = $subscription->getPlanType();
        $subscriptionAmount = (float) $subscription->getAmount();

        // Calculer le nombre de paiements attendus
        if ($planType === Subscription::PLAN_TYPE_MONTHLY) {
            $expectedPayments = max(1, intval($subscriptionAge / 30));
        } else {
            $expectedPayments = max(1, intval($subscriptionAge / 365));
        }

        // Limiter le nombre de paiements pour éviter trop de données
        $expectedPayments = min($expectedPayments, 12);

        // Ne pas créer de paiements pour les abonnements en période d'essai sans paiements
        if ($subscription->getStatus() === Subscription::STATUS_TRIALING &&
            $subscription->getTrialEndDate() > new \DateTime()) {
            $expectedPayments = 0; // Pas encore de paiement en période d'essai
        }

        for ($i = 0; $i < $expectedPayments; $i++) {
            $payment = new Payment();

            // Date du paiement
            if ($planType === Subscription::PLAN_TYPE_MONTHLY) {
                $paymentDate = (clone $subscription->getStartDate())->modify("+{$i} months");
            } else {
                $paymentDate = (clone $subscription->getStartDate())->modify("+{$i} years");
            }

            // Si en période d'essai, décaler le premier paiement
            if ($i === 0 && $subscription->getTrialEndDate()) {
                $paymentDate = clone $subscription->getTrialEndDate();
            }

            // Ajuster légèrement la date pour plus de réalisme
            $randomDays = random_int(0, 5);
            $paymentDate->modify('+' . $randomDays . ' days');

            // Montant avec petites variations (frais, taxes, etc.)
            $variation = (random_int(-200, 200) / 100); // Variation de -2€ à +2€
            $finalAmount = $subscriptionAmount + $variation;
            $finalAmount = max(0.01, $finalAmount); // Minimum 0.01€


            $status = $this->getRealisticPaymentStatus($i, $subscription->getStatus());


            $payment->setSubscription($subscription)
                ->setAmount((string) $finalAmount)
                ->setCurrency($subscription->getCurrency())
                ->setStatus($status)
                ->setPaymentDate($paymentDate)
                ->setCreatedAt($paymentDate);

            // Générer des données spécifiques selon le statut
            $this->setStatusSpecificData($payment, $status);

            // Dates de création et mise à jour réalistes
            $randomOffset = random_int(0, 2);
            $createdAt = (clone $paymentDate)->modify('-' . $randomOffset . ' days');
            $payment->setCreatedAt($createdAt);

            if ($status !== Payment::STATUS_PENDING) {
                $randomHours = random_int(0, 48);
                $updatedAt = (clone $createdAt)->modify('+' . $randomHours . ' hours');
                $payment->setUpdatedAt($updatedAt);
            }

            $manager->persist($payment);
        }

        $manager->flush();

    }

    /**
     * Détermine un statut de paiement réaliste selon le contexte
     */
    private function getRealisticPaymentStatus(int $paymentIndex, string $subscriptionStatus): string
    {
        // Premier paiement : plus de chances d'être réussi
        if ($paymentIndex === 0) {
            $rand = random_int(1, 100);
            if ($rand <= 85) return Payment::STATUS_SUCCEEDED;
            if ($rand <= 95) return Payment::STATUS_FAILED;
            return Payment::STATUS_PENDING;
        }

        // Abonnements annulés ou en retard : plus de paiements échoués
        if (in_array($subscriptionStatus, [Subscription::STATUS_CANCELED, Subscription::STATUS_PAST_DUE])) {
            $rand = random_int(1, 100);
            if ($rand <= 30) return Payment::STATUS_SUCCEEDED;
            if ($rand <= 75) return Payment::STATUS_FAILED;
            if ($rand <= 95) return Payment::STATUS_CANCELLED;
            return Payment::STATUS_REFUNDED;
        }

        // Paiements normaux pour abonnements actifs
        $rand = random_int(1, 100);
        if ($rand <= 80) return Payment::STATUS_SUCCEEDED;
        if ($rand <= 95) return Payment::STATUS_FAILED;
        if ($rand <= 98) return Payment::STATUS_PENDING;
        if ($rand <= 99) return Payment::STATUS_CANCELLED;
        return Payment::STATUS_REFUNDED;
    }

    /**
     * Définit les données spécifiques selon le statut
     */
    private function setStatusSpecificData(Payment $payment, string $status): void
    {
        $failureReasons = [
            'failed' => [
                'Carte de crédit expirée',
                'Fonds insuffisants',
                'Carte refusée par la banque',
                'Informations de carte incorrectes',
                'Limite de carte dépassée',
                'Transaction suspecte détectée',
                'Carte bloquée temporairement',
                'Erreur de traitement Stripe'
            ],
            'cancelled' => [
                'Annulé par l\'utilisateur',
                'Timeout de paiement',
                'Session expirée',
                'Problème technique',
                'Annulation automatique après échecs répétés'
            ],
            'refunded' => [
                'Remboursement demandé par le client',
                'Service non conforme',
                'Erreur de facturation',
                'Politique de satisfaction client',
                'Remboursement suite à annulation d\'abonnement'
            ]
        ];

        switch ($status) {
            case Payment::STATUS_SUCCEEDED:
                $payment->setStripePaymentIntentId('pi_' . $this->generateRandomString(24));
                break;

            case Payment::STATUS_FAILED:
                $payment->setStripePaymentIntentId('pi_' . $this->generateRandomString(24));
                $reasons = $failureReasons['failed'];
                $payment->setFailureReason($reasons[random_int(0, count($reasons) - 1)]);
                break;

            case Payment::STATUS_CANCELLED:
                $reasons = $failureReasons['cancelled'];
                $payment->setFailureReason($reasons[random_int(0, count($reasons) - 1)]);
                break;

            case Payment::STATUS_REFUNDED:
                $payment->setStripePaymentIntentId('pi_' . $this->generateRandomString(24));
                $reasons = $failureReasons['refunded'];
                $payment->setFailureReason($reasons[random_int(0, count($reasons) - 1)]);
                break;

            case Payment::STATUS_PENDING:
                // 70% de chance d'avoir un Stripe Payment Intent ID
                if (random_int(1, 100) <= 70) {
                    $payment->setStripePaymentIntentId('pi_' . $this->generateRandomString(24));
                }
                break;
        }
    }

    /**
     * Génère une chaîne de caractères aléatoires
     */
    private function generateRandomString(int $length): string
    {
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $charactersLength = strlen($characters);
        $randomString = '';

        for ($i = 0; $i < $length; $i++) {
            $randomString .= $characters[random_int(0, $charactersLength - 1)];
        }

        return $randomString;
    }


    public function createLegalContent(ObjectManager $manager): void
    {
        // Conditions générales d'utilisation
        $terms = new LegalContent();
        $terms->setContentType(LegalContent::TYPE_TERMS)
            ->setTitle('Conditions générales d\'utilisation - NalaCare')
            ->setContent($this->getTermsContent())
            ->setVersion('1.0')
            ->setIsActive(true);

        $manager->persist($terms);

        // Version mise à jour des conditions générales
        $termsV2 = new LegalContent();
        $termsV2->setContentType(LegalContent::TYPE_TERMS)
            ->setTitle('Conditions générales d\'utilisation - NalaCare (v2)')
            ->setContent($this->getTermsContentV2())
            ->setVersion('1.1')
            ->setIsActive(false);

        $manager->persist($termsV2);

        // Politique de confidentialité
        $privacy = new LegalContent();
        $privacy->setContentType(LegalContent::TYPE_PRIVACY)
            ->setTitle('Politique de confidentialité - NalaCare')
            ->setContent($this->getPrivacyContent())
            ->setVersion('1.0')
            ->setIsActive(true);

        $manager->persist($privacy);

        // À propos
        $about = new LegalContent();
        $about->setContentType(LegalContent::TYPE_ABOUT)
            ->setTitle('À propos de NalaCare')
            ->setContent($this->getAboutContent())
            ->setVersion('1.0')
            ->setIsActive(true);

        $manager->persist($about);

        $manager->flush();
    }

    private function getTermsContent(): string
    {
        return "# Conditions générales d'utilisation - NalaCare

## 1. Présentation de l'application
NalaCare est une application mobile développée pour faciliter la mise en relation entre les patientes cherchant un accompagnement postnatal et les sage-femmes agréées disponibles dans leur zone géographique.

## 2. Acceptation des conditions
En téléchargeant, installant ou utilisant l'application NalaCare, vous acceptez d'être lié par les présentes conditions générales d'utilisation.

## 3. Services proposés
### 3.1 Pour les patientes :
- Recherche géolocalisée de sage-femmes dans un rayon défini (5, 10, 20 km)
- Filtrage par spécialisation, avis et langues parlées
- Prise de rendez-vous en ligne
- Messagerie sécurisée avec les sage-femmes
- Gestion des rendez-vous (annulation, reprogrammation)

### 3.2 Pour les sage-femmes :
- Création et gestion de profil professionnel
- Gestion des disponibilités via calendrier
- Réception et gestion des demandes de rendez-vous
- Communication avec les patientes
- Système d'abonnement (mensuel ou annuel)

## 4. Inscription et comptes utilisateurs
### 4.1 Conditions d'inscription :
- L'âge minimum requis est de 16 ans
- Les informations fournies doivent être exactes et complètes
- Chaque utilisateur ne peut créer qu'un seul compte

### 4.2 Vérification des sage-femmes :
- Numéro INAMI obligatoire et vérifié
- Validation du compte par l'équipe NalaCare avant activation

## 5. Utilisation de l'application
### 5.1 Utilisation autorisée :
- Respect des autres utilisateurs
- Utilisation conforme à la finalité de l'application
- Respect de la confidentialité des informations échangées

### 5.2 Utilisation interdite :
- Partage d'informations fausses ou trompeuses
- Harcèlement ou comportement inapproprié
- Utilisation à des fins commerciales non autorisées

## 6. Tarification et paiements
### 6.1 Pour les patientes :
- L'utilisation de l'application est gratuite
- Les frais de consultation sont directement négociés avec la sage-femme

### 6.2 Pour les sage-femmes :
- Période d'essai gratuite de 2 mois
- Abonnement mensuel ou annuel requis après la période d'essai
- Paiements sécurisés via Stripe

## 7. Responsabilités et limitations
### 7.1 Responsabilités de NalaCare :
- Fourniture d'une plateforme technique fonctionnelle
- Protection des données personnelles
- Modération des contenus signalés

### 7.2 Limitations de responsabilité :
- NalaCare n'est pas responsable de la qualité des soins prodigués
- Les sage-femmes sont responsables de leurs actes professionnels
- NalaCare ne peut garantir la disponibilité permanente du service

## 8. Propriété intellectuelle
L'application, son design, ses fonctionnalités et son contenu sont protégés par le droit d'auteur et appartiennent à NalaCare.

## 9. Protection des données personnelles
Le traitement de vos données personnelles est détaillé dans notre politique de confidentialité, disponible dans l'application.

## 10. Modification des conditions
NalaCare se réserve le droit de modifier ces conditions générales. Les utilisateurs seront informés des modifications importantes.

## 11. Résiliation
### 11.1 Par l'utilisateur :
- Suppression du compte possible à tout moment via les paramètres

### 11.2 Par NalaCare :
- En cas de violation des présentes conditions
- En cas de comportement inapproprié ou dangereux

## 12. Droit applicable et juridiction
Ces conditions sont régies par le droit belge. Tout litige sera soumis aux tribunaux compétents de Belgique.

## 13. Contact
Pour toute question relative aux présentes conditions :
- Email : legal@nalacare.com
- Adresse : [Adresse de NalaCare]

---
*Dernière mise à jour : " . date('d/m/Y') . "*
*Version : 1.0*";
    }

    private function getTermsContentV2(): string
    {
        return $this->getTermsContent() . "

## 14. Nouvelles fonctionnalités (v1.1)
### 14.1 Système de notation :
- Les patientes peuvent noter leurs consultations
- Les sage-femmes peuvent répondre aux avis

### 14.2 Téléconsultation :
- Possibilité de consultations vidéo (fonctionnalité en beta)
- Conditions spécifiques pour les téléconsultations

---
*Dernière mise à jour : " . date('d/m/Y') . "*
*Version : 1.1*";
    }

    private function getPrivacyContent(): string
    {
        return "# Politique de confidentialité - NalaCare

## 1. Introduction
La protection de votre vie privée est une priorité pour NalaCare. Cette politique explique comment nous collectons, utilisons et protégeons vos données personnelles.

## 2. Responsable du traitement
**NalaCare**
Développeur : Sanga Coulibaly
Email : privacy@nalacare.com

## 3. Données collectées
### 3.1 Données des patientes :
- **Identité** : nom, prénom, date de naissance
- **Contact** : adresse, numéro de téléphone, email
- **Localisation** : code postal pour la recherche de sage-femmes
- **Médicales** : informations sur l'accouchement et le post-partum
- **Mutuelle** : nom de la mutuelle (optionnel)

### 3.2 Données des sage-femmes :
- **Professionnelles** : nom, prénom, numéro INAMI, spécialités
- **Contact** : adresse, téléphone, email, zone d'intervention
- **Financières** : données de paiement pour l'abonnement
- **Activité** : disponibilités, rendez-vous, messages

### 3.3 Données techniques :
- Journaux de connexion
- Données d'utilisation de l'application
- Informations sur l'appareil (type, version OS)

## 4. Finalités du traitement
### 4.1 Finalités principales :
- Mise en relation entre patientes et sage-femmes
- Gestion des rendez-vous et des disponibilités
- Communication via la messagerie intégrée
- Facturation des abonnements

### 4.2 Finalités secondaires :
- Amélioration de l'application
- Support client
- Prévention de la fraude
- Respect des obligations légales

## 5. Base légale du traitement
- **Exécution du contrat** : pour les services principaux
- **Intérêt légitime** : pour l'amélioration des services
- **Consentement** : pour certaines fonctionnalités optionnelles
- **Obligation légale** : pour la conservation de certaines données

## 6. Conservation des données
- **Données des comptes actifs** : pendant toute la durée d'utilisation
- **Après suppression du compte** : 3 ans maximum (obligations légales)
- **Données de facturation** : 10 ans (obligations comptables)
- **Journaux de sécurité** : 1 an maximum

## 7. Partage des données
### 7.1 Partage autorisé :
- Entre patientes et sage-femmes (informations nécessaires au service)
- Avec les processeurs de paiement (données chiffrées)
- Avec les autorités compétentes (si requis par la loi)

### 7.2 Pas de partage commercial :
- Aucune vente de données à des tiers
- Pas de marketing externe sans consentement

## 8. Vos droits (RGPD)
### 8.1 Droits disponibles :
- **Accès** : consultation de vos données
- **Rectification** : correction des données inexactes
- **Effacement** : suppression de vos données
- **Limitation** : restriction du traitement
- **Portabilité** : récupération de vos données
- **Opposition** : refus de certains traitements

### 8.2 Exercice des droits :
- Via les paramètres de l'application
- Par email à : privacy@nalacare.com
- Réponse sous 30 jours maximum

## 9. Sécurité des données
### 9.1 Mesures techniques :
- Chiffrement des données sensibles (BCrypt)
- Connexions sécurisées (HTTPS/TLS)
- Authentification renforcée (JWT)
- Sauvegardes régulières

### 9.2 Mesures organisationnelles :
- Formation du personnel à la sécurité
- Accès limité aux données selon les besoins
- Audits de sécurité réguliers
- Procédures en cas d'incident

## 10. Transferts internationaux
Les données sont hébergées au sein de l'Union Européenne (OVH Cloud). Aucun transfert vers des pays tiers n'est effectué sans garanties appropriées.

## 11. Cookies et trackers
### 11.1 Cookies techniques :
- Authentification et session
- Préférences linguistiques
- Fonctionnement de l'application

### 11.2 Pas de cookies publicitaires :
- Aucun tracker publicitaire
- Pas de profilage commercial

## 12. Données des mineurs
L'application est destinée aux personnes de 16 ans et plus. Aucune donnée de mineurs de moins de 16 ans n'est collectée intentionnellement.

## 13. Modifications de la politique
Cette politique peut être mise à jour. Les changements importants vous seront notifiés via l'application.

## 14. Contact et réclamations
### 14.1 Contact :
- Email : privacy@nalacare.com
- Délégué à la protection des données : dpo@nalacare.com

### 14.2 Réclamations :
Vous pouvez déposer une réclamation auprès de l'Autorité de protection des données (APD) de Belgique.

---
*Dernière mise à jour : " . date('d/m/Y') . "*
*Version : 1.0*";
    }

    private function getAboutContent(): string
    {
        return "# À propos de NalaCare

## Notre mission 🤱
NalaCare révolutionne l'accompagnement postnatal en facilitant l'accès aux soins à domicile. Notre application met en relation les jeunes mamans avec des sage-femmes agréées et qualifiées dans leur région.

## L'équipe NalaCare 👥
### Fondateur : Sanga Coulibaly
Passionné par l'amélioration des soins de santé maternelle, Sanga a créé NalaCare pour répondre aux besoins réels des familles en période postnatale.

## Comment NalaCare fonctionne ? 📱

### Pour les mamans :
1. **📍 Localisez** - Trouvez des sage-femmes près de chez vous
2. **🔍 Filtrez** - Par spécialité, langue, disponibilité et avis
3. **📅 Réservez** - Prenez rendez-vous en quelques clics
4. **💬 Communiquez** - Échangez de manière sécurisée
5. **🏠 Recevez** - Bénéficiez de soins de qualité à domicile

### Pour les sage-femmes :
1. **✅ Inscrivez-vous** - Avec votre numéro INAMI
2. **🆓 Testez** - 2 mois d'essai gratuits
3. **⚙️ Configurez** - Vos disponibilités et spécialités
4. **📲 Recevez** - Des demandes de rendez-vous
5. **📈 Développez** - Votre patientèle locale

## Nos valeurs fondamentales 🌟

### 🔒 Sécurité et confidentialité
- Protection RGPD des données personnelles
- Communications chiffrées
- Vérification des professionnels de santé

### 🎯 Qualité des soins
- Sage-femmes agréées et vérifiées (numéro INAMI)
- Système d'avis et de notation
- Suivi de la qualité des services

### 🌍 Accessibilité
- Interface disponible en 3 langues (français, anglais, néerlandais)
- Tarifs transparents
- Service gratuit pour les patientes

### 🤝 Proximité et humanité
- Soins à domicile dans un environnement familier
- Relation personnalisée sage-femme/patiente
- Accompagnement bienveillant

## Fonctionnalités principales 🚀

### 🗺️ Recherche intelligente
- Géolocalisation précise
- Filtres avancés (spécialité, langue, tarifs)
- Rayon de recherche personnalisable (5, 10, 20 km)

### 📅 Gestion des rendez-vous
- Prise de rendez-vous en temps réel
- Créneaux de 30, 45 ou 60 minutes
- Synchronisation avec les calendriers externes
- Notifications automatiques

### 💬 Communication sécurisée
- Messagerie intégrée chiffrée
- Échange d'informations médicales sécurisé
- Accès aux coordonnées pour urgences

### 🛠️ Outils professionnels
- Tableau de bord complet pour sage-femmes
- Gestion des disponibilités
- Suivi de la patientèle
- Facturation et abonnements

## Types de consultations proposées 🩺

### 🤱 Consultation postnatale générale
- Suivi de la récupération post-accouchement
- Contrôle de la cicatrisation
- Conseils personnalisés

### 🍼 Accompagnement allaitement
- Mise en place de l'allaitement
- Résolution des difficultés
- Consultante en lactation

### 🧘‍♀️ Rééducation périnéale
- Rééducation post-partum
- Exercices personnalisés
- Prévention des troubles

### 🧘 Yoga postnatal
- Remise en forme douce
- Relaxation et bien-être
- Renforcement musculaire adapté

## Notre engagement qualité 🏆

### ✅ Professionnels vérifiés
Toutes nos sage-femmes sont :
- Diplômées et agréées
- Vérifiées via leur numéro INAMI
- Expérimentées en soins postnatals

### 📊 Suivi qualité
- Système d'évaluation transparent
- Suivi des retours clients
- Amélioration continue des services

### 🛡️ Assurance et sécurité
- Sage-femmes couvertes par assurance professionnelle
- Protocoles de sécurité stricts
- Support client réactif

## Zones de couverture 🗺️
NalaCare est actuellement disponible en Belgique et s'étend progressivement dans d'autres régions européennes.

## Tarification transparente 💰

### Pour les mamans : 100% gratuit 🆓
- Aucun frais d'inscription
- Pas de commission sur les consultations
- Accès illimité à toutes les fonctionnalités

### Pour les sage-femmes :
- 🎁 **2 mois d'essai gratuits**
- 💳 **Abonnement mensuel** : [Prix à définir]
- 📅 **Abonnement annuel** : [Prix à définir] (économies réalisées)

## Technologies utilisées 💻
- **Mobile** : React Native / Flutter (multiplateforme)
- **Backend** : PHP Symfony (API REST sécurisée)
- **Base de données** : PostgreSQL
- **Paiements** : Stripe (sécurisé)
- **Hébergement** : OVH Cloud (Europe)

## Support et assistance 🤝

### 📧 Contact
- **Support technique** : support@nalacare.com
- **Questions générales** : contact@nalacare.com
- **Données personnelles** : privacy@nalacare.com

### 📚 Ressources
- FAQ intégrée à l'application
- Tutoriels vidéo
- Guide d'utilisation
- Centre d'aide en ligne

### ⏰ Horaires de support
- Lundi - Vendredi : 9h00 - 18h00
- Réponse sous 24h maximum
- Support d'urgence disponible

## Partenariats et certifications 🤝
- Conformité RGPD
- Certification sécurité des données
- Partenariats avec les ordres de sage-femmes
- Collaboration avec les mutuelles

## Vision d'avenir 🔮
NalaCare ambitionne de devenir la référence européenne en matière d'accompagnement postnatal numérique, en développant :
- Intelligence artificielle pour l'aide au diagnostic
- Téléconsultation intégrée
- Expansion internationale
- Nouveaux services de santé maternelle

## Rejoignez la communauté NalaCare ! 🌟
Que vous soyez une future maman ou une sage-femme professionnelle, NalaCare vous accompagne dans cette belle aventure qu'est la maternité.

**Téléchargez l'application dès maintenant !**
- 📱 App Store (iOS)
- 🤖 Google Play (Android)

---
*Application développée avec ❤️ pour améliorer l'accompagnement postnatal*
*Version : 1.0*
*Dernière mise à jour : " . date('d/m/Y') . "*
*© 2024 NalaCare - Tous droits réservés*";
    }

}
