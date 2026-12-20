<?php

declare(strict_types=1);

namespace Leviair\Shared\Http\Middleware;

use Leviair\Shared\Http\ApiException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Defensa en profundidad frente a CSRF en todas las peticiones que modifican datos,
 * incluidas las anónimas (login, recuperación de contraseña):
 *
 * - POST/PUT/PATCH deben enviar Content-Type: application/json. Un formulario HTML
 *   de otro sitio no puede enviar JSON sin una petición previa CORS, que no se permite.
 * - Si el navegador envía la cabecera Origin, debe coincidir con el host de la petición.
 * - Excepción: la subida de adjuntos admite multipart/form-data. Un formulario de otro
 *   sitio sí podría enviarlo, pero esa ruta es autenticada y exige el token CSRF en una
 *   cabecera, que un formulario no puede añadir.
 */
final class RequestGuardMiddleware implements MiddlewareInterface
{
    private const array UNSAFE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];
    private const array BODY_METHODS = ['POST', 'PUT', 'PATCH'];

    /** Únicas rutas que aceptan multipart/form-data (subida de adjuntos). El token CSRF se sigue exigiendo. */
    private const string MULTIPART_PATH = '#^/api/v1/tickets/[0-9]+/attachments$#';

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $method = strtoupper($request->getMethod());

        if (in_array($method, self::UNSAFE_METHODS, true)) {
            $this->assertSameOrigin($request);
        }

        if (in_array($method, self::BODY_METHODS, true)) {
            $contentType = strtolower($request->getHeaderLine('Content-Type'));
            $multipartAllowed = $method === 'POST' && preg_match(self::MULTIPART_PATH, $request->getUri()->getPath()) === 1;
            $accepted = str_starts_with($contentType, 'application/json')
                || ($multipartAllowed && str_starts_with($contentType, 'multipart/form-data'));
            if (!$accepted) {
                throw ApiException::unsupportedMediaType();
            }
        }

        return $handler->handle($request);
    }

    private function assertSameOrigin(ServerRequestInterface $request): void
    {
        $origin = $request->getHeaderLine('Origin');
        if ($origin === '') {
            return;
        }

        $host = $request->getHeaderLine('Host');
        $originHost = parse_url($origin, PHP_URL_HOST);
        $originPort = parse_url($origin, PHP_URL_PORT);
        $originAuthority = is_string($originHost) ? $originHost . (is_int($originPort) ? ':' . $originPort : '') : null;

        if ($origin === 'null' || $originAuthority === null || strcasecmp($originAuthority, $host) !== 0) {
            throw ApiException::crossOrigin();
        }
    }
}
