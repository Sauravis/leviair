<?php

declare(strict_types=1);

namespace Leviair\Tests\Integration\Worker;

use Leviair\Audit\AuditRetention;
use Leviair\Queue\JobQueue;
use Leviair\Shared\Config\AuditSettings;
use Leviair\Shared\Config\Settings;
use Leviair\Shared\Database\ConnectionFactory;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Tests\Support\DatabaseTestCase;
use Leviair\Tests\Support\FrozenClock;
use Leviair\Worker\Housekeeping;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;

final class HousekeepingTest extends DatabaseTestCase
{
    #[Test]
    public function borra_intentos_antiguos_tokens_caducados_y_trabajos_fallidos_viejos(): void
    {
        $clock = new FrozenClock('2026-12-20 10:00:00');
        $user = $this->createUser();
        $this->pdo->exec('DELETE FROM login_attempts');
        $this->pdo->exec('DELETE FROM password_resets');
        $this->pdo->exec("DELETE FROM jobs WHERE status = 'failed'");

        $attempt = $this->pdo->prepare("INSERT INTO login_attempts (email, ip, success, created_at) VALUES ('a@leviair.test', '203.0.113.1', 0, ?)");
        $attempt->execute(['2026-11-19 09:59:59']); // 31 días: se borra
        $attempt->execute(['2026-11-21 10:00:00']); // 29 días: se queda

        $reset = $this->pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)');
        $reset->execute([$user, str_repeat('a', 64), '2026-12-19 09:00:00', '2026-12-19 08:00:00']); // caducó hace 25 h: se borra
        $reset->execute([$user, str_repeat('b', 64), '2026-12-20 09:30:00', '2026-12-20 08:30:00']); // caducó hace 30 min: se queda
        $reset->execute([$user, str_repeat('c', 64), '2026-12-20 10:30:00', '2026-12-20 09:30:00']); // vigente

        $job = $this->pdo->prepare("INSERT INTO jobs (type, payload, status, attempts, available_at, created_at, updated_at) VALUES ('mail.send', '{}', ?, 5, ?, ?, ?)");
        $job->execute(['failed', '2026-11-01 00:00:00', '2026-11-01 00:00:00', '2026-11-01 00:00:00']); // fallido hace 49 días: se borra
        $job->execute(['failed', '2026-12-10 00:00:00', '2026-12-10 00:00:00', '2026-12-10 00:00:00']); // fallido reciente: se queda
        $job->execute(['pending', '2026-11-01 00:00:00', '2026-11-01 00:00:00', '2026-11-01 00:00:00']); // pendiente: nunca se borra

        $retention = new AuditRetention(new ConnectionFactory(Settings::fromEnv()->database), new AuditSettings(365), new NullLogger());
        $task = new Housekeeping($this->pdo, new JobQueue($this->pdo, new TransactionRunner($this->pdo), $clock), $retention, $clock);

        self::assertSame(3, $task->run());
        self::assertSame(1, $this->rows('login_attempts'));
        self::assertSame(2, $this->rows('password_resets'));
        $statuses = $this->pdo->query("SELECT status FROM jobs WHERE type = 'mail.send' AND created_at < '2026-12-15' ORDER BY status");
        self::assertNotFalse($statuses);
        self::assertSame(['failed', 'pending'], $statuses->fetchAll(PDO::FETCH_COLUMN));
        self::assertSame(0, $task->run(), 'Una segunda pasada no encuentra nada');
    }

    private function rows(string $table): int
    {
        $statement = $this->pdo->query("SELECT COUNT(*) FROM {$table}");
        self::assertNotFalse($statement);

        return (int) $statement->fetchColumn();
    }
}
