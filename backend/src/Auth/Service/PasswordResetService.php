<?php

declare(strict_types=1);

namespace Leviair\Auth\Service;

use Leviair\Audit\AuditLogger;
use Leviair\Auth\Domain\PasswordPolicy;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Config\Settings;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Mail\Mailer;
use Leviair\Users\Repository\UserRepository;
use PDO;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Throwable;

/**
 * Recuperación de contraseña por correo con un token de un solo uso.
 *
 * - La respuesta es siempre la misma, exista o no el correo (no se enumeran usuarios).
 * - Solo se guarda el hash SHA-256 del token. Caduca a los 60 minutos.
 * - Máximo 3 solicitudes por usuario cada 15 minutos.
 * - Al restablecer, se invalidan todas las sesiones y los demás tokens del usuario.
 */
final readonly class PasswordResetService
{
    public const int TOKEN_TTL_MINUTES = 60;
    public const int MAX_REQUESTS_PER_WINDOW = 3;
    public const int REQUEST_WINDOW_MINUTES = 15;

    public function __construct(
        private PDO $pdo,
        private UserRepository $users,
        private PasswordHasher $hasher,
        private LoginThrottle $throttle,
        private Mailer $mailer,
        private AuditLogger $audit,
        private TransactionRunner $transactions,
        private Clock $clock,
        private Settings $settings,
        private LoggerInterface $logger,
    ) {}

    public function request(string $email, ClientContext $client): void
    {
        $account = $this->users->findForLogin($email);
        if ($account === null || !$account['is_active'] || $this->tooManyRecentRequests($account['id'])) {
            return;
        }

        $now = $this->clock->now();
        $token = bin2hex(random_bytes(32));

        $this->pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)')
            ->execute([
                $account['id'],
                hash('sha256', $token),
                $now->modify(sprintf('+%d minutes', self::TOKEN_TTL_MINUTES))->format('Y-m-d H:i:s'),
                $now->format('Y-m-d H:i:s'),
            ]);

        $this->audit->record($account['id'], 'auth.password_reset_requested', 'user', $account['id'], $client);

        $link = sprintf('%s/restablecer-contrasena?token=%s', $this->settings->appUrl, $token);

        try {
            $this->mailer->send(
                $account['email'],
                'LEVIAIR · Restablecer tu contraseña',
                implode("\n", [
                    'Hola:',
                    '',
                    'Hemos recibido una solicitud para restablecer la contraseña de tu cuenta de LEVIAIR.',
                    'Para elegir una contraseña nueva, abre este enlace:',
                    '',
                    $link,
                    '',
                    sprintf('El enlace caduca en %d minutos y solo se puede usar una vez.', self::TOKEN_TTL_MINUTES),
                    'Si no has sido tú, ignora este mensaje: tu contraseña no cambiará.',
                ]),
            );
        } catch (Throwable $e) {
            // No se revela al cliente (la respuesta siempre es la misma); queda en el log.
            $this->logger->error('No se pudo enviar el correo de recuperación.', ['user_id' => $account['id'], 'error' => $e->getMessage()]);
        }
    }

    public function reset(string $token, #[SensitiveParameter] string $newPassword, ClientContext $client): void
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            throw ApiException::invalidResetToken();
        }

        $now = $this->clock->now()->format('Y-m-d H:i:s');

        $statement = $this->pdo->prepare(
            'SELECT pr.id, u.id AS user_id, u.email FROM password_resets pr JOIN users u ON u.id = pr.user_id
             WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > ? AND u.is_active = 1',
        );
        $statement->execute([hash('sha256', $token), $now]);
        $reset = $statement->fetch();

        if (!is_array($reset)) {
            throw ApiException::invalidResetToken();
        }

        $resetId = (int) $reset['id'];
        $userId = (int) $reset['user_id'];
        $email = (string) $reset['email'];

        $violation = PasswordPolicy::violation($newPassword, $email);
        if ($violation !== null) {
            throw ApiException::validation(['password' => $violation]);
        }

        $this->transactions->run(function () use ($resetId, $userId, $email, $newPassword, $now, $client): void {
            // Se reclama el token de forma atómica: si dos peticiones usan el mismo
            // token a la vez, solo una lo consigue.
            $claim = $this->pdo->prepare('UPDATE password_resets SET used_at = ? WHERE id = ? AND used_at IS NULL');
            $claim->execute([$now, $resetId]);
            if ($claim->rowCount() !== 1) {
                throw ApiException::invalidResetToken();
            }

            // Cambia la contraseña, revoca las sesiones y anula los demás enlaces pendientes.
            $this->users->updatePassword($userId, $this->hasher->hash($newPassword), $now);
            // Quien controla el correo ha demostrado ser el titular: se levanta el bloqueo por intentos.
            $this->throttle->recordSuccess($email, $client->ip);
            $this->audit->record($userId, 'auth.password_reset', 'user', $userId, $client);
        });
    }

    private function tooManyRecentRequests(int $userId): bool
    {
        $since = $this->clock->now()->modify(sprintf('-%d minutes', self::REQUEST_WINDOW_MINUTES))->format('Y-m-d H:i:s');

        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > ?');
        $statement->execute([$userId, $since]);

        return (int) $statement->fetchColumn() >= self::MAX_REQUESTS_PER_WINDOW;
    }
}
