<?php

declare(strict_types=1);

namespace Leviair\Sla\Service;

use Leviair\Audit\AuditLogger;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ClientContext;
use Leviair\Tickets\Repository\TicketRepository;
use Leviair\Tickets\Service\TicketNotifier;
use Leviair\Worker\ScheduledTask;

/**
 * Vigilancia del SLA (cada minuto): avisa una sola vez de cada ticket en riesgo
 * (al responsable) y de cada incumplimiento (al responsable y a la supervisión).
 *
 * La marca de aviso se reclama con una actualización condicional: aunque dos
 * workers revisen el mismo ticket a la vez, solo uno envía la notificación.
 */
final readonly class SlaMonitor implements ScheduledTask
{
    private const int BATCH = 200;

    public function __construct(
        private TicketRepository $tickets,
        private TicketNotifier $notifier,
        private AuditLogger $audit,
        private TransactionRunner $transactions,
        private Clock $clock,
    ) {}

    public function name(): string
    {
        return 'sla-monitor';
    }

    public function intervalSeconds(): int
    {
        return 60;
    }

    public function run(): int
    {
        $now = $this->clock->now();
        $sent = 0;

        foreach ($this->tickets->pendingSlaAlerts($now, self::BATCH) as ['id' => $id, 'alert' => $alert]) {
            $sent += $this->transactions->run(function () use ($id, $alert, $now): int {
                if (!$this->tickets->claimSlaAlert($id, $alert, $now->format('Y-m-d H:i:s'))) {
                    return 0;
                }
                $ticket = $this->tickets->find($id);
                if ($ticket === null) {
                    return 0;
                }

                match ($alert) {
                    'resolution_warned_at' => $this->notifier->slaAtRisk($ticket),
                    'response_breached_at' => $this->notifier->slaBreached($ticket, 'response'),
                    'resolution_breached_at' => $this->notifier->slaBreached($ticket, 'resolution'),
                };
                if ($alert !== 'resolution_warned_at') {
                    $this->audit->record(null, 'ticket.sla_breached', 'ticket', $id, ClientContext::system(), null, [
                        'clock' => $alert === 'response_breached_at' ? 'response' : 'resolution',
                    ]);
                }

                return 1;
            });
        }

        return $sent;
    }
}
