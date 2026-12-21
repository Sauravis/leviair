<?php

declare(strict_types=1);

namespace Leviair\Shared\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Datos del cliente que hace la petición (para auditoría y control de intentos).
 *
 * Solo las peticiones HTTP tienen IP: las acciones de consola y del worker no se
 * atribuyen a ninguna dirección, y la auditoría las guarda sin IP.
 */
final readonly class ClientContext
{
    /** IP que se usa en el control de intentos si REMOTE_ADDR falta o no es válida. */
    public const UNKNOWN_IP = '0.0.0.0';

    public function __construct(
        public ?string $ip,
        public ?string $userAgent,
    ) {}

    public static function fromRequest(ServerRequestInterface $request): self
    {
        // Nginx es el único punto de entrada y pasa la IP real del cliente en REMOTE_ADDR.
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $userAgent = $request->getHeaderLine('User-Agent');

        return new self(
            is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : self::UNKNOWN_IP,
            $userAgent !== '' ? mb_substr($userAgent, 0, 255) : null,
        );
    }

    /** Consola y worker: sin IP; el agente identifica el origen. */
    public static function system(): self
    {
        return new self(null, 'leviair-console');
    }

    /** IP para el control de intentos de acceso, que solo se hace en peticiones HTTP. */
    public function throttleIp(): string
    {
        return $this->ip ?? self::UNKNOWN_IP;
    }
}
