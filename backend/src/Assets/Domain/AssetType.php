<?php

declare(strict_types=1);

namespace Leviair\Assets\Domain;

/**
 * Tipo de equipo (lista fija). La categoría, en cambio, la configura la administración.
 */
enum AssetType: string
{
    case Laptop = 'laptop';
    case Desktop = 'desktop';
    case Monitor = 'monitor';
    case Printer = 'printer';
    case Phone = 'phone';
    case Server = 'server';
    case Peripheral = 'peripheral';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(static fn(self $type): string => $type->value, self::cases());
    }
}
