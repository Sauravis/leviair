<?php

declare(strict_types=1);

namespace Leviair\Auth\Middleware;

use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Shared\Http\ApiException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Obtiene el usuario autenticado que AuthenticateMiddleware dejó en la petición.
 */
final class CurrentUser
{
    public static function from(ServerRequestInterface $request): AuthenticatedUser
    {
        $user = $request->getAttribute(AuthenticatedUser::class);

        if (!$user instanceof AuthenticatedUser) {
            throw ApiException::unauthenticated();
        }

        return $user;
    }
}
