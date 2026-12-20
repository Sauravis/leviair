<?php

declare(strict_types=1);

namespace Leviair\Tests\Unit\Sla;

use DateTimeImmutable;
use DateTimeZone;
use Leviair\Sla\Domain\SlaClock;
use Leviair\Sla\Domain\SlaState;
use Leviair\Sla\Domain\SlaTarget;
use Leviair\Tickets\Domain\Ticket;
use Leviair\Tickets\Domain\TicketStatus;
use Leviair\Tickets\Domain\TicketType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SlaClockTest extends TestCase
{
    private const string CREATED = '2026-12-21 08:00:00';

    #[Test]
    public function los_vencimientos_iniciales_parten_de_la_creacion(): void
    {
        self::assertSame(
            ['response_due_at' => '2026-12-21 12:00:00', 'resolution_due_at' => '2026-12-22 08:00:00'],
            SlaClock::initialDueDates(self::at(self::CREATED), self::p3()),
        );
    }

    #[Test]
    public function en_plazo_en_riesgo_e_incumplido_segun_el_tiempo_restante(): void
    {
        $ticket = self::ticket();

        // P3: 4 h de respuesta. En riesgo cuando queda un 25 % (1 h) o menos.
        self::assertSame(SlaState::OnTrack, self::evaluate($ticket, '2026-12-21 10:59:59')['response']['state'] ?? null);
        self::assertSame(SlaState::AtRisk, self::evaluate($ticket, '2026-12-21 11:00:00')['response']['state'] ?? null);
        self::assertSame(SlaState::AtRisk, self::evaluate($ticket, '2026-12-21 12:00:00')['response']['state'] ?? null);
        self::assertSame(SlaState::Breached, self::evaluate($ticket, '2026-12-21 12:00:01')['response']['state'] ?? null);

        // El resumen es el peor de los dos relojes.
        self::assertSame(SlaState::Breached, self::evaluate($ticket, '2026-12-21 12:00:01')['state']);
    }

    #[Test]
    public function la_respuesta_se_cumple_o_se_incumple_al_responder(): void
    {
        $inTime = self::ticket(firstResponseAt: '2026-12-21 09:00:00');
        $late = self::ticket(firstResponseAt: '2026-12-21 13:00:00');

        self::assertSame(SlaState::Met, self::evaluate($inTime, '2026-12-21 20:00:00')['response']['state'] ?? null);
        self::assertSame(SlaState::Breached, self::evaluate($late, '2026-12-21 20:00:00')['response']['state'] ?? null);
        // La resolución sigue su curso.
        self::assertSame(SlaState::OnTrack, self::evaluate($inTime, '2026-12-21 20:00:00')['state'] ?? null);
    }

    #[Test]
    public function resolver_sin_respuesta_previa_cuenta_como_respuesta(): void
    {
        $resolved = self::ticket(status: TicketStatus::Resolved, resolvedAt: '2026-12-21 09:30:00');

        $sla = self::evaluate($resolved, '2026-12-25 00:00:00');

        self::assertSame(SlaState::Met, $sla['response']['state'] ?? null);
        self::assertSame(SlaState::Met, $sla['resolution']['state'] ?? null);
        self::assertSame(SlaState::Met, $sla['state']);
    }

    #[Test]
    public function un_ticket_resuelto_tarde_queda_incumplido(): void
    {
        $resolved = self::ticket(status: TicketStatus::Closed, firstResponseAt: '2026-12-21 09:00:00', resolvedAt: '2026-12-22 09:00:00');

        self::assertSame(SlaState::Breached, self::evaluate($resolved, '2026-12-30 00:00:00')['resolution']['state'] ?? null);
    }

    #[Test]
    public function pendiente_pausa_el_reloj_y_al_reanudar_se_aplaza_el_vencimiento(): void
    {
        $now = self::at('2026-12-21 10:00:00');
        $inProgress = self::ticket(status: TicketStatus::InProgress, firstResponseAt: '2026-12-21 09:00:00');

        self::assertSame(['sla_paused_at' => '2026-12-21 10:00:00'], SlaClock::afterStatusChange($inProgress, TicketStatus::Pending, self::p3(), true, $now));

        // Mientras está en pausa no se incumple aunque pase el vencimiento.
        $pending = self::ticket(status: TicketStatus::Pending, firstResponseAt: '2026-12-21 09:00:00', pausedAt: '2026-12-21 10:00:00');
        self::assertSame(SlaState::Paused, self::evaluate($pending, '2026-12-23 00:00:00')['resolution']['state'] ?? null);

        // Tras 5 horas de pausa, el vencimiento (22/12 08:00) se aplaza 5 horas.
        self::assertSame(
            ['resolution_due_at' => '2026-12-22 13:00:00', 'sla_paused_at' => null],
            SlaClock::afterStatusChange($pending, TicketStatus::InProgress, self::p3(), false, self::at('2026-12-21 15:00:00')),
        );
    }

    #[Test]
    public function una_pausa_tras_el_vencimiento_no_oculta_el_incumplimiento(): void
    {
        $pending = self::ticket(status: TicketStatus::Pending, firstResponseAt: '2026-12-21 09:00:00', pausedAt: '2026-12-22 09:00:00');

        self::assertSame(SlaState::Breached, self::evaluate($pending, '2026-12-22 10:00:00')['resolution']['state'] ?? null);
    }

    #[Test]
    public function reabrir_reinicia_el_plazo_de_resolucion(): void
    {
        $resolved = self::ticket(status: TicketStatus::Resolved, firstResponseAt: '2026-12-21 09:00:00', resolvedAt: '2026-12-21 18:00:00');

        self::assertSame(
            ['resolution_due_at' => '2026-12-24 10:00:00', 'sla_paused_at' => null, 'resolution_warned_at' => null, 'resolution_breached_at' => null],
            SlaClock::afterStatusChange($resolved, TicketStatus::Reopened, self::p3(), false, self::at('2026-12-23 10:00:00')),
        );
    }

    #[Test]
    public function la_primera_respuesta_del_soporte_se_registra_una_vez(): void
    {
        $now = self::at('2026-12-21 09:15:00');

        self::assertSame(
            ['first_response_at' => '2026-12-21 09:15:00'],
            SlaClock::afterStatusChange(self::ticket(status: TicketStatus::Assigned), TicketStatus::InProgress, self::p3(), true, $now),
        );
        // El solicitante no responde por el soporte.
        self::assertSame([], SlaClock::afterStatusChange(self::ticket(status: TicketStatus::Assigned), TicketStatus::InProgress, self::p3(), false, $now));
        // Ya respondido: no cambia.
        self::assertSame([], SlaClock::afterResponse(self::ticket(firstResponseAt: '2026-12-21 08:30:00'), $now));
    }

    #[Test]
    public function cambiar_de_prioridad_mueve_los_vencimientos_la_diferencia_de_objetivos(): void
    {
        $p1 = new SlaTarget('P1', 15, 240);
        $now = self::at('2026-12-21 08:05:00');

        // De P3 (4 h / 24 h) a P1 (15 min / 4 h): -225 min y -20 h.
        self::assertSame(
            [
                'response_due_at' => '2026-12-21 08:15:00',
                'response_breached_at' => null,
                'resolution_due_at' => '2026-12-21 12:00:00',
                'resolution_warned_at' => null,
                'resolution_breached_at' => null,
            ],
            SlaClock::afterPriorityChange(self::ticket(), self::p3(), $p1, $now),
        );

        // Si el nuevo vencimiento ya ha pasado, las marcas de aviso se conservan (no se repite el aviso).
        $late = SlaClock::afterPriorityChange(self::ticket(), self::p3(), $p1, self::at('2026-12-21 13:00:00'));
        self::assertArrayNotHasKey('resolution_breached_at', $late);
        self::assertArrayNotHasKey('response_breached_at', $late);
    }

    #[Test]
    public function un_ticket_sin_vencimientos_no_tiene_sla(): void
    {
        $ticket = new Ticket(1, TicketType::Incident, 't', 'd', TicketStatus::New, 'P3', 1, 1, 1, null, null, null);

        self::assertNull(SlaClock::evaluate($ticket, self::p3(), self::at(self::CREATED)));
    }

    private static function p3(): SlaTarget
    {
        return new SlaTarget('P3', 240, 1440);
    }

    private static function ticket(
        TicketStatus $status = TicketStatus::New,
        ?string $firstResponseAt = null,
        ?string $resolvedAt = null,
        ?string $pausedAt = null,
    ): Ticket {
        return new Ticket(
            id: 7,
            type: TicketType::Incident,
            title: 'Sin red',
            description: 'No hay conexión',
            status: $status,
            priorityCode: 'P3',
            categoryId: 1,
            requesterId: 10,
            createdBy: 10,
            groupId: 1,
            assigneeId: 20,
            resolvedAt: $resolvedAt !== null ? self::at($resolvedAt) : null,
            createdAt: self::at(self::CREATED),
            firstResponseAt: $firstResponseAt !== null ? self::at($firstResponseAt) : null,
            responseDueAt: self::at('2026-12-21 12:00:00'),
            resolutionDueAt: self::at('2026-12-22 08:00:00'),
            slaPausedAt: $pausedAt !== null ? self::at($pausedAt) : null,
        );
    }

    /**
     * @return array{state: SlaState, response: array{dueAt: DateTimeImmutable, state: SlaState}|null, resolution: array{dueAt: DateTimeImmutable, state: SlaState}|null}|null
     */
    private static function evaluate(Ticket $ticket, string $now): ?array
    {
        return SlaClock::evaluate($ticket, self::p3(), self::at($now));
    }

    private static function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('UTC'));
    }
}
