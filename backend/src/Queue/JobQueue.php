<?php

declare(strict_types=1);

namespace Leviair\Queue;

use DateTimeImmutable;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Database\TransactionRunner;
use PDO;
use Throwable;

/**
 * Cola de trabajos en MySQL (tabla jobs), sin Redis.
 *
 * - push() escribe en la transacción en curso: si la operación que encola falla, el
 *   trabajo tampoco existe (y si se confirma, el trabajo no se pierde).
 * - reserve() reclama el siguiente trabajo con SELECT … FOR UPDATE SKIP LOCKED: varios
 *   workers a la vez nunca reservan el mismo.
 * - Completado: se borra. Fallido: se reintenta con espera creciente hasta MAX_ATTEMPTS;
 *   después queda como «failed» para revisarlo.
 * - Un trabajo reservado por un worker que murió vuelve a la cola pasados STALE_MINUTES.
 */
final readonly class JobQueue
{
    public const int MAX_ATTEMPTS = 5;
    public const int STALE_MINUTES = 10;

    /** Espera antes de cada reintento, en minutos (1.º, 2.º, 3.º, 4.º). */
    private const array BACKOFF_MINUTES = [1, 5, 15, 60];

    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private PDO $pdo,
        private TransactionRunner $transactions,
        private Clock $clock,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public function push(string $type, array $payload, ?DateTimeImmutable $availableAt = null): int
    {
        $now = $this->clock->now()->format(self::FORMAT);
        $this->pdo->prepare(
            'INSERT INTO jobs (type, payload, status, attempts, available_at, created_at, updated_at) VALUES (?, ?, ?, 0, ?, ?, ?)',
        )->execute([
            $type,
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'pending',
            ($availableAt ?? $this->clock->now())->format(self::FORMAT),
            $now,
            $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function reserve(): ?Job
    {
        return $this->transactions->run(function (): ?Job {
            $now = $this->clock->now()->format(self::FORMAT);
            $statement = $this->pdo->prepare(
                "SELECT id, type, payload, attempts FROM jobs
                 WHERE status = 'pending' AND available_at <= ?
                 ORDER BY available_at, id LIMIT 1 FOR UPDATE SKIP LOCKED",
            );
            $statement->execute([$now]);
            $row = $statement->fetch();
            if (!is_array($row)) {
                return null;
            }

            $this->pdo->prepare("UPDATE jobs SET status = 'processing', attempts = attempts + 1, reserved_at = ?, updated_at = ? WHERE id = ?")
                ->execute([$now, $now, (int) $row['id']]);

            $payload = json_decode((string) $row['payload'], true, 512, JSON_THROW_ON_ERROR);

            return new Job((int) $row['id'], (string) $row['type'], is_array($payload) ? $payload : [], (int) $row['attempts'] + 1);
        });
    }

    public function complete(Job $job): void
    {
        $this->pdo->prepare('DELETE FROM jobs WHERE id = ?')->execute([$job->id]);
    }

    public function fail(Job $job, Throwable $error): void
    {
        $now = $this->clock->now();
        $message = mb_substr(sprintf('%s: %s', $error::class, $error->getMessage()), 0, 500);

        if ($job->attempts >= self::MAX_ATTEMPTS) {
            $this->pdo->prepare("UPDATE jobs SET status = 'failed', reserved_at = NULL, last_error = ?, updated_at = ? WHERE id = ?")
                ->execute([$message, $now->format(self::FORMAT), $job->id]);

            return;
        }

        $delay = self::BACKOFF_MINUTES[min($job->attempts, count(self::BACKOFF_MINUTES)) - 1];
        $this->pdo->prepare("UPDATE jobs SET status = 'pending', reserved_at = NULL, available_at = ?, last_error = ?, updated_at = ? WHERE id = ?")
            ->execute([$now->modify(sprintf('+%d minutes', $delay))->format(self::FORMAT), $message, $now->format(self::FORMAT), $job->id]);
    }

    /**
     * Devuelve a la cola los trabajos reservados hace demasiado (worker caído).
     */
    public function releaseStale(): int
    {
        $now = $this->clock->now();
        $statement = $this->pdo->prepare(
            "UPDATE jobs SET status = 'pending', reserved_at = NULL, updated_at = ? WHERE status = 'processing' AND reserved_at < ?",
        );
        $statement->execute([$now->format(self::FORMAT), $now->modify(sprintf('-%d minutes', self::STALE_MINUTES))->format(self::FORMAT)]);

        return $statement->rowCount();
    }

    public function purgeFailed(DateTimeImmutable $before): int
    {
        $statement = $this->pdo->prepare("DELETE FROM jobs WHERE status = 'failed' AND updated_at < ?");
        $statement->execute([$before->format(self::FORMAT)]);

        return $statement->rowCount();
    }
}
