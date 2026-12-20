<?php

declare(strict_types=1);

namespace Leviair\Auth\Middleware;

use Leviair\Shared\Http\ApiException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Middleware de ruta: exige al menos uno de los permisos indicados.
 * Debe ir detrás de AuthenticateMiddleware.
 */
final readonly class RequirePermission implements MiddlewareInterface
{
    /** @var list<string> */
    private array $anyOf;

    public function __construct(string $permission, string ...$alternatives)
    {
        $this->anyOf = [$permission, ...array_values($alternatives)];
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $user = CurrentUser::from($request);

        foreach ($this->anyOf as $permission) {
            if ($user->can($permission)) {
                return $handler->handle($request);
            }
        }

        throw ApiException::forbidden();
    }
}
