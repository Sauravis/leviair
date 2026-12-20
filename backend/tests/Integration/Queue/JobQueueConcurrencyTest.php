<?php

declare(strict_types=1);

namespace Leviair\Tests\Integration\Queue;

use Leviair\Queue\JobQueue;
use Leviair\Shared\Config\Settings;
use Leviair\Shared\Database\ConnectionFactory;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Tests\Support\FrozenClock;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Dos workers con conexiones distintas a la vez (sin la transacción envolvente
 * de las demás pruebas: aquí los datos se confirman y se borran al terminar).
 */
final class JobQueueConcurrencyTest extends TestCase
{
    private PDO $first;
    private PDO $second;

    protected function setUp(): void
    {
        $factory = new ConnectionFactory(Settings::fromEnv()->database);
        $this->first = $factory->create();
        $this->second = $factory->create();
        $this->first->exec("DELETE FROM jobs WHERE type = 'concurrency.test'");
    }

    protected function tearDown(): void
    {
        foreach ([$this->first, $this->second] as $pdo) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
        $this->first->exec("DELETE FROM jobs WHERE type = 'concurrency.test'");
    }

    #[Test]
    public function dos_workers_nunca_reservan_el_mismo_trabajo(): void
    {
        $clock = new FrozenClock();
        $queue = new JobQueue($this->first, new TransactionRunner($this->first), $clock);
        $queue->push('concurrency.test', ['n' => 1]);
        $queue->push('concurrency.test', ['n' => 2]);

        $workerA = new JobQueue($this->first, new TransactionRunner($this->first), $clock);
        $workerB = new JobQueue($this->second, new TransactionRunner($this->second), $clock);

        // El worker A reserva el primero y mantiene el bloqueo (transacción abierta).
        $this->first->beginTransaction();
        $a = $workerA->reserve();

        // El worker B no espera ni lo repite: salta la fila bloqueada y coge el siguiente.
        $started = microtime(true);
        $b = $workerB->reserve();
        self::assertLessThan(2.0, microtime(true) - $started, 'SKIP LOCKED no espera al bloqueo.');

        self::assertNotNull($a);
        self::assertNotNull($b);
        self::assertNotSame($a->id, $b->id);

        // Con todo reservado, un tercer intento no obtiene nada.
        self::assertNull($workerB->reserve());
        $this->first->commit();
    }
}
