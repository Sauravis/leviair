<?php

declare(strict_types=1);

namespace Leviair\Console\Demo;

use DateTimeImmutable;
use DateTimeZone;
use Leviair\Shared\Clock\Clock;

/**
 * Reloj que el cargador de datos de demostración mueve a mano: los casos de uso
 * fechan así tickets, historial, notificaciones y auditoría en el pasado simulado.
 * Solo se usa en `app:demo-reset`.
 */
final class DemoClock implements Clock
{
    private DateTimeImmutable $now;

    public function __construct(?DateTimeImmutable $now = null)
    {
        $this->now = ($now ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function set(DateTimeImmutable $at): void
    {
        $this->now = $at->setTimezone(new DateTimeZone('UTC'));
    }
}
