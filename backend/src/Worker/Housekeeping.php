<?php

declare(strict_types=1);

namespace Leviair\Worker;

use Leviair\Audit\AuditRetention;
use Leviair\Queue\JobQueue;
use Leviair\Shared\Clock\Clock;
use PDO;

/**
 * Limpieza periódica (cada hora):
 *
 * - login_attempts de más de 30 días (el límite de intentos solo mira 15 minutos;
 *   el resto se conserva un tiempo por si hay que investigar un ataque);
 * - tokens de recuperación caducados o usados hace más de un día;
 * - trabajos fallidos de la cola de más de 30 días;
 * - entradas de auditoría vencidas (AUDIT_RETENTION_DAYS), con la cuenta de retención.
 */
final readonly class Housekeeping implements ScheduledTask
{
    public const int LOGIN_ATTEMPTS_DAYS = 30;
    public const int PASSWORD_RESETS_GRACE_HOURS = 24;
    public const int FAILED_JOBS_DAYS = 30;

    public function __construct(
        private PDO $pdo,
        private JobQueue $queue,
        private AuditRetention $auditRetention,
        private Clock $clock,
    ) {}

    public function name(): string
    {
        return 'housekeeping';
    }

    public function intervalSeconds(): int
    {
        return 3600;
    }

    public function run(): int
    {
        $now = $this->clock->now();

        $attempts = $this->pdo->prepare('DELETE FROM login_attempts WHERE created_at < ?');
        $attempts->execute([$now->modify(sprintf('-%d days', self::LOGIN_ATTEMPTS_DAYS))->format('Y-m-d H:i:s')]);

        // Un token usado también ha caducado o caducará en menos de una hora (vida de 60 minutos).
        $resets = $this->pdo->prepare('DELETE FROM password_resets WHERE expires_at < ?');
        $resets->execute([$now->modify(sprintf('-%d hours', self::PASSWORD_RESETS_GRACE_HOURS))->format('Y-m-d H:i:s')]);

        return $attempts->rowCount()
            + $resets->rowCount()
            + $this->queue->purgeFailed($now->modify(sprintf('-%d days', self::FAILED_JOBS_DAYS)))
            + $this->auditRetention->purge($now);
    }
}
