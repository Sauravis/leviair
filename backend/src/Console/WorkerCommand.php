<?php

declare(strict_types=1);

namespace Leviair\Console;

use Leviair\Worker\Worker;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Worker: procesa la cola de trabajos (correo) y las tareas periódicas (SLA,
 * cierre automático y limpieza).
 *
 *   php bin/console app:worker            bucle continuo (servicio «worker» de Docker)
 *   php bin/console app:worker --once     una sola vuelta con todas las tareas (cron, pruebas)
 *
 * Se detiene limpiamente con SIGTERM/SIGINT al terminar la vuelta en curso, y se
 * reinicia solo tras --max-runtime segundos para no acumular memoria.
 */
#[AsCommand(name: 'app:worker', description: 'Procesa la cola de trabajos y las tareas periódicas.')]
final class WorkerCommand extends Command
{
    public const string HEARTBEAT_FILE = '/tmp/leviair-worker.heartbeat';

    private bool $stop = false;

    public function __construct(
        private readonly Worker $worker,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('once', null, InputOption::VALUE_NONE, 'Ejecuta una vuelta con todas las tareas y termina')
            ->addOption('sleep', null, InputOption::VALUE_REQUIRED, 'Segundos de espera cuando no hay trabajo', '2')
            ->addOption('max-runtime', null, InputOption::VALUE_REQUIRED, 'Segundos antes de terminar (Docker lo reinicia)', '3600');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('once') === true) {
            $tasks = $this->worker->runDueTasks(force: true);
            $jobs = $this->worker->processJobs(PHP_INT_MAX);
            foreach ($tasks as $name => $count) {
                $output->writeln(sprintf('%s: %d', $name, $count));
            }
            $output->writeln(sprintf('Trabajos procesados: %d', $jobs));

            return Command::SUCCESS;
        }

        $sleep = max(1, (int) $input->getOption('sleep'));
        $deadline = time() + max(60, (int) $input->getOption('max-runtime'));
        $this->listenForSignals();
        $this->logger->info('Worker iniciado.');

        while (!$this->stop && time() < $deadline) {
            touch(self::HEARTBEAT_FILE);

            try {
                $processed = $this->worker->tick();
            } catch (Throwable $e) {
                // Por ejemplo, la base de datos aún no está lista o sin migrar: se reintenta.
                $this->logger->error('Error en el worker.', ['error' => $e->getMessage()]);
                $processed = 0;
            }

            if ($processed === 0) {
                sleep($sleep);
            }
        }

        $this->logger->info('Worker detenido.');

        return Command::SUCCESS;
    }

    private function listenForSignals(): void
    {
        if (!function_exists('pcntl_async_signals')) {
            return;
        }

        pcntl_async_signals(true);
        $stop = function (): void {
            $this->stop = true;
        };
        pcntl_signal(SIGTERM, $stop);
        pcntl_signal(SIGINT, $stop);
    }
}
