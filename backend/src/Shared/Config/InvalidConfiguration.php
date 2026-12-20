<?php

declare(strict_types=1);

namespace Leviair\Shared\Config;

use RuntimeException;

/**
 * Configuración ausente o incoherente. Se lanza al arrancar para que la
 * aplicación no funcione nunca con una configuración insegura.
 */
final class InvalidConfiguration extends RuntimeException
{
    public static function missing(string $key): self
    {
        return new self(sprintf('Falta la variable de entorno obligatoria %s.', $key));
    }

    public static function invalid(string $key, string $reason): self
    {
        return new self(sprintf('Valor no válido en %s: %s.', $key, $reason));
    }
}
