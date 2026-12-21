<?php

declare(strict_types=1);

namespace Leviair\Console;

use Leviair\Console\Demo\DemoClock;
use Leviair\Console\Demo\DemoDataLoader;
use Leviair\Kernel;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Config\Settings;
use Leviair\Shared\Database\ConnectionFactory;
use Leviair\Shared\Database\DatabaseAccount;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * BORRA los datos de usuarios, organización, tickets e inventario y carga datos de demostración
 * (unas seis semanas de actividad simulada; ver DemoDataLoader). Lo usan el desarrollo local y
 * las pruebas end-to-end. Se niega a ejecutarse en producción.
 */
#[AsCommand(name: 'app:demo-reset', description: 'Reinicia la base de datos con datos de demostración (solo desarrollo)')]
final class DemoResetCommand extends Command
{
    public const string DEMO_PASSWORD = 'Leviair.Demo.2026';

    /** Tablas que se vacían, en orden compatible con las claves foráneas. */
    private const array TABLES = [
        'ticket_assets', 'asset_history', 'asset_assignments', 'assets', 'locations', 'asset_categories',
        'notifications', 'jobs', 'ticket_history', 'ticket_attachments', 'ticket_comments', 'tickets', 'ticket_categories',
        'support_group_user', 'password_resets', 'login_attempts', 'audit_logs', 'users', 'support_groups', 'departments',
    ];

    public function __construct(
        private readonly ConnectionFactory $connections,
        private readonly Settings $settings,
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

        if (!$this->connections->isConfigured(DatabaseAccount::Owner)) {
            $io->error('Hace falta la cuenta propietaria (DB_PASSWORD), que el contenedor no recibe. Usa `make demo`.');

            return Command::FAILURE;
        }

        if ($input->getOption('force') !== true && !$io->confirm(sprintf('Se BORRARÁN los usuarios de la base de datos «%s». ¿Continuar?', $this->settings->database->database), false)) {
            return Command::SUCCESS;
        }

        // Vaciar tablas (también audit_logs) es DDL: solo lo puede hacer la cuenta
        // propietaria, nunca la de la aplicación. Este comando no existe en producción.
        $owner = $this->connections->create(DatabaseAccount::Owner);
        $owner->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::TABLES as $table) {
            $owner->exec("TRUNCATE TABLE {$table}");
        }
        $owner->exec('SET FOREIGN_KEY_CHECKS = 1');

        // Los casos de uso se toman de un contenedor propio cuyo reloj mueve el cargador.
        $clock = new DemoClock();
        $loader = Kernel::container([Clock::class => $clock, DemoClock::class => $clock])->get(DemoDataLoader::class);
        assert($loader instanceof DemoDataLoader);
        $rows = $loader->load();
        $this->purgeUploads();

        $io->success('Datos de demostración cargados.');
        $io->table(['Correo', 'Rol'], $rows);
        $io->writeln(sprintf('Contraseña de todos los usuarios de demostración: <info>%s</info>', self::DEMO_PASSWORD));

        return Command::SUCCESS;
    }

    /**
     * Borra los adjuntos que quedaran en disco: sus registros se acaban de vaciar.
     */
    private function purgeUploads(): void
    {
        foreach (glob($this->settings->uploadsPath . '/*') ?: [] as $file) {
            if (preg_match('/^[a-f0-9]{64}$/', basename($file)) === 1) {
                unlink($file);
            }
        }
    }
}
