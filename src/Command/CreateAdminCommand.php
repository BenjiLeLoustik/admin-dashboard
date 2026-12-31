<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use NeoPHP\Package\Orm\Contract\EntityManagerInterface;
use NeoPHP\Package\Security\Hasher\UserPasswordHasher;
use NeoPHP\Process\Console\Attribute\AsCommand;
use NeoPHP\Process\Console\Contract\AbstractConsole;
use NeoPHP\Process\Console\Contract\InputInterface;
use NeoPHP\Process\Console\Contract\OutputInterface;
use NeoPHP\Process\Console\IO\InputArgument;
use RuntimeException;

#[AsCommand(name: 'app:admin', description: 'Creates an administrator, or changes the password of an existing one')]
class CreateAdminCommand extends AbstractConsole
{
    private const MIN_LENGTH = 12;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $users,
        private UserPasswordHasher $hasher,
    ) {
    }

    protected function configure(InputInterface $input, OutputInterface $output): void
    {
        $input->addArgument('email', InputArgument::REQUIRED, 'Email');
        $this->addExample('app:admin moi@example.com');
    }

    protected function do(InputInterface $input, OutputInterface $output): int
    {
        $email = mb_strtolower(trim((string) $input->getArgument('email')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $output->error('Adresse email invalide.');

            return self::FAILURE;
        }

        if (!$input->isInteractive()) {
            $output->error('Le mot de passe est demandé au clavier : lance la commande sans -n.');

            return self::FAILURE;
        }

        // Asked, never given as an argument: it would stay in the shell history
        $password = (string) $output->secret(
            sprintf('Mot de passe (%d caractères minimum)', self::MIN_LENGTH),
            static fn (?string $value): string => mb_strlen((string) $value) >= self::MIN_LENGTH
                ? (string) $value
                : throw new RuntimeException(sprintf('%d caractères minimum.', self::MIN_LENGTH)),
        );

        $user = $this->users->findOneBy(['email' => $email]);
        $created = $user === null;
        $user ??= (new User())->setEmail($email);
        $user->setRoles(['ROLE_ADMIN']);
        $user->setPassword($this->hasher->hashPassword($user, $password));

        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $output->success(sprintf($created ? 'Administrateur %s créé.' : 'Mot de passe de %s modifié.', $email));

        return self::SUCCESS;
    }
}
