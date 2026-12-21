<?php

declare(strict_types=1);

namespace Leviair\Shared\Database;

/**
 * Cuentas de MySQL por responsabilidad (ver ADR 0009 y docker/mysql/provision-accounts.sh).
 */
enum DatabaseAccount
{
    /** API y worker: SELECT, INSERT, UPDATE y DELETE, sin DDL ni TRIGGER. */
    case Application;

    /** Propietaria del esquema: migraciones y tareas de consola (restablecer la demo). */
    case Owner;

    /** Solo SELECT y DELETE sobre audit_logs: la purga por retención. */
    case Retention;
}
