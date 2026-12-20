<?php

declare(strict_types=1);

namespace Leviair\Console;

use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Users\Service\UserService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Crea un administrador. Es la forma de dar de alta el primer usuario en un
 * entorno nuevo (también en producción).
 *
 *   php bin/console app:create-admin --name="Ana Pérez" --email=ana@empresa.es
 *   echo "contraseña" | php bin/console app:create-admin --name=… --email=… --password-stdin
 */
#[AsCommand(name: 'app:create-admin', description: 'Crea un usuario administrador')]
final class CreateAdminCommand extends Command
{
    public function __construct(private readonly UserService $users)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Nombre completo')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Correo electrónico')
            ->addOption('password-stdin', null, InputOption::VALUE_NONE, 'Leer la contraseña de la entrada estándar');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $name = $input->getOption('name');
        $email = $input->getOption('email');

        if ($input->getOption('password-stdin') === true) {
            $password = rtrim((string) fgets(STDIN), "\r\n");
        } else {
            $password = $io->askHidden('Contraseña (mínimo 12 caracteres)');
            $confirmation = $io->askHidden('Repite la contraseña');
            if ($password !== $confirmation) {
                $io->error('Las contraseñas no coinciden.');

                return Command::FAILURE;
            }
        }

        try {
            $user = $this->users->create(null, new Input([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'role' => 'admin',
            ]), ClientContext::system());
        } catch (ApiException $e) {
            $io->error($e->getMessage());
            /** @var array{fields?: array<string, string>} $details */
            $details = $e->details ?? [];
            foreach ($details['fields'] ?? [] as $field => $message) {
                $io->writeln(sprintf('  - %s: %s', $field, $message));
            }

            return Command::FAILURE;
        }

        $io->success(sprintf('Administrador creado: %s (id %d).', (string) $user['email'], (int) $user['id']));

        return Command::SUCCESS;
    }
}
