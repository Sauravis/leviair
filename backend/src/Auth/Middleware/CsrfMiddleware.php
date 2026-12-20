<?php

declare(strict_types=1);

namespace Leviair\Auth\Middleware;

use Leviair\Auth\Service\AuthService;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Session\SessionManager;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Token sincronizador: las peticiones autenticadas que modifican datos deben
 * enviar en X-CSRF-Token el token guardado en la sesión.
 */
final readonly class CsrfMiddleware implements MiddlewareInterface
{
    public const string HEADER = 'X-CSRF-Token';
    private const array SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(private SessionManager $session) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!in_array(strtoupper($request->getMethod()), self::SAFE_METHODS, true)) {
            $expected = $this->session->get(AuthService::KEY_CSRF_TOKEN);
            $provided = $request->getHeaderLine(self::HEADER);

            if (!is_string($expected) || $expected === '' || !hash_equals($expected, $provided)) {
                throw ApiException::invalidCsrfToken();
            }
        }

        return $handler->handle($request);
    }
}
