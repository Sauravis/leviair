<?php

declare(strict_types=1);

namespace Leviair\Worker;

use Leviair\Queue\JobHandler;
use Leviair\Queue\JobQueue;
use Leviair\Shared\Clock\Clock;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Una vuelta del worker: recupera trabajos abandonados, ejecuta las tareas
 * periódicas que tocan y procesa la cola.
 *
 * Un fallo en un trabajo o en una tarea se registra y no detiene al worker: el
 * trabajo se reintenta más tarde y la tarea, en su próxima ejecución.
 */
final class Worker
{
    /** @var array<string, JobHandler> */
    private array $handlers = [];

    /** @var array<string, int> nombre de la tarea => marca de tiempo de su última ejecución */
    private array $lastRun = [];

    /**
     * @param iterable<JobHandler>    $handlers
     * @param iterable<ScheduledTask> $tasks
     */
    public function __construct(
        private readonly JobQueue $queue,
        iterable $handlers,
        private readonly iterable $tasks,
        private readonly Clock $clock,
        private readonly LoggerInterface $logger,
    ) {
        foreach ($handlers as $handler) {
            $this->handlers[$handler->type()] = $handler;
        }
    }

    /**
     * @return int trabajos procesados
     */
    public function tick(int $maxJobs = 50): int
    {
        $released = $this->queue->releaseStale();
        if ($released > 0) {
            $this->logger->warning('Trabajos abandonados devueltos a la cola.', ['count' => $released]);
        }

        $this->runDueTasks();

        return $this->processJobs($maxJobs);
    }

    public function processJobs(int $max): int
    {
        $processed = 0;
        while ($processed < $max && ($job = $this->queue->reserve()) !== null) {
            ++$processed;
            $handler = $this->handlers[$job->type] ?? null;

            try {
                if ($handler === null) {
                    throw new RuntimeException(sprintf('No hay ningún manejador para «%s».', $job->type));
                }
                $handler->handle($job->payload);
                $this->queue->complete($job);
            } catch (Throwable $e) {
                $this->queue->fail($job, $e);
                $this->logger->error('Trabajo fallido.', ['job' => $job->id, 'type' => $job->type, 'attempt' => $job->attempts, 'error' => $e->getMessage()]);
            }
        }

        return $processed;
    }

    /**
     * @param bool $force ejecuta todas las tareas aunque no les toque (pruebas y --once)
     *
     * @return array<string, int> tarea => elementos procesados
     */
    public function runDueTasks(bool $force = false): array
    {
        $results = [];
        $now = $this->clock->now()->getTimestamp();

        foreach ($this->tasks as $task) {
            $last = $this->lastRun[$task->name()] ?? null;
            if (!$force && $last !== null && $now - $last < $task->intervalSeconds()) {
                continue;
            }
            $this->lastRun[$task->name()] = $now;

            try {
                $results[$task->name()] = $task->run();
                if ($results[$task->name()] > 0) {
                    $this->logger->info('Tarea periódica ejecutada.', ['task' => $task->name(), 'count' => $results[$task->name()]]);
                }
            } catch (Throwable $e) {
                $this->logger->error('Tarea periódica fallida.', ['task' => $task->name(), 'error' => $e->getMessage()]);
            }
        }

        return $results;
    }
}
