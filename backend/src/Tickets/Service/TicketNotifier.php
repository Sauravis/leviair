<?php

declare(strict_types=1);

namespace Leviair\Tickets\Service;

use Leviair\Auth\Domain\Permission;
use Leviair\Notifications\NotificationRepository;
use Leviair\Notifications\Notifier;
use Leviair\Tickets\Domain\Ticket;
use Leviair\Tickets\Domain\TicketStatus;

/**
 * Qué se notifica y a quién en la vida de un ticket.
 *
 * - Al solicitante, solo lo público: respuestas del soporte, pendiente, resuelto y cierre
 *   automático. Nunca las notas internas.
 * - Al responsable (o al grupo, si no hay): asignaciones, respuestas y reaperturas del
 *   solicitante, y avisos de SLA.
 * - Los incumplimientos de SLA se escalan además a la supervisión (tickets.view_all).
 */
final readonly class TicketNotifier
{
    private const int EXCERPT = 300;

    public function __construct(
        private Notifier $notifier,
        private NotificationRepository $people,
    ) {}

    public function assigned(Ticket $ticket, int $assigneeId, ?int $actorId): void
    {
        $this->notifier->notify([$assigneeId], $actorId, $ticket->id, 'ticket.assigned', sprintf('%s te ha sido asignado', $ticket->code()), $ticket->title);
    }

    /** Ticket que llega a un grupo sin responsable: lo ven todos sus miembros. */
    public function arrivedUnassigned(Ticket $ticket, int $groupId, ?int $actorId): void
    {
        $this->notifier->notify($this->people->groupMembers($groupId), $actorId, $ticket->id, 'ticket.unassigned', sprintf('%s sin asignar en tu grupo', $ticket->code()), $ticket->title);
    }

    public function staffReplied(Ticket $ticket, int $actorId, string $comment): void
    {
        $this->notifier->notify([$ticket->requesterId], $actorId, $ticket->id, 'ticket.reply', sprintf('%s · Nueva respuesta del soporte', $ticket->code()), self::excerpt($comment));
    }

    public function requesterReplied(Ticket $ticket, int $actorId, string $comment, bool $reactivated): void
    {
        $title = sprintf('%s · El solicitante ha respondido', $ticket->code()) . ($reactivated ? ' y vuelve a estar en curso' : '');
        $this->notifier->notify($this->handlers($ticket), $actorId, $ticket->id, 'ticket.requester_reply', $title, self::excerpt($comment));
    }

    public function statusChanged(Ticket $ticket, TicketStatus $target, int $actorId, ?string $comment): void
    {
        match ($target) {
            TicketStatus::Pending => $this->notifier->notify([$ticket->requesterId], $actorId, $ticket->id, 'ticket.pending', sprintf('%s · Pendiente de tu respuesta', $ticket->code()), $ticket->title),
            TicketStatus::Resolved => $this->notifier->notify([$ticket->requesterId], $actorId, $ticket->id, 'ticket.resolved', sprintf('%s · Resuelto: confirma la solución', $ticket->code()), self::excerpt($comment ?? $ticket->title)),
            TicketStatus::Reopened => $this->notifier->notify($this->handlers($ticket), $actorId, $ticket->id, 'ticket.reopened', sprintf('%s · Reabierto', $ticket->code()), self::excerpt($comment ?? $ticket->title)),
            default => 0,
        };
    }

    public function autoClosed(Ticket $ticket): void
    {
        $this->notifier->notify([$ticket->requesterId], null, $ticket->id, 'ticket.auto_closed', sprintf('%s · Cerrado automáticamente', $ticket->code()), $ticket->title);
    }

    public function slaAtRisk(Ticket $ticket): void
    {
        $this->notifier->notify($this->handlers($ticket), null, $ticket->id, 'sla.at_risk', sprintf('%s · SLA de resolución en riesgo', $ticket->code()), $ticket->title);
    }

    /**
     * @param 'response'|'resolution' $clock
     */
    public function slaBreached(Ticket $ticket, string $clock): void
    {
        $recipients = [...$this->handlers($ticket), ...$this->people->usersWithPermission(Permission::TICKETS_VIEW_ALL)];
        $title = sprintf('%s · SLA de %s incumplido', $ticket->code(), $clock === 'response' ? 'respuesta' : 'resolución');

        $this->notifier->notify($recipients, null, $ticket->id, 'sla.breached', $title, $ticket->title);
    }

    /**
     * El responsable o, si no hay, los miembros del grupo.
     *
     * @return list<int>
     */
    private function handlers(Ticket $ticket): array
    {
        if ($ticket->assigneeId !== null) {
            return [$ticket->assigneeId];
        }

        return $ticket->groupId !== null ? $this->people->groupMembers($ticket->groupId) : [];
    }

    private static function excerpt(string $text): string
    {
        return mb_strlen($text) > self::EXCERPT ? mb_substr($text, 0, self::EXCERPT - 1) . '…' : $text;
    }
}
