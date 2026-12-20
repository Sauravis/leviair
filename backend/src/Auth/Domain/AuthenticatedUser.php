<?php

declare(strict_types=1);

namespace Leviair\Auth\Domain;

/**
 * Usuario de la petición actual, cargado de la base de datos en cada petición autenticada.
 */
final readonly class AuthenticatedUser
{
    /**
     * @param list<string> $permissions
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public Role $role,
        public string $roleName,
        public bool $isActive,
        public int $sessionVersion,
        public array $permissions,
    ) {}

    public function can(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => ['code' => $this->role->value, 'name' => $this->roleName],
            'permissions' => $this->permissions,
        ];
    }
}
