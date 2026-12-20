<?php

declare(strict_types=1);

namespace Leviair\Shared\Clock;

use DateTimeImmutable;

/**
 * Fuente de la hora actual (UTC). Se inyecta para poder fijar el tiempo en las pruebas.
 */
interface Clock
{
    public function now(): DateTimeImmutable;
}
