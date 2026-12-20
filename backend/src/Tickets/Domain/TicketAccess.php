<?php

declare(strict_types=1);

namespace Leviair\Tickets\Domain;

/**
 * Relación de un usuario con un ticket concreto.
 */
enum TicketAccess
{
    /** Ni lo ve: la API responde 404, sin revelar que existe. */
    case None;
    /** Lo abrió (o se abrió en su nombre): lo sigue, comenta y lo cierra o reabre. */
    case Requester;
    /** Lo atiende: lo clasifica, asigna, cambia de estado y ve las notas internas. */
    case Staff;
}
