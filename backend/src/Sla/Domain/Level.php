<?php

declare(strict_types=1);

namespace Leviair\Sla\Domain;

/**
 * Nivel de impacto (a cuántos afecta) o de urgencia (cuánto puede esperar).
 */
enum Level: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(static fn(self $level): string => $level->value, self::cases());
    }
}
