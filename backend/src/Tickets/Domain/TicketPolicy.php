<?php

declare(strict_types=1);

namespace Leviair\Tickets\Domain;

use DateTimeImmutable;
use Leviair\Auth\Domain\Permission;

/**
 * Reglas de autorización sobre un ticket concreto. Sin acceso a datos: recibe el
 * actor y el ticket y decide. La API las aplica siempre; la interfaz solo las refleja.
 *
 * - Staff: quien tiene tickets.view_all, o tickets.handle y el ticket es de uno de
 *   sus grupos o lo tiene asignado.
 * - Requester: el solicitante del ticket o quien lo abrió en su nombre. Solo el
 *   solicitante confirma la solución o la rechaza.
 */
final class TicketPolicy
{
    /** Plazo para que el solicitante reabra un ticket resuelto. */
    public const int REOPEN_DAYS = 7;

    public static function access(TicketActor $actor, Ticket $ticket): TicketAccess
    {
        if ($actor->seesAll()) {
            return TicketAccess::Staff;
        }

        if ($actor->isHandler() && ($actor->belongsTo($ticket->groupId) || $ticket->assigneeId === $actor->id())) {
            return TicketAccess::Staff;
        }

        // Quien lo abrió en nombre de otra persona también puede seguirlo.
        return $ticket->requesterId === $actor->id() || $ticket->createdBy === $actor->id() ? TicketAccess::Requester : TicketAccess::None;
    }

    /**
     * Estados a los que el actor puede llevar el ticket ahora.
     *
     * @return list<TicketStatus>
     */
    public static function statusTargets(TicketActor $actor, Ticket $ticket, DateTimeImmutable $now): array
    {
        $targets = [];

        if (self::access($actor, $ticket) === TicketAccess::Staff) {
            foreach ($ticket->status->staffTargets() as $target) {
                if (!$target->requiresAssignee() || $ticket->assigneeId !== null) {
                    $targets[] = $target;
                }
            }
        }

        // El solicitante confirma la solución (cierra) o la rechaza (reabre, dentro del plazo).
        if ($ticket->requesterId === $actor->id() && $ticket->status === TicketStatus::Resolved) {
            foreach ([TicketStatus::Closed, TicketStatus::Reopened] as $target) {
                $allowed = $target === TicketStatus::Closed || self::withinReopenWindow($ticket, $now);
                if ($allowed && !in_array($target, $targets, true)) {
                    $targets[] = $target;
                }
            }
        }

        return $targets;
    }

    /** Título y descripción: el soporte mientras no esté cerrado; el solicitante, solo mientras sea nuevo. */
    public static function canEditContent(TicketActor $actor, Ticket $ticket): bool
    {
        return match (self::access($actor, $ticket)) {
            TicketAccess::Staff => $ticket->status !== TicketStatus::Closed,
            TicketAccess::Requester => $ticket->status === TicketStatus::New,
            TicketAccess::None => false,
        };
    }

    /** Tipo, categoría, prioridad y responsable. */
    public static function canClassify(TicketActor $actor, Ticket $ticket): bool
    {
        return self::access($actor, $ticket) === TicketAccess::Staff && $ticket->status !== TicketStatus::Closed;
    }

    /** Mover el ticket a otro grupo es tarea de supervisión. */
    public static function canChangeGroup(TicketActor $actor, Ticket $ticket): bool
    {
        return $actor->seesAll() && self::canClassify($actor, $ticket);
    }

    /** Comentar y adjuntar archivos. */
    public static function canParticipate(TicketActor $actor, Ticket $ticket): bool
    {
        return self::access($actor, $ticket) !== TicketAccess::None && $ticket->status !== TicketStatus::Closed;
    }

    /**
     * Vincular y desvincular activos: soporte del ticket (abierto) que además puede consultar el inventario.
     */
    public static function canLinkAssets(TicketActor $actor, Ticket $ticket): bool
    {
        return self::canClassify($actor, $ticket) && $actor->user->can(Permission::ASSETS_VIEW);
    }

    /** Ve el estado y el responsable de los activos vinculados (no solo qué equipo es). */
    public static function canSeeAssetDetails(TicketActor $actor, Ticket $ticket): bool
    {
        return self::access($actor, $ticket) === TicketAccess::Staff && $actor->user->can(Permission::ASSETS_VIEW);
    }

    public static function canWriteInternalNotes(TicketActor $actor, Ticket $ticket): bool
    {
        return self::canClassify($actor, $ticket);
    }

    public static function canSeeInternalNotes(TicketActor $actor, Ticket $ticket): bool
    {
        return self::access($actor, $ticket) === TicketAccess::Staff;
    }

    private static function withinReopenWindow(Ticket $ticket, DateTimeImmutable $now): bool
    {
        return $ticket->resolvedAt !== null
            && $now <= $ticket->resolvedAt->modify(sprintf('+%d days', self::REOPEN_DAYS));
    }
}
