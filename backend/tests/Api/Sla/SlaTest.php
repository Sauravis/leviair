<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Sla;

use Leviair\Tests\Support\TicketApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Reglas SLA de extremo a extremo: objetivos por prioridad (P3: 4 h de respuesta,
 * 24 h de resolución), primera respuesta, pausa en Pendiente, cambios de prioridad,
 * reapertura, bandejas y avisos del monitor. El reloj empieza el 2026-12-20 a las 10:00 UTC.
 */
final class SlaTest extends TicketApiTestCase
{
    #[Test]
    public function al_abrir_se_calculan_los_vencimientos_que_solo_ve_el_soporte(): void
    {
        $id = $this->ticketOpenedBy($this->user);

        self::assertArrayNotHasKey('sla', $this->ticket($id));
        self::assertArrayNotHasKey('sla', $this->listItem('/api/v1/tickets?scope=mine', $id));

        $this->as($this->technician);
        $sla = $this->sla($id);
        self::assertSame('on_track', $sla['state']);
        self::assertSame(['dueAt' => '2026-12-20T14:00:00Z', 'state' => 'on_track', 'respondedAt' => null], $sla['response']);
        self::assertSame(['dueAt' => '2026-12-21T10:00:00Z', 'state' => 'on_track', 'pausedSince' => null], $sla['resolution']);
        self::assertSame(['responseMinutes' => 240, 'resolutionMinutes' => 1440], $sla['targets']);
        self::assertIsArray($this->listItem('/api/v1/tickets', $id)['sla']);
    }

