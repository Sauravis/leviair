<?php

declare(strict_types=1);

namespace Leviair\Sla\Domain;

use DateTimeImmutable;
use Leviair\Tickets\Domain\Ticket;
use Leviair\Tickets\Domain\TicketStatus;

/**
 * Reglas del SLA de un ticket, en tiempo natural (24×7):
 *
 * - Respuesta: desde la creación hasta la primera respuesta del soporte (comentario
 *   público o paso a En curso, Pendiente o Resuelto por alguien distinto del solicitante).
 * - Resolución: desde la creación hasta Resuelto. Se pausa mientras el ticket está
 *   Pendiente (el vencimiento se aplaza lo que dure la pausa) y se reinicia al reabrir.
 * - Al cambiar la prioridad, los vencimientos en curso se mueven la diferencia de objetivos.
 *
 * Funciones puras: calculan estados y las columnas que hay que actualizar.
 */
final class SlaClock
{
    /** En riesgo cuando queda esta fracción (o menos) del tiempo objetivo. */
    public const float AT_RISK_RATIO = 0.25;

    private const string FORMAT = 'Y-m-d H:i:s';

    /**
     * @return array{response_due_at: string, resolution_due_at: string}
     */
    public static function initialDueDates(DateTimeImmutable $createdAt, SlaTarget $target): array
    {
        return [
            'response_due_at' => self::plusMinutes($createdAt, $target->responseMinutes)->format(self::FORMAT),
            'resolution_due_at' => self::plusMinutes($createdAt, $target->resolutionMinutes)->format(self::FORMAT),
        ];
    }

    /**
     * Columnas que cambian al pasar el ticket a otra prioridad.
     *
     * @return array<string, string|null>
     */
    public static function afterPriorityChange(Ticket $ticket, SlaTarget $from, SlaTarget $to, DateTimeImmutable $now): array
    {
        $columns = [];

        if ($ticket->responseDueAt !== null && $ticket->firstResponseAt === null && $ticket->status->isOpen()) {
            $due = self::plusMinutes($ticket->responseDueAt, $to->responseMinutes - $from->responseMinutes);
            $columns['response_due_at'] = $due->format(self::FORMAT);
            if ($due > $now) {
                $columns['response_breached_at'] = null;
            }
        }

        if ($ticket->resolutionDueAt !== null && $ticket->status->isOpen()) {
            $due = self::plusMinutes($ticket->resolutionDueAt, $to->resolutionMinutes - $from->resolutionMinutes);
            $columns['resolution_due_at'] = $due->format(self::FORMAT);
            if ($due > $now) {
                $columns['resolution_warned_at'] = null;
                $columns['resolution_breached_at'] = null;
            }
        }

        return $columns;
    }

    /**
     * Columnas que cambian con un cambio de estado.
     *
     * @param bool $byStaff el cambio lo hace el soporte (cuenta como respuesta)
     *
     * @return array<string, string|null>
     */
    public static function afterStatusChange(Ticket $ticket, TicketStatus $target, SlaTarget $sla, bool $byStaff, DateTimeImmutable $now): array
    {
        $columns = [];

        if ($byStaff && in_array($target, [TicketStatus::InProgress, TicketStatus::Pending, TicketStatus::Resolved], true)) {
            $columns += self::afterResponse($ticket, $now);
        }

        if ($target === TicketStatus::Reopened) {
            // Reabrir reinicia el plazo de resolución completo.
            return $columns + [
                'resolution_due_at' => self::plusMinutes($now, $sla->resolutionMinutes)->format(self::FORMAT),
                'sla_paused_at' => null,
                'resolution_warned_at' => null,
                'resolution_breached_at' => null,
            ];
        }

        if ($ticket->status === TicketStatus::Pending && $target !== TicketStatus::Pending && $ticket->slaPausedAt !== null) {
            // Fin de la pausa: el vencimiento se aplaza lo que ha durado.
            if ($ticket->resolutionDueAt !== null) {
                $paused = max(0, $now->getTimestamp() - $ticket->slaPausedAt->getTimestamp());
                $columns['resolution_due_at'] = $ticket->resolutionDueAt->modify(sprintf('+%d seconds', $paused))->format(self::FORMAT);
            }
            $columns['sla_paused_at'] = null;
        }

        if ($target === TicketStatus::Pending && $ticket->status !== TicketStatus::Pending) {
            $columns['sla_paused_at'] = $now->format(self::FORMAT);
        }

        return $columns;
    }

