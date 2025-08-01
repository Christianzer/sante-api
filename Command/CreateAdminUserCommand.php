<?php

namespace App\Command;

use App\Entity\User;
use App\Entity\Role;
use App\Entity\City;
use App\Entity\Country;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-admin-user',
    description: 'Create an admin user for NalaCare',
)]
class CreateAdminUserCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Admin email')
            ->addArgument('password', InputArgument::REQUIRED, 'Admin password')
            ->addOption('first-name', null, InputOption::VALUE_OPTIONAL, 'First name', 'Admin')
            ->addOption('last-name', null, InputOption::VALUE_OPTIONAL, 'Last name', 'NalaCare')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $email = $input->getArgument('email');
        $password = $input->getArgument('password');
        $firstName = $input->getOption('first-name');
        $lastName = $input->getOption('last-name');

        // Vérifier si l'utilisateur existe déjà
        $existingUser = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($existingUser) {
            $io->error('User with this email already exists!');
            return Command::FAILURE;
        }

        // Récupérer ou créer le rôle admin
        $adminRole = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => 'ROLE_ADMIN']);
        if (!$adminRole) {
            $adminRole = new Role();
            $adminRole->setName('ROLE_ADMIN');
            $adminRole->setDescription('Administrator role');
            $this->entityManager->persist($adminRole);
        }

        // Récupérer ou créer la ville et le pays par défaut
        $country = $this->entityManager->getRepository(Country::class)->findOneBy(['code' => 'BE']);
        if (!$country) {
            $country = new Country();
            $country->setName('Belgium');
            $country->setCode('BE');
            $country->setIso3('BEL');
            $country->setPhoneCode('+32');
            $this->entityManager->persist($country);
        }

        $city = $this->entityManager->getRepository(City::class)->findOneBy(['name' => 'Brussels', 'country' => $country]);
        if (!$city) {
            $city = new City();
            $city->setName('Brussels');
            $city->setCountry($country);
            $this->entityManager->persist($city);
        }

        $admin = new User();
        $admin->setEmail($email);
        $admin->setFirstName($firstName);
        $admin->setLastName($lastName);
        $admin->setPhone('0000000000');
        $admin->setAddress('Admin Address');
        $admin->setPostalCode('1000');
        $admin->setCity($city);
        $admin->setCountry($country);
        $admin->setRole($adminRole);
        $admin->setIsActive(true);
        $admin->setIsEmailVerified(true);
        $admin->setEmailVerifiedAt(new \DateTime());

        $hashedPassword = $this->passwordHasher->hashPassword($admin, $password);
        $admin->setPassword($hashedPassword);

        $this->entityManager->persist($admin);
        $this->entityManager->flush();

        $io->success('Admin user created successfully!');
        $io->table(['Field', 'Value'], [
            ['Email', $email],
            ['First Name', $firstName],
            ['Last Name', $lastName],
            ['Roles', 'ROLE_ADMIN']
        ]);

        return Command::SUCCESS;
    }
}