<?php

declare(strict_types=1);

namespace Leviair\Auth\Service;

use Leviair\Audit\AuditLogger;
use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Auth\Domain\PasswordPolicy;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Session\SessionManager;
use Leviair\Users\Repository\UserRepository;
use LogicException;
use SensitiveParameter;

/**
 * Inicio y cierre de sesión y cambio de la propia contraseña (ADR 0002).
 */
final readonly class AuthService
{
    public const string KEY_USER_ID = 'user_id';
    public const string KEY_SESSION_VERSION = 'session_version';
    public const string KEY_CREATED_AT = 'created_at';
    public const string KEY_LAST_ACTIVITY_AT = 'last_activity_at';
    public const string KEY_CSRF_TOKEN = 'csrf_token';

    public function __construct(
        private UserRepository $users,
        private PasswordHasher $hasher,
        private LoginThrottle $throttle,
        private SessionManager $session,
        private AuditLogger $audit,
        private TransactionRunner $transactions,
        private Clock $clock,
    ) {}

    /**
     * @return array{user: AuthenticatedUser, csrfToken: string}
     */
    public function login(string $email, #[SensitiveParameter] string $password, ClientContext $client): array
    {
        $this->throttle->assertNotLocked($email, $client->throttleIp());

        $account = $this->users->findForLogin($email);

        if ($account === null) {
            // Mismo coste que con un usuario real: no se puede averiguar qué correos existen.
            $this->hasher->verifyDummy($password);
        }

        $verified = $account !== null && $this->hasher->verify($password, $account['password_hash']);
        if ($account === null || !$verified || !$account['is_active']) {
            $this->recordFailedLogin($account, $verified, $email, $client);

            throw ApiException::invalidCredentials();
        }

        $now = $this->clock->now();

        $this->transactions->run(function () use ($account, $password, $email, $client, $now): void {
            $this->throttle->recordSuccess($email, $client->throttleIp());
            $this->users->touchLogin($account['id'], $now->format('Y-m-d H:i:s'));

            if ($this->hasher->needsRehash($account['password_hash'])) {
                $this->users->rehashPassword($account['id'], $this->hasher->hash($password));
            }

            $this->audit->record($account['id'], 'auth.login', 'user', $account['id'], $client);
        });

        $user = $this->users->findAuthenticated($account['id']) ?? throw new LogicException('Usuario no encontrado tras el login.');

        // Identificador nuevo en cada inicio de sesión: evita la fijación de sesión.
        $this->session->startNew();
        $this->session->set(self::KEY_USER_ID, $user->id);
        $this->session->set(self::KEY_SESSION_VERSION, $user->sessionVersion);
        $this->session->set(self::KEY_CREATED_AT, $now->getTimestamp());
        $this->session->set(self::KEY_LAST_ACTIVITY_AT, $now->getTimestamp());
        $csrfToken = bin2hex(random_bytes(32));
        $this->session->set(self::KEY_CSRF_TOKEN, $csrfToken);

        return ['user' => $user, 'csrfToken' => $csrfToken];
    }

    /**
     * Fallo de inicio de sesión: control de intentos y auditoría.
     *
     * - Se audita igual exista o no la cuenta (mismo coste: no hay diferencia de
     *   tiempo que revele qué correos existen), pero el correo tecleado nunca se
     *   guarda en la auditoría: a veces es una contraseña escrita en el campo equivocado.
     * - El volumen está acotado por el propio límite: con el correo o la IP
     *   bloqueados no se llega a esta comprobación, y el bloqueo se audita una vez.
     *
     * @param array{id: int, email: string, password_hash: string, is_active: bool}|null $account
     */
    private function recordFailedLogin(?array $account, bool $verified, string $email, ClientContext $client): void
    {
        $locked = $this->throttle->recordFailure($email, $client->throttleIp());
        $userId = $account['id'] ?? null;
        $reason = match (true) {
            $account === null => 'unknown_account',
            !$verified => 'wrong_password',
            default => 'inactive_account',
        };

        $this->audit->anonymous('auth.login_failed', 'user', $userId, $client, ['reason' => $reason]);
        foreach ($locked as $scope) {
            $this->audit->anonymous('auth.locked', 'user', $scope === 'email' ? $userId : null, $client, [
                'scope' => $scope,
                'minutes' => intdiv(LoginThrottle::WINDOW_SECONDS, 60),
            ]);
        }
    }

    public function logout(AuthenticatedUser $user, ClientContext $client): void
    {
        $this->audit->record($user->id, 'auth.logout', 'user', $user->id, $client);
        $this->session->destroy();
    }

    /**
     * Cambia la contraseña propia. Invalida las demás sesiones del usuario y
     * mantiene la actual con un identificador nuevo.
     */
    public function changePassword(
        AuthenticatedUser $user,
        #[SensitiveParameter]
        string $currentPassword,
        #[SensitiveParameter]
        string $newPassword,
        ClientContext $client,
    ): void {
        $account = $this->users->findForLogin($user->email) ?? throw ApiException::unauthenticated();

        // Con una sesión robada no se puede adivinar la contraseña actual sin límite:
        // los fallos cuentan para el mismo control de intentos que el login.
        $this->throttle->assertNotLocked($user->email, $client->throttleIp());

        if (!$this->hasher->verify($currentPassword, $account['password_hash'])) {
            $this->throttle->recordFailure($user->email, $client->throttleIp());

            throw ApiException::validation(['currentPassword' => 'La contraseña actual no es correcta.']);
        }

        $violation = PasswordPolicy::violation($newPassword, $user->email);
        if ($violation === null && $newPassword === $currentPassword) {
            $violation = 'La nueva contraseña debe ser distinta de la actual.';
        }
        if ($violation !== null) {
            throw ApiException::validation(['newPassword' => $violation]);
        }

        $newVersion = $this->transactions->run(function () use ($user, $newPassword, $client): int {
            $version = $this->users->updatePassword($user->id, $this->hasher->hash($newPassword), $this->clock->now()->format('Y-m-d H:i:s'));
            $this->audit->record($user->id, 'auth.password_changed', 'user', $user->id, $client);

            return $version;
        });

        $this->session->set(self::KEY_SESSION_VERSION, $newVersion);
        $this->session->regenerate();
    }
}