    #[Test]
    public function la_primera_respuesta_publica_del_soporte_cumple_el_sla_de_respuesta(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        // El propio solicitante no cuenta como respuesta.
        $this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Añado que tampoco carga.']);

        $this->as($this->technician);
        $this->clock->advance(1800);
        // Una nota interna tampoco.
        $this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Revisar garantía.', 'internal' => true]);
        self::assertNull($this->responseClock($id)['respondedAt']);

        $this->clock->advance(1800);
        $this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => '¿Has probado otro enchufe?']);

        self::assertSame(['dueAt' => '2026-12-20T14:00:00Z', 'state' => 'met', 'respondedAt' => '2026-12-20T11:00:00Z'], $this->responseClock($id));
    }

    #[Test]
    public function pendiente_pausa_la_resolucion_y_al_reanudar_se_aplaza_el_vencimiento(): void
    {
        $id = $this->assignedTicket();
        $this->clock->advance(3600);
        $this->as($this->technician);
        $this->changeStatus($id, 'pending');

        $sla = $this->sla($id);
        self::assertSame('paused', $sla['state']);
        self::assertIsArray($sla['resolution']);
        self::assertSame('2026-12-20T11:00:00Z', $sla['resolution']['pausedSince']);
        // El cambio de estado del soporte cuenta como primera respuesta.
        self::assertSame('met', $this->responseClock($id)['state']);

        // Dos horas después responde el solicitante y el reloj se reanuda.
        $this->clock->advance(7200);
        $this->as($this->user);
        $this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Ya lo he probado.']);

        $this->as($this->technician);
        self::assertSame(['dueAt' => '2026-12-21T12:00:00Z', 'state' => 'on_track', 'pausedSince' => null], $this->resolutionClock($id));
    }

    #[Test]
    public function cambiar_la_prioridad_recalcula_los_vencimientos_abiertos(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        $this->clock->advance(600);

        // P3 → P2: 1 h de respuesta y 8 h de resolución desde la apertura.
        $ticket = $this->data($this->patchTicket($id, ['impact' => 'high']));
        self::assertSame('P2', self::priorityCode($ticket));
        self::assertSame('2026-12-20T11:00:00Z', $this->responseClock($id)['dueAt']);
        self::assertSame('2026-12-20T18:00:00Z', $this->resolutionClock($id)['dueAt']);
    }

    #[Test]
    public function reabrir_reinicia_el_plazo_de_resolucion(): void
    {
        $id = $this->assignedTicket();
        $this->clock->advance(3600);
        $this->as($this->technician);
        $this->changeStatus($id, 'resolved', 'Cambiado el cargador.');

        $sla = $this->sla($id);
        self::assertSame('met', $sla['state']);

        $this->clock->advance(3600);
        $this->as($this->user);
        $this->changeStatus($id, 'reopened', 'Vuelve a fallar.');

        $this->as($this->technician);
        self::assertSame(['dueAt' => '2026-12-21T12:00:00Z', 'state' => 'on_track', 'pausedSince' => null], $this->resolutionClock($id));
    }

    #[Test]
    public function las_bandejas_cuentan_y_filtran_los_tickets_en_riesgo_y_vencidos(): void
    {
        $answered = $this->assignedTicket();
        $this->request('POST', "/api/v1/tickets/{$answered}/comments", ['body' => 'Lo reviso hoy.']);
        $resolved = $this->assignedTicket();
        $this->changeStatus($resolved, 'resolved', 'Hecho.');
        $unanswered = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);

        self::assertSame(['mine' => 1, 'unassigned' => 1, 'atRisk' => 0, 'breached' => 0], $this->queues());

        // A las 13:00 queda 1 h de las 4 de respuesta (≤ 25 %): el ticket sin respuesta entra en riesgo.
        $this->clock->advance(3 * 3600);
        $this->as($this->technician);
        self::assertSame(['mine' => 1, 'unassigned' => 1, 'atRisk' => 1, 'breached' => 0], $this->queues());
        self::assertSame([$unanswered], $this->listIds('/api/v1/tickets?sla=at_risk'));

        // Al día siguiente a las 5:00 la respuesta ha vencido y al atendido le quedan 5 h de 24.
        $this->clock->advance(16 * 3600);
        $this->as($this->technician);
        self::assertSame(['mine' => 1, 'unassigned' => 1, 'atRisk' => 1, 'breached' => 1], $this->queues());
        self::assertSame([$answered], $this->listIds('/api/v1/tickets?sla=at_risk'));
        self::assertSame([$unanswered], $this->listIds('/api/v1/tickets?sla=breached'));

        $this->clock->advance(5 * 3600 + 1);
        $this->as($this->technician);
        self::assertSame(['mine' => 1, 'unassigned' => 1, 'atRisk' => 0, 'breached' => 2], $this->queues());
        self::assertNotContains($resolved, $this->listIds('/api/v1/tickets?sla=breached'));
    }

    #[Test]
    public function la_orden_por_vencimiento_pone_primero_el_mas_urgente(): void
    {
        $this->as($this->technician);
        $urgent = $this->openTicket(['requesterId' => $this->user, 'impact' => 'high', 'urgency' => 'high'])['id'];
        $this->clock->advance(60);
        $normal = $this->openTicket(['requesterId' => $this->user])['id'];

        self::assertSame([$normal, $urgent], $this->listIds('/api/v1/tickets'));
        self::assertSame([$urgent, $normal], $this->listIds('/api/v1/tickets?sort=due'));
    }

    #[Test]
    public function los_usuarios_no_tienen_bandejas_ni_filtros_sla(): void
    {
        $answered = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        $this->request('POST', "/api/v1/tickets/{$answered}/comments", ['body' => 'Lo miro.']);
        $unanswered = $this->ticketOpenedBy($this->user);
        $this->clock->advance(5 * 3600);
        $this->as($this->user);

        $this->assertError($this->request('GET', '/api/v1/tickets/queues'), 403, 'forbidden');
        // El filtro por SLA se ignora: no permite deducir qué tickets propios han incumplido.
        self::assertEqualsCanonicalizing([$answered, $unanswered], $this->listIds('/api/v1/tickets?sla=breached'));
        self::assertSame([$unanswered, $answered], $this->listIds('/api/v1/tickets?sort=due'));
    }

    #[Test]
    public function el_monitor_avisa_una_sola_vez_del_riesgo_y_escala_el_incumplimiento(): void
    {
        $id = $this->assignedTicket();
        $this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Lo miro enseguida.']);

        $this->clock->advance(19 * 3600);
        $this->runWorker(tasks: true);
        $this->runWorker(tasks: true);

        self::assertSame(1, $this->notificationsOf($this->technician, 'sla.at_risk'));
        self::assertSame(0, $this->notificationsOf($this->supervisor, 'sla.at_risk'));

        $this->clock->advance(5 * 3600 + 1);
        $this->runWorker(tasks: true);
        $this->runWorker(tasks: true);

        self::assertSame(1, $this->notificationsOf($this->technician, 'sla.breached'));
        self::assertSame(1, $this->notificationsOf($this->supervisor, 'sla.breached'));
        // El solicitante nunca recibe avisos internos del SLA.
        self::assertSame(0, $this->notificationsOf($this->user, 'sla.at_risk') + $this->notificationsOf($this->user, 'sla.breached'));
        self::assertCount(1, $this->auditEntries('ticket.sla_breached'));

        $this->as($this->technician);
        self::assertSame('breached', $this->sla($id)['state']);
    }

    #[Test]
    public function el_monitor_no_avisa_de_tickets_en_pausa_ni_cerrados(): void
    {
        $paused = $this->assignedTicket();
        $this->changeStatus($paused, 'pending');
        $resolved = $this->assignedTicket();
        $this->changeStatus($resolved, 'resolved', 'Hecho.');

        $this->clock->advance(30 * 3600);
        $this->runWorker(tasks: true);

        self::assertSame(0, $this->notificationsOf($this->technician, 'sla.at_risk') + $this->notificationsOf($this->technician, 'sla.breached'));
    }

    #[Test]
    public function el_soporte_consulta_las_politicas_y_solo_la_administracion_las_cambia(): void
    {
        $this->as($this->technician);
        $policies = $this->data($this->request('GET', '/api/v1/sla/policies'));
        self::assertIsArray($policies['priorities']);
        self::assertCount(4, $policies['priorities']);
        self::assertIsArray($policies['matrix']);
        $this->assertError($this->request('PATCH', '/api/v1/sla/policies/P3', ['responseMinutes' => 120, 'resolutionMinutes' => 960]), 403, 'forbidden');

        $this->as($this->user);
        $this->assertError($this->request('GET', '/api/v1/sla/policies'), 403, 'forbidden');

        $this->actingAs('admin');
        $this->assertFieldError($this->request('PATCH', '/api/v1/sla/policies/P3', ['responseMinutes' => 2000, 'resolutionMinutes' => 960]), 'responseMinutes');
        $this->assertFieldError($this->request('PATCH', '/api/v1/sla/policies/P3', ['responseMinutes' => 0, 'resolutionMinutes' => 960]), 'responseMinutes');
        $this->assertFieldError($this->request('PATCH', '/api/v1/sla/policies/P3', ['responseMinutes' => 60, 'resolutionMinutes' => 'mucho']), 'resolutionMinutes');
        $this->assertError($this->request('PATCH', '/api/v1/sla/policies/P9', ['responseMinutes' => 60, 'resolutionMinutes' => 120]), 404, 'not_found');

        $updated = $this->request('PATCH', '/api/v1/sla/policies/P3', ['responseMinutes' => 120, 'resolutionMinutes' => 960]);
        self::assertSame(200, $updated->getStatusCode(), (string) $updated->getBody());
        self::assertCount(1, $this->auditEntries('sla_policy.updated'));

        // Los tickets nuevos usan los objetivos nuevos.
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        self::assertSame(['responseMinutes' => 120, 'resolutionMinutes' => 960], $this->sla($id)['targets']);
        self::assertSame('2026-12-20T12:00:00Z', $this->responseClock($id)['dueAt']);
    }

    /**
     * Ticket del usuario asignado a la técnica, con la sesión de la técnica abierta.
     */
    private function assignedTicket(): int
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        self::assertSame(200, $this->patchTicket($id, ['assigneeId' => $this->technician])->getStatusCode());

        return $id;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function sla(int $id): array
    {
        $sla = $this->ticket($id)['sla'] ?? null;
        self::assertIsArray($sla);

        return $sla;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function responseClock(int $id): array
    {
        $clock = $this->sla($id)['response'];
        self::assertIsArray($clock);

        return $clock;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function resolutionClock(int $id): array
    {
        $clock = $this->sla($id)['resolution'];
        self::assertIsArray($clock);

        return $clock;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function queues(): array
    {
        $response = $this->request('GET', '/api/v1/tickets/queues');
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return $this->data($response);
    }

    /**
     * @return list<int>
     */
    private function listIds(string $path): array
    {
        $response = $this->request('GET', $path);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return array_values(array_map(static function (mixed $item): int {
            self::assertIsArray($item);
            self::assertIsInt($item['id']);

            return $item['id'];
        }, $this->data($response)));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function listItem(string $path, int $id): array
    {
        foreach ($this->data($this->request('GET', $path)) as $item) {
            self::assertIsArray($item);
            if ($item['id'] === $id) {
                return $item;
            }
        }
        self::fail("El ticket {$id} no aparece en {$path}");
    }

    private function notificationsOf(int $userId, string $type): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = ?');
        $statement->execute([$userId, $type]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array<array-key, mixed> $ticket
     */
    private static function priorityCode(array $ticket): string
    {
        self::assertIsArray($ticket['priority']);
        self::assertIsString($ticket['priority']['code']);

        return $ticket['priority']['code'];
    }
}
