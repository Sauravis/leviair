<?php

declare(strict_types=1);

namespace Leviair\Shared\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Datos del cliente que hace la petición (para auditoría y control de intentos).
 */
final readonly class ClientContext
{
    public function __construct(
        public string $ip,
        public ?string $userAgent,
    ) {}

    public static function fromRequest(ServerRequestInterface $request): self
    {
        // Nginx es el único punto de entrada y pasa la IP real del cliente en REMOTE_ADDR.
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $userAgent = $request->getHeaderLine('User-Agent');

        return new self(
            is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0',
            $userAgent !== '' ? mb_substr($userAgent, 0, 255) : null,
        );
    }

    public static function system(): self
    {
        return new self('127.0.0.1', 'leviair-console');
    }
}
