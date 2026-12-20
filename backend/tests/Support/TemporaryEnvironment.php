<?php

declare(strict_types=1);

namespace Leviair\Tests\Support;

/**
 * Permite modificar variables de entorno en una prueba y restaurarlas después.
 * Uso: llamar a setEnv() en la prueba y restoreEnv() en tearDown().
 */
trait TemporaryEnvironment
{
    /** @var array<string, array{env: mixed, server: mixed, getenv: string|false}> */
    private array $originalEnv = [];

    protected function setEnv(string $key, ?string $value): void
    {
        if (!array_key_exists($key, $this->originalEnv)) {
            $this->originalEnv[$key] = [
                'env' => $_ENV[$key] ?? null,
                'server' => $_SERVER[$key] ?? null,
                'getenv' => getenv($key),
            ];
        }

        $this->applyEnv($key, $value);
    }

    protected function restoreEnv(): void
    {
        foreach ($this->originalEnv as $key => $original) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);

            if ($original['env'] !== null) {
                $_ENV[$key] = $original['env'];
            }
            if ($original['server'] !== null) {
                $_SERVER[$key] = $original['server'];
            }
            if ($original['getenv'] !== false) {
                putenv($key . '=' . $original['getenv']);
            }
        }

        $this->originalEnv = [];
    }

    private function applyEnv(string $key, ?string $value): void
    {
        if ($value === null) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);

            return;
        }

        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
        putenv($key . '=' . $value);
    }
}
