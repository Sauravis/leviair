<?php

declare(strict_types=1);

namespace Leviair\Queue;

/**
 * Procesa un tipo de trabajo. Si lanza una excepción, el trabajo se reintenta.
 */
interface JobHandler
{
    public function type(): string;

    /**
     * @param array<string, mixed> $payload
     */
    public function handle(array $payload): void;
}
