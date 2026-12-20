<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Tickets;

use Leviair\Tests\Support\TicketApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Ciclo completo de una incidencia, de la apertura al cierre.
 */
final class TicketLifecycleTest extends TicketApiTestCase
{
    #[Test]
    public function el_usuario_abre_un_ticket_que_llega_al_grupo_de_la_categoria(): void
    {
        $this->as($this->user);

        $ticket = $this->openTicket();

        self::assertIsInt($ticket['id']);
        self::assertSame(sprintf('INC-%06d', $ticket['id']), $ticket['code']);
        self::assertSame('new', $ticket['status']);
        self::assertSame(['code' => 'P3', 'name' => 'Media'], $ticket['priority']);
        self::assertSame(['id' => $this->groupN1, 'name' => 'Soporte N1'], $ticket['group']);
        self::assertNull($ticket['assignee']);
        self::assertIsArray($ticket['requester']);
        self::assertSame($this->user, $ticket['requester']['id']);
        self::assertSame(['change:created'], self::activityKinds($ticket));
        self::assertSame(
            ['edit' => true, 'classify' => false, 'changeGroup' => false, 'statuses' => [], 'comment' => true, 'internalNotes' => false, 'upload' => true, 'linkAssets' => false],
            $ticket['allowed'],
        );
        self::assertCount(1, $this->auditEntries('ticket.created'));
    }

    #[Test]
    public function ciclo_completo_asignar_atender_resolver_y_cerrar(): void
    {
        $id = $this->ticketOpenedBy($this->user);

        // La técnica del grupo se lo asigna y lo empieza.
        $this->as($this->technician);
        $assigned = $this->data($this->patchTicket($id, ['assigneeId' => $this->technician, 'impact' => 'high']));
        self::assertSame('assigned', $assigned['status']);
        // Impacto alto × urgencia media = P2 (matriz de prioridad).
        self::assertSame(['code' => 'P2', 'name' => 'Alta'], $assigned['priority']);
        self::assertSame(['in_progress', 'pending', 'resolved'], self::allowed($assigned)['statuses']);

        self::assertSame('in_progress', $this->data($this->changeStatus($id, 'in_progress'))['status']);

        // Nota interna y comentario público.
        self::assertSame(201, $this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Parece la fuente de alimentación.', 'internal' => true])->getStatusCode());
        self::assertSame(201, $this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => '¿Puedes probar con otro cargador?'])->getStatusCode());
        self::assertSame('pending', $this->data($this->changeStatus($id, 'pending'))['status']);

        // El usuario responde: no ve la nota interna.
        $this->as($this->user);
        $seenByUser = $this->ticket($id);
        self::assertNotContains('comment:Parece la fuente de alimentación.', self::activityKinds($seenByUser));
        self::assertContains('comment:¿Puedes probar con otro cargador?', self::activityKinds($seenByUser));
        // Su respuesta devuelve el ticket a En curso automáticamente.
        $replied = $this->data($this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Con otro cargador funciona.']));
        self::assertSame('in_progress', $replied['status']);

        // La técnica lo resuelve explicando la solución.
        $this->as($this->technician);
        $this->assertFieldError($this->changeStatus($id, 'resolved'), 'comment');
        $resolved = $this->data($this->changeStatus($id, 'resolved', 'Sustituido el cargador averiado.'));
        self::assertSame('resolved', $resolved['status']);
        self::assertNotNull($resolved['resolvedAt']);

        // El usuario confirma la solución.
        $this->as($this->user);
        self::assertSame(['closed', 'reopened'], self::allowed($this->ticket($id))['statuses']);
        $closed = $this->data($this->changeStatus($id, 'closed'));
        self::assertSame('closed', $closed['status']);
        self::assertNotNull($closed['closedAt']);
        self::assertSame(['edit' => false, 'classify' => false, 'changeGroup' => false, 'statuses' => [], 'comment' => false, 'internalNotes' => false, 'upload' => false, 'linkAssets' => false], $closed['allowed']);

        // Historial completo, en orden.
        self::assertSame(
            ['created', 'impact', 'priority', 'assignee', 'status', 'status', 'status', 'status', 'status', 'status'],
            array_column($this->history($id), 'field'),
        );
        self::assertSame(['assigned', 'in_progress', 'pending', 'in_progress', 'resolved', 'closed'], array_values(array_filter(
            array_map(static fn(array $row): mixed => $row['field'] === 'status' ? $row['new_value'] : null, $this->history($id)),
        )));
        self::assertCount(5, $this->auditEntries('ticket.status_changed'));
    }

