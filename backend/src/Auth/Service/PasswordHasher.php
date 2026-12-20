<?php

declare(strict_types=1);

namespace Leviair\Auth\Service;

use SensitiveParameter;

/**
 * Hash de contraseñas con Argon2id.
 */
final class PasswordHasher
{
    private ?string $dummyHash = null;

    /**
     * @param int $memoryCost KiB de memoria (por defecto, el de PHP: 64 MiB)
     * @param int $timeCost   iteraciones
     */
    public function __construct(
        private readonly int $memoryCost = PASSWORD_ARGON2_DEFAULT_MEMORY_COST,
        private readonly int $timeCost = PASSWORD_ARGON2_DEFAULT_TIME_COST,
    ) {}

    public function hash(#[SensitiveParameter] string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID, $this->options());
    }

    public function verify(#[SensitiveParameter] string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID, $this->options());
    }

    /**
     * Verificación contra un hash ficticio, para que un correo inexistente tarde
     * lo mismo que uno existente (evita enumerar usuarios por tiempo de respuesta).
     */
    public function verifyDummy(#[SensitiveParameter] string $password): bool
    {
        $this->dummyHash ??= $this->hash(bin2hex(random_bytes(16)));

        return password_verify($password, $this->dummyHash);
    }

    /**
     * @return array{memory_cost: int, time_cost: int, threads: int}
     */
    private function options(): array
    {
        return ['memory_cost' => $this->memoryCost, 'time_cost' => $this->timeCost, 'threads' => 1];
    }
}
