<?php

declare(strict_types=1);

namespace Leviair\Shared\Session;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Retoma la sesión de la cookie, ejecuta la petición y guarda la sesión,
 * añadiendo la cabecera Set-Cookie cuando cambia el identificador o se cierra.
 *
 * Se registra como el middleware más externo, para que también las respuestas
 * de error (p. ej. 401 por sesión caducada) borren la cookie.
 */
final readonly class SessionMiddleware implements MiddlewareInterface
{
    public function __construct(private SessionManager $session) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $cookie = $request->getCookieParams()[$this->session->cookieName()] ?? null;
        $this->session->resume(is_string($cookie) ? $cookie : null);

        try {
            $response = $handler->handle($request);
        } finally {
            $setCookie = $this->session->commit();
        }

        return $setCookie !== null ? $response->withAddedHeader('Set-Cookie', $setCookie) : $response;
    }
}