    /**
     * Primera respuesta del soporte (si aún no la había).
     *
     * @return array<string, string>
     */
    public static function afterResponse(Ticket $ticket, DateTimeImmutable $now): array
    {
        return $ticket->firstResponseAt === null ? ['first_response_at' => $now->format(self::FORMAT)] : [];
    }

    /**
     * Situación de ambos relojes y el resumen (el peor).
     *
     * @return array{state: SlaState, response: array{dueAt: DateTimeImmutable, state: SlaState}|null, resolution: array{dueAt: DateTimeImmutable, state: SlaState}|null}|null
     */
    public static function evaluate(Ticket $ticket, SlaTarget $target, DateTimeImmutable $now): ?array
    {
        $response = self::response($ticket, $target, $now);
        $resolution = self::resolution($ticket, $target, $now);
        if ($response === null && $resolution === null) {
            return null;
        }

        $state = SlaState::Met;
        foreach ([$response, $resolution] as $clock) {
            if ($clock !== null && $clock['state']->severity() > $state->severity()) {
                $state = $clock['state'];
            }
        }

        return ['state' => $state, 'response' => $response, 'resolution' => $resolution];
    }

    /**
     * @return array{dueAt: DateTimeImmutable, state: SlaState}|null
     */
    private static function response(Ticket $ticket, SlaTarget $target, DateTimeImmutable $now): ?array
    {
        $due = $ticket->responseDueAt;
        if ($due === null) {
            return null;
        }

        // Sin respuesta explícita, resolver el ticket también cuenta como respuesta.
        $end = $ticket->firstResponseAt ?? ($ticket->status->isOpen() ? null : ($ticket->resolvedAt ?? $now));
        if ($end !== null) {
            return ['dueAt' => $due, 'state' => $end <= $due ? SlaState::Met : SlaState::Breached];
        }

        return ['dueAt' => $due, 'state' => self::running($due, $target->responseMinutes, $now)];
    }

    /**
     * @return array{dueAt: DateTimeImmutable, state: SlaState}|null
     */
    private static function resolution(Ticket $ticket, SlaTarget $target, DateTimeImmutable $now): ?array
    {
        $due = $ticket->resolutionDueAt;
        if ($due === null) {
            return null;
        }

        if (!$ticket->status->isOpen()) {
            return ['dueAt' => $due, 'state' => ($ticket->resolvedAt ?? $now) <= $due ? SlaState::Met : SlaState::Breached];
        }

        if ($ticket->slaPausedAt !== null) {
            return ['dueAt' => $due, 'state' => $ticket->slaPausedAt > $due ? SlaState::Breached : SlaState::Paused];
        }

        return ['dueAt' => $due, 'state' => self::running($due, $target->resolutionMinutes, $now)];
    }

    private static function running(DateTimeImmutable $due, int $targetMinutes, DateTimeImmutable $now): SlaState
    {
        if ($now > $due) {
            return SlaState::Breached;
        }

        $remaining = $due->getTimestamp() - $now->getTimestamp();

        return $remaining <= $targetMinutes * 60 * self::AT_RISK_RATIO ? SlaState::AtRisk : SlaState::OnTrack;
    }

    private static function plusMinutes(DateTimeImmutable $moment, int $minutes): DateTimeImmutable
    {
        return $moment->modify(sprintf('%+d minutes', $minutes));
    }
}
