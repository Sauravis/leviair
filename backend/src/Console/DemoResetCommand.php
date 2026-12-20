<?php

declare(strict_types=1);

namespace Leviair\Console;

use Leviair\Shared\Config\Settings;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Users\Repository\DepartmentRepository;
use Leviair\Users\Repository\SupportGroupRepository;
use Leviair\Users\Service\UserService;
use PDO;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * BORRA los datos de usuarios y organización y carga datos de demostración
 * deterministas. Lo usan el desarrollo local y las pruebas end-to-end.
 * Se niega a ejecutarse en producción.
 */
#[AsCommand(name: 'app:demo-reset', description: 'Reinicia la base de datos con datos de demostración (solo desarrollo)')]
final class DemoResetCommand extends Command
{
    public const string DEMO_PASSWORD = 'Leviair.Demo.2026';

    /** Tablas que se vacían, en orden compatible con las claves foráneas. */
    private const array TABLES = ['support_group_user', 'password_resets', 'login_attempts', 'audit_logs', 'users', 'support_groups', 'departments'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly Settings $settings,
        private readonly UserService $users,
        private readonly DepartmentRepository $departments,
        private readonly SupportGroupRepository $groups,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'No pedir confirmación');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ($this->settings->environment->isProduction()) {
            $io->error('Este comando no se puede ejecutar en producción.');

            return Command::FAILURE;
        }

        if ($input->getOption('force') !== true && !$io->confirm(sprintf('Se BORRARÁN los usuarios de la base de datos «%s». ¿Continuar?', $this->settings->database->database), false)) {
            return Command::SUCCESS;
        }

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::TABLES as $table) {
            $this->pdo->exec("TRUNCATE TABLE {$table}");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $now = gmdate('Y-m-d H:i:s');
        $systems = $this->departments->insert('Sistemas', $now);
        $finance = $this->departments->insert('Administración y Finanzas', $now);
        $this->departments->insert('Recursos Humanos', $now);
        $n1 = $this->groups->insert('Soporte N1', 'Primer nivel: atención y resolución inicial', $now);
        $n2 = $this->groups->insert('Soporte N2', 'Segundo nivel: incidencias complejas', $now);
        $this->groups->insert('Redes y Comunicaciones', null, $now);

        $demoUsers = [
            ['Ana Administradora', 'admin@leviair.local', 'admin', $systems, []],
            ['Sergio Supervisor', 'supervisor@leviair.local', 'supervisor', $systems, [$n1, $n2]],
            ['Teresa Técnica', 'tecnico@leviair.local', 'technician', $systems, [$n1]],
            ['Ulises Usuario', 'usuario@leviair.local', 'user', $finance, []],
        ];

        $rows = [];
        foreach ($demoUsers as [$name, $email, $role, $departmentId, $groupIds]) {
            $this->users->create(null, new Input([
                'name' => $name,
                'email' => $email,
                'password' => self::DEMO_PASSWORD,
                'role' => $role,
                'departmentId' => $departmentId,
                'groupIds' => $groupIds,
            ]), ClientContext::system());
            $rows[] = [$email, $role];
        }

        $io->success('Datos de demostración cargados.');
        $io->table(['Correo', 'Rol'], $rows);
        $io->writeln(sprintf('Contraseña de todos los usuarios de demostración: <info>%s</info>', self::DEMO_PASSWORD));

        return Command::SUCCESS;
    }
}
