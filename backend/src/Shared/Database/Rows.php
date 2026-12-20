<?php

declare(strict_types=1);

namespace Leviair\Shared\Database;

/**
 * Conversión de valores leídos de MySQL al formato de la API.
 */
final class Rows
{
    /** DATETIME en UTC ('2026-12-21 10:00:00') → ISO 8601 ('2026-12-21T10:00:00Z'). */
    public static function isoDate(mixed $value): ?string
    {
        return is_string($value) ? str_replace(' ', 'T', $value) . 'Z' : null;
    }

    public static function nullableInt(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    public static function nullableString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * Referencia {id, name} a partir de dos columnas, o null si el id es NULL.
     *
     * @return array{id: int, name: string}|null
     */
    public static function reference(mixed $id, mixed $name): ?array
    {
        return $id === null ? null : ['id' => (int) $id, 'name' => (string) $name];
    }
}
