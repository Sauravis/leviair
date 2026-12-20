<?php

declare(strict_types=1);

namespace Leviair\Auth\Middleware;

use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Auth\Service\AuthService;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Config\SessionSettings;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Session\SessionManager;
use Leviair\Users\Repository\UserRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Exige una sesión válida y carga el usuario en cada petición (ADR 0002):
 *
 * 1. Caducidad absoluta (desde el inicio de sesión) y por inactividad.
 * 2. Usuario existente y activo.
 * 3. session_version de la sesión igual a la de la base de datos; si no
 *    coincide, la sesión se revocó (cambio de contraseña, rol, desactivación…).
 *
 * Si algo falla, destruye la sesión y responde 401.
 */
final readonly class AuthenticateMiddleware implements MiddlewareInterface
{
    public function __construct(
        private SessionManager $session,
        private SessionSettings $settings,
        private UserRepository $users,
        private Clock $clock,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $userId = $this->session->get(AuthService::KEY_USER_ID);
        if (!$this->session->isActive() || !is_int($userId)) {
            throw ApiException::unauthenticated();
        }

        $now = $this->clock->now()->getTimestamp();
        $createdAt = $this->session->get(AuthService::KEY_CREATED_AT);
        $lastActivityAt = $this->session->get(AuthService::KEY_LAST_ACTIVITY_AT);

        if (
            !is_int($createdAt) || !is_int($lastActivityAt)
            || $now - $createdAt > $this->settings->absoluteTimeoutSeconds
            || $now - $lastActivityAt > $this->settings->idleTimeoutSeconds
        ) {
            $this->session->destroy();

            throw ApiException::sessionExpired();
        }

        $user = $this->users->findAuthenticated($userId);

        if ($user === null || !$user->isActive || $user->sessionVersion !== $this->session->get(AuthService::KEY_SESSION_VERSION)) {
            $this->session->destroy();

            throw ApiException::sessionExpired();
        }

        $this->session->set(AuthService::KEY_LAST_ACTIVITY_AT, $now);

        return $handler->handle($request->withAttribute(AuthenticatedUser::class, $user));
    }
}
