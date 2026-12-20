<?php

declare(strict_types=1);

namespace Leviair\Auth\Domain;

/**
 * Los cuatro roles fijos de LEVIAIR (tabla roles).
 */
enum Role: string
{
    case User = 'user';
    case Technician = 'technician';
    case Supervisor = 'supervisor';
    case Admin = 'admin';

    /**
     * Solo el personal de soporte puede pertenecer a grupos de soporte.
     */
    public function canJoinSupportGroups(): bool
    {
        return $this !== self::User;
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(static fn(self $role): string => $role->value, self::cases());
    }
}
