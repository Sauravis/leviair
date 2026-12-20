<?php

declare(strict_types=1);

namespace Leviair\Tests\Integration\Queue;

use Leviair\Queue\JobHandler;
use Leviair\Queue\JobQueue;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Tests\Support\DatabaseTestCase;
use Leviair\Tests\Support\FrozenClock;
use Leviair\Worker\ScheduledTask;
use Leviair\Worker\Worker;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use RuntimeException;

final class JobQueueTest extends DatabaseTestCase
{
    private FrozenClock $clock;
    private JobQueue $queue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock();
        $this->queue = new JobQueue($this->pdo, new TransactionRunner($this->pdo), $this->clock);
    }

    #[Test]
    public function reserva_en_orden_y_borra_los_completados(): void
    {
        $first = $this->queue->push('mail.send', ['to' => 'a@leviair.test']);
        $second = $this->queue->push('mail.send', ['to' => 'b@leviair.test']);

        $job = $this->queue->reserve();
        self::assertNotNull($job);
        self::assertSame($first, $job->id);
        self::assertSame(['to' => 'a@leviair.test'], $job->payload);
        self::assertSame(1, $job->attempts);
        self::assertSame('processing', $this->jobStatus($first));

        $this->queue->complete($job);
        self::assertNull($this->jobStatus($first));
        self::assertSame($second, $this->queue->reserve()?->id);
        self::assertNull($this->queue->reserve(), 'No quedan trabajos disponibles.');
    }

    #[Test]
    public function respeta_la_fecha_de_disponibilidad(): void
    {
        $this->queue->push('mail.send', [], $this->clock->now()->modify('+10 minutes'));

        self::assertNull($this->queue->reserve());
        $this->clock->advance(600);
        self::assertNotNull($this->queue->reserve());
    }

    #[Test]
    public function reintenta_con_espera_creciente_y_acaba_en_fallido(): void
    {
        $id = $this->queue->push('mail.send', []);
        $waits = [];

        for ($attempt = 1; $attempt <= JobQueue::MAX_ATTEMPTS; ++$attempt) {
            $job = $this->queue->reserve();
            self::assertNotNull($job, "Intento {$attempt}");
            self::assertSame($attempt, $job->attempts);
            $this->queue->fail($job, new RuntimeException('SMTP caído'));

            if ($attempt < JobQueue::MAX_ATTEMPTS) {
                self::assertSame('pending', $this->jobStatus($id));
                self::assertNull($this->queue->reserve(), 'Espera antes del siguiente intento.');
                $waits[] = $this->secondsUntilAvailable($id);
                $this->clock->advance($this->secondsUntilAvailable($id));
            }
        }

        self::assertSame([60, 300, 900, 3600], $waits);
        self::assertSame('failed', $this->jobStatus($id));
        self::assertNull($this->queue->reserve(), 'Un trabajo fallido no se vuelve a reservar.');
        self::assertStringContainsString('SMTP caído', (string) $this->column($id, 'last_error'));
    }

    #[Test]
    public function devuelve_a_la_cola_los_trabajos_abandonados(): void
    {
        $id = $this->queue->push('mail.send', []);
        self::assertNotNull($this->queue->reserve());

        $this->clock->advance(JobQueue::STALE_MINUTES * 60 - 1);
        self::assertSame(0, $this->queue->releaseStale());

        $this->clock->advance(2);
        self::assertSame(1, $this->queue->releaseStale());
        self::assertSame('pending', $this->jobStatus($id));
        self::assertSame(2, $this->queue->reserve()?->attempts);
    }

    #[Test]
    public function el_worker_procesa_la_cola_y_un_fallo_no_lo_detiene(): void
    {
        $handler = new class implements JobHandler {
            /** @var list<array<string, mixed>> */
            public array $handled = [];

            public function type(): string
            {
                return 'demo';
            }

            public function handle(array $payload): void
            {
                if (($payload['fail'] ?? false) === true) {
                    throw new RuntimeException('Fallo simulado');
                }
                $this->handled[] = $payload;
            }
        };
        $broken = $this->queue->push('demo', ['fail' => true]);
        $unknown = $this->queue->push('desconocido', []);
        $this->queue->push('demo', ['n' => 1]);

        $worker = new Worker($this->queue, [$handler], [], $this->clock, new NullLogger());

        self::assertSame(3, $worker->processJobs(10));
        self::assertSame([['n' => 1]], $handler->handled);
        self::assertSame('pending', $this->jobStatus($broken), 'Se reintentará.');
        self::assertSame('pending', $this->jobStatus($unknown));
        self::assertStringContainsString('desconocido', (string) $this->column($unknown, 'last_error'));
    }

    #[Test]
    public function el_worker_ejecuta_cada_tarea_segun_su_intervalo(): void
    {
        $task = new class implements ScheduledTask {
            public int $runs = 0;

            public function name(): string
            {
                return 'contador';
            }

            public function intervalSeconds(): int
            {
                return 60;
            }

            public function run(): int
            {
                return ++$this->runs;
            }
        };
        $failing = new class implements ScheduledTask {
            public function name(): string
            {
                return 'rota';
            }

            public function intervalSeconds(): int
            {
                return 60;
            }

            public function run(): int
            {
                throw new RuntimeException('Fallo simulado');
            }
        };
        $worker = new Worker($this->queue, [], [$failing, $task], $this->clock, new NullLogger());

        self::assertSame(['contador' => 1], $worker->runDueTasks());
        self::assertSame([], $worker->runDueTasks(), 'No le toca hasta pasado su intervalo.');
        $this->clock->advance(60);
        self::assertSame(['contador' => 2], $worker->runDueTasks());
        self::assertSame(['contador' => 3], $worker->runDueTasks(force: true));
    }

    private function jobStatus(int $id): ?string
    {
        $value = $this->column($id, 'status');

        return $value === null ? null : (string) $value;
    }

    private function secondsUntilAvailable(int $id): int
    {
        $available = (string) $this->column($id, 'available_at');

        return strtotime($available . ' UTC') - $this->clock->now()->getTimestamp();
    }

    private function column(int $id, string $column): mixed
    {
        $statement = $this->pdo->prepare("SELECT {$column} FROM jobs WHERE id = ?");
        $statement->execute([$id]);
        $value = $statement->fetchColumn();

        return $value === false ? null : $value;
    }
}
