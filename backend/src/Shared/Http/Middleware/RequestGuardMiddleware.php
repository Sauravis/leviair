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

    /**
     * Compara esquema, host y puerto de Origin con los de la URI de la petición, con el
     * puerto por defecto del esquema si no se indica (http: 80, https: 443).
     *
     * No se usa la cabecera Host: slim/psr7 la reescribe al construir la petición con el
     * host de la URI, sin el puerto, y en http://localhost:8080 nunca coincidiría. La URI
     * se construye con el mismo Host que envía el navegador, así que conserva el puerto.
     */
    private function assertSameOrigin(ServerRequestInterface $request): void
    {
        $origin = $request->getHeaderLine('Origin');
        if ($origin === '') {
            return;
        }

        $expected = self::originOf($origin);
        $uri = $request->getUri();
        $actual = $uri->getHost() !== '' ? self::authority($uri->getScheme(), $uri->getHost(), $uri->getPort()) : null;

        if ($expected === null || $actual === null || $expected !== $actual) {
            throw ApiException::crossOrigin();
        }
    }

    /**
     * Origen normalizado de una cabecera Origin bien formada (esquema://host[:puerto], solo http
     * o https, sin credenciales, ruta, consulta ni fragmento). Cualquier otra cosa, incluido
     * el valor «null» de los contextos opacos, devuelve null.
     */
    private static function originOf(string $origin): ?string
    {
        $parts = parse_url($origin);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            return null;
        }
        if (array_diff(array_keys($parts), ['scheme', 'host', 'port']) !== []) {
            return null;
        }
        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        return self::authority($parts['scheme'], $parts['host'], $parts['port'] ?? null);
    }

    /** Origen normalizado «esquema://host:puerto» (mismo origen = mismo esquema, host y puerto). */
    private static function authority(string $scheme, string $host, ?int $port): string
    {
        $scheme = strtolower($scheme);
        $port ??= $scheme === 'https' ? 443 : 80;

        return $scheme . '://' . strtolower($host) . ':' . $port;
    }
}
