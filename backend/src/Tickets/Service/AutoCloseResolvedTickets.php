<?php

declare(strict_types=1);

namespace Leviair\Tickets\Service;

use Leviair\Audit\AuditLogger;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ClientContext;
use Leviair\Tickets\Domain\TicketPolicy;
use Leviair\Tickets\Domain\TicketStatus;
use Leviair\Tickets\Repository\TicketRepository;
use Leviair\Worker\ScheduledTask;

/**
 * Cierre automático: un ticket resuelto que el solicitante no ha confirmado ni
 * reabierto se cierra al terminar el plazo de reapertura (TicketPolicy::REOPEN_DAYS).
 *
 * Cada ticket se bloquea y se vuelve a comprobar antes de cerrarlo: si el solicitante
 * lo reabre en ese mismo momento, gana quien bloquea primero y el otro ve el estado nuevo.
 */
final readonly class AutoCloseResolvedTickets implements ScheduledTask
{
    private const int BATCH = 100;

    public function __construct(
        private TicketRepository $tickets,
        private TicketNotifier $notifier,
        private AuditLogger $audit,
        private TransactionRunner $transactions,
        private Clock $clock,
    ) {}

    public function name(): string
    {
        return 'auto-close';
    }

    public function intervalSeconds(): int
    {
        return 300;
    }

    public function run(): int
    {
        $now = $this->clock->now();
        $cutoff = $now->modify(sprintf('-%d days', TicketPolicy::REOPEN_DAYS));
        $closed = 0;

        foreach ($this->tickets->resolvedBefore($cutoff, self::BATCH) as $id) {
            $closed += $this->transactions->run(function () use ($id, $now, $cutoff): int {
                $ticket = $this->tickets->lock($id);
                if ($ticket === null || $ticket->status !== TicketStatus::Resolved || $ticket->resolvedAt === null || $ticket->resolvedAt > $cutoff) {
                    return 0;
                }

                $at = $now->format('Y-m-d H:i:s');
                $this->tickets->update($id, ['status' => TicketStatus::Closed->value, 'closed_at' => $at, 'updated_at' => $at]);
                $this->tickets->addHistory($id, null, 'status', TicketStatus::Resolved->value, TicketStatus::Closed->value, $at);
                $this->audit->record(null, 'ticket.auto_closed', 'ticket', $id, ClientContext::system(), ['status' => 'resolved'], ['status' => 'closed']);
                $this->notifier->autoClosed($ticket);

                return 1;
            });
        }

        return $closed;
    }
}
