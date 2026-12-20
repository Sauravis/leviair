<?php

declare(strict_types=1);

namespace Leviair\Auth\Service;

use DateTimeImmutable;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Http\ApiException;
use PDO;

/**
 * Control de intentos de inicio de sesión (tabla login_attempts).
 *
 * - Por correo: 5 fallos en 15 minutos bloquean ese correo. Un inicio correcto
 *   reinicia la cuenta.
 * - Por IP: 20 fallos en 15 minutos bloquean esa IP (frena el rociado de
 *   contraseñas contra muchos correos).
 *
 * El bloqueo se levanta solo, cuando el fallo más antiguo sale de la ventana.
 */
final readonly class LoginThrottle
{
    public const int WINDOW_SECONDS = 900;
    public const int MAX_FAILURES_PER_EMAIL = 5;
    public const int MAX_FAILURES_PER_IP = 20;

    public function __construct(
        private PDO $pdo,
        private Clock $clock,
    ) {}

    /**
     * @throws ApiException 429 si el correo o la IP están bloqueados
     */
    public function assertNotLocked(string $email, string $ip): void
    {
        $now = $this->clock->now();
        $windowStart = $now->modify(sprintf('-%d seconds', self::WINDOW_SECONDS));

        $lastSuccess = $this->pdo->prepare('SELECT MAX(created_at) FROM login_attempts WHERE email = ? AND success = 1');
        $lastSuccess->execute([$email]);
        $lastSuccessAt = $lastSuccess->fetchColumn();

        $emailSince = is_string($lastSuccessAt) && $lastSuccessAt > $windowStart->format('Y-m-d H:i:s')
            ? $lastSuccessAt
            : $windowStart->format('Y-m-d H:i:s');

        $retryAfter = max(
            $this->retryAfter('email', $email, $emailSince, self::MAX_FAILURES_PER_EMAIL, $now),
            $this->retryAfter('ip', $ip, $windowStart->format('Y-m-d H:i:s'), self::MAX_FAILURES_PER_IP, $now),
        );

        if ($retryAfter > 0) {
            throw ApiException::tooManyRequests(
                $retryAfter,
                sprintf('Demasiados intentos fallidos. Vuelve a intentarlo dentro de %d minutos.', (int) ceil($retryAfter / 60)),
            );
        }
    }

    public function recordFailure(string $email, string $ip): void
    {
        $this->record($email, $ip, false);
    }

    public function recordSuccess(string $email, string $ip): void
    {
        $this->record($email, $ip, true);
    }

    /**
     * @param 'email'|'ip' $column
     *
     * @return int segundos hasta que se pueda volver a intentar (0 si no hay bloqueo)
     */
    private function retryAfter(string $column, string $value, string $since, int $max, DateTimeImmutable $now): int
    {
        // El max-ésimo fallo más reciente marca cuándo se libera un intento.
        $statement = $this->pdo->prepare(
            "SELECT created_at FROM login_attempts
             WHERE {$column} = :value AND success = 0 AND created_at > :since
             ORDER BY created_at DESC LIMIT 1 OFFSET :offset",
        );
        $statement->bindValue('value', $value);
        $statement->bindValue('since', $since);
        $statement->bindValue('offset', $max - 1, PDO::PARAM_INT);
        $statement->execute();
        $oldest = $statement->fetchColumn();

        if (!is_string($oldest)) {
            return 0;
        }

        $unlockAt = (new DateTimeImmutable($oldest . ' UTC'))->getTimestamp() + self::WINDOW_SECONDS;

        return max(0, $unlockAt - $now->getTimestamp());
    }

    private function record(string $email, string $ip, bool $success): void
    {
        $this->pdo->prepare('INSERT INTO login_attempts (email, ip, success, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$email, $ip, $success ? 1 : 0, $this->clock->now()->format('Y-m-d H:i:s')]);
    }
}
