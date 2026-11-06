<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Console;

use App\Identity\Application\Command\RegisterUser\RegisterUserCommand;
use App\Identity\Application\Command\RegisterUser\RegisterUserHandler;
use App\Identity\Domain\Enums\UserStatus;
use App\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Identity\Domain\Repositories\UserRepositoryInterface;
use App\Identity\Domain\ValueObjects\RoleSlugValueObject;
use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Identity\Domain\ValueObjects\UsernameValueObject;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpKernel\KernelInterface;

#[AsCommand(
    name: 'app:seed:demo-users',
    description: 'Crea usuarios de prueba para coordinador, tecnico y supervisor.',
)]
final class SeedDemoUsersCommand extends Command
{
    private const array DEMO_USERS = [
        'coordinador' => 'coordinador',
        'tecnico' => 'tecnico',
        'supervisor' => 'supervisor_tecnico',
    ];

    public function __construct(
        private readonly RegisterUserHandler $registerUserHandler,
        private readonly RoleRepositoryInterface $roleRepository,
        private readonly UserRepositoryInterface $userRepository,
        private readonly KernelInterface $kernel,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('password', 'p', InputOption::VALUE_REQUIRED, 'Contraseña común para los usuarios demo', 'Orbis2026!')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Permite ejecutar el comando fuera de dev');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ($this->kernel->getEnvironment() !== 'dev' && !$input->getOption('force')) {
            $io->error('Este comando solo debe ejecutarse en dev. Usa --force para forzarlo.');

            return Command::FAILURE;
        }

        $password = (string) $input->getOption('password');

        if (strlen($password) < 6) {
            $io->error('La contraseña debe tener al menos 6 caracteres.');

            return Command::FAILURE;
        }

        $io->title('Seed: Usuarios demo');

        foreach (self::DEMO_USERS as $username => $roleSlug) {
            $existingUser = $this->userRepository->findByUsername(new UsernameValueObject($username));

            if ($existingUser !== null) {
                if ($existingUser->status() === UserStatus::UNVERIFIED) {
                    $existingUser->activate();
                    $this->userRepository->save($existingUser);
                    $io->success("Usuario '$username' activado.");
                } else {
                    $io->note("Usuario '$username' ya existe; se omite.");
                }

                continue;
            }

            $role = $this->roleRepository->findBySlug(new RoleSlugValueObject($roleSlug));

            if ($role === null) {
                $io->warning("Rol '$roleSlug' no encontrado; se omite '$username'. Ejecuta app:roles:seed primero.");

                continue;
            }

            $userId = ($this->registerUserHandler)(new RegisterUserCommand(
                username: $username,
                rawPassword: $password,
                roleId: (string) $role->id(),
            ));

            $user = $this->userRepository->findById(new UserIdValueObject($userId));
            if ($user !== null && $user->status() === UserStatus::UNVERIFIED) {
                $user->activate();
                $this->userRepository->save($user);
            }

            $io->success("Usuario '$username' creado con rol '$roleSlug'.");
        }

        $io->success([
            'Usuarios demo listos.',
            "  Password: $password",
        ]);

        return Command::SUCCESS;
    }
}