    #[Test]
    public function un_ticket_cerrado_no_admite_cambios(): void
    {
        $id = $this->resolvedTicket();
        $this->as($this->user);
        $this->changeStatus($id, 'closed');

        $this->assertError($this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Una cosa más']), 409, 'ticket_closed');
        $this->assertError($this->changeStatus($id, 'reopened', 'Vuelve a fallar'), 409, 'ticket_closed');

        $this->as($this->supervisor);
        $this->assertError($this->patchTicket($id, ['impact' => 'high']), 409, 'ticket_closed');
    }

    #[Test]
    public function el_usuario_reabre_un_ticket_resuelto_explicando_el_motivo(): void
    {
        $id = $this->resolvedTicket();
        $this->as($this->user);

        $this->assertFieldError($this->changeStatus($id, 'reopened'), 'comment');
        $reopened = $this->data($this->changeStatus($id, 'reopened', 'Ha vuelto a fallar esta tarde.'));

        self::assertSame('reopened', $reopened['status']);
        self::assertNull($reopened['resolvedAt']);
        self::assertIsArray($reopened['assignee']);
        self::assertSame($this->technician, $reopened['assignee']['id']);
        self::assertContains('comment:Ha vuelto a fallar esta tarde.', self::activityKinds($reopened));
    }

    #[Test]
    public function no_se_puede_reabrir_pasados_siete_dias(): void
    {
        $id = $this->resolvedTicket();
        $this->clock->advance(7 * 86400 + 1);
        $this->as($this->user);

        self::assertSame(['closed'], self::allowed($this->ticket($id))['statuses']);
        $this->assertError($this->changeStatus($id, 'reopened', 'Sigue fallando'), 409, 'invalid_transition');
    }

    #[Test]
    public function no_se_puede_empezar_ni_resolver_sin_responsable(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);

        $this->assertError($this->changeStatus($id, 'in_progress'), 409, 'invalid_transition');
        $this->assertError($this->changeStatus($id, 'resolved', 'Hecho'), 409, 'invalid_transition');
    }

    #[Test]
    public function quitar_el_responsable_devuelve_el_ticket_a_nuevo(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        $this->patchTicket($id, ['assigneeId' => $this->technician]);
        $this->changeStatus($id, 'in_progress');

        $ticket = $this->data($this->patchTicket($id, ['assigneeId' => null]));

        self::assertSame('new', $ticket['status']);
        self::assertNull($ticket['assignee']);
    }

    #[Test]
    public function la_supervision_mueve_un_ticket_a_otro_grupo_y_pierde_el_responsable_ajeno(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        $this->patchTicket($id, ['assigneeId' => $this->technician]);

        $this->as($this->supervisor);
        $ticket = $this->data($this->patchTicket($id, ['groupId' => $this->groupN2]));

        self::assertSame(['id' => $this->groupN2, 'name' => 'Soporte N2'], $ticket['group']);
        self::assertNull($ticket['assignee']);
        self::assertSame('new', $ticket['status']);

        // Teresa ya no lo atiende; Nicolás (N2) sí.
        $this->as($this->technician);
        $this->assertError($this->request('GET', "/api/v1/tickets/{$id}"), 404, 'not_found');
        $this->as($this->otherTechnician);
        self::assertSame('assigned', $this->data($this->patchTicket($id, ['assigneeId' => $this->otherTechnician]))['status']);
    }

    #[Test]
    public function el_solicitante_edita_su_ticket_mientras_nadie_lo_atiende(): void
    {
        $id = $this->ticketOpenedBy($this->user);

        $edited = $this->data($this->patchTicket($id, ['title' => 'El portátil no enciende ni cargando', 'description' => 'Ni siquiera se enciende el LED.']));
        self::assertSame('El portátil no enciende ni cargando', $edited['title']);
        self::assertSame('Ni siquiera se enciende el LED.', $edited['description']);
        self::assertSame(['created', 'title', 'description'], array_column($this->history($id), 'field'));

        $this->as($this->technician);
        $this->patchTicket($id, ['assigneeId' => $this->technician]);

        $this->as($this->user);
        $this->assertError($this->patchTicket($id, ['title' => 'Otro título']), 403, 'forbidden');
    }

    #[Test]
    public function el_personal_abre_un_ticket_en_nombre_de_un_usuario(): void
    {
        $this->as($this->technician);

        $ticket = $this->openTicket([
            'type' => 'request',
            'requesterId' => $this->user,
            'impact' => 'medium',
            'urgency' => 'high',
            'assigneeId' => $this->technician,
        ]);

        self::assertSame(['code' => 'P2', 'name' => 'Alta'], $ticket['priority']);
        self::assertSame(['medium', 'high'], [$ticket['impact'], $ticket['urgency']]);

        self::assertIsInt($ticket['id']);
        self::assertSame(sprintf('SOL-%06d', $ticket['id']), $ticket['code']);
        self::assertSame('assigned', $ticket['status']);
        self::assertIsArray($ticket['requester']);
        self::assertSame($this->user, $ticket['requester']['id']);
        self::assertIsArray($ticket['createdBy']);
        self::assertSame($this->technician, $ticket['createdBy']['id']);

        // El usuario lo ve como suyo.
        $this->as($this->user);
        self::assertSame($ticket['id'], $this->ticket($ticket['id'])['id']);
    }

    #[Test]
    public function un_cambio_sin_diferencias_no_deja_historial(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);

        $this->patchTicket($id, ['impact' => 'medium', 'urgency' => 'medium', 'title' => 'El portátil no enciende']);

        self::assertSame(['created'], array_column($this->history($id), 'field'));
        self::assertCount(0, $this->auditEntries('ticket.updated'));
    }

    /**
     * Ticket abierto por el usuario y resuelto por la técnica de N1.
     */
    private function resolvedTicket(): int
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        $this->patchTicket($id, ['assigneeId' => $this->technician]);
        self::assertSame(200, $this->changeStatus($id, 'resolved', 'Solucionado.')->getStatusCode());

        return $id;
    }

    /**
     * @param array<array-key, mixed> $ticket
     *
     * @return array<array-key, mixed>
     */
    private static function allowed(array $ticket): array
    {
        self::assertIsArray($ticket['allowed']);

        return $ticket['allowed'];
    }
}
