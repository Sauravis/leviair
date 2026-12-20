<?php

declare(strict_types=1);

namespace Leviair\Worker;

/**
 * Tarea periódica del worker. Debe ser idempotente y segura con varios workers a
 * la vez (bloqueos de fila o actualizaciones condicionales).
 */
interface ScheduledTask
{
    public function name(): string;

    /** Cada cuántos segundos se ejecuta. */
    public function intervalSeconds(): int;

    /** @return int elementos procesados */
    public function run(): int;
}
