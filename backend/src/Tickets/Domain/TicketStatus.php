<?php

declare(strict_types=1);

namespace Leviair\Tickets\Domain;

/**
 * Ciclo de vida de un ticket:
 *
 *   Nuevo → Asignado → En curso ⇄ Pendiente → Resuelto → Cerrado
 *                                                  ↓
 *                                              Reabierto → En curso…
 *
 * - "Asignado" y "Nuevo" los fija la asignación: con responsable → Asignado; sin él → Nuevo.
 * - En curso, Pendiente y Resuelto exigen un responsable.
 * - Cerrado es definitivo.
 */
enum TicketStatus: string
{
    case New = 'new';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Pending = 'pending';
    case Resolved = 'resolved';
    case Closed = 'closed';
    case Reopened = 'reopened';

    /** Abierto: todavía requiere trabajo del soporte. */
    public function isOpen(): bool
    {
        return $this !== self::Resolved && $this !== self::Closed;
    }

    public function requiresAssignee(): bool
    {
        return in_array($this, [self::InProgress, self::Pending, self::Resolved], true);
    }

    /** Al resolver o reabrir hay que explicar por qué (queda como comentario público). */
    public function requiresComment(): bool
    {
        return $this === self::Resolved || $this === self::Reopened;
    }

    /**
     * Cambios de estado que puede hacer el personal de soporte desde este estado.
     * New y Assigned no aparecen como destino: los fija la asignación.
     *
     * @return list<self>
     */
    public function staffTargets(): array
    {
        return match ($this) {
            self::New, self::Assigned, self::Reopened => [self::InProgress, self::Pending, self::Resolved],
            self::InProgress => [self::Pending, self::Resolved],
            self::Pending => [self::InProgress, self::Resolved],
            self::Resolved => [self::Closed, self::Reopened],
            self::Closed => [],
        };
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(static fn(self $status): string => $status->value, self::cases());
    }

    /**
     * @return list<string>
     */
    public static function openCodes(): array
    {
        return array_values(array_map(
            static fn(self $status): string => $status->value,
            array_filter(self::cases(), static fn(self $status): bool => $status->isOpen()),
        ));
    }
}
