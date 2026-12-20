<?php

declare(strict_types=1);

namespace Leviair\Shared\Config;

/**
 * Lectura tipada de variables de entorno.
 */
final class Env
{
    public static function get(string $key): ?string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($value === false || !is_scalar($value)) {
            return null;
        }

        return (string) $value;
    }

    public static function string(string $key, ?string $default = null): string
    {
        $value = self::get($key);

        if ($value === null || $value === '') {
            if ($default === null) {
                throw InvalidConfiguration::missing($key);
            }

            return $default;
        }

        return $value;
    }

    public static function bool(string $key, bool $default): bool
    {
        $value = self::get($key);

        if ($value === null || $value === '') {
            return $default;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($parsed === null) {
            throw InvalidConfiguration::invalid($key, 'debe ser true o false');
        }

        return $parsed;
    }

    public static function int(string $key, int $default): int
    {
        $value = self::get($key);

        if ($value === null || $value === '') {
            return $default;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT);

        if ($parsed === false) {
            throw InvalidConfiguration::invalid($key, 'debe ser un número entero');
        }

        return $parsed;
    }
}
