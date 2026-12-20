<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Tickets;

use Leviair\Tests\Support\TicketApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Accesos indebidos: la autorización se comprueba en la API, no en la interfaz.
 */
final class TicketAuthorizationTest extends TicketApiTestCase
{
    #[Test]
    public function sin_sesion_no_hay_acceso(): void
    {
        $this->assertError($this->request('GET', '/api/v1/tickets'), 401, 'unauthenticated');
        $this->assertError($this->request('POST', '/api/v1/tickets', ['title' => 'x']), 401, 'unauthenticated');
    }

    #[Test]
    public function modificar_exige_el_token_csrf(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->forgetCsrfToken();

        $this->assertError($this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Hola']), 403, 'csrf_token_invalid');
        $this->assertError($this->upload("/api/v1/tickets/{$id}/attachments", 'nota.txt', 'hola'), 403, 'csrf_token_invalid');
    }

    #[Test]
    public function un_usuario_no_ve_los_tickets_de_otros(): void
    {
        $id = $this->ticketOpenedBy($this->otherUser);
        $this->as($this->user);

        // 404 y no 403: no se revela que el ticket existe.
        $this->assertError($this->request('GET', "/api/v1/tickets/{$id}"), 404, 'not_found');
        $this->assertError($this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Hola']), 404, 'not_found');
        $this->assertError($this->patchTicket($id, ['title' => 'Mío']), 404, 'not_found');
        $this->assertError($this->changeStatus($id, 'closed'), 404, 'not_found');
        self::assertSame([], $this->data($this->request('GET', '/api/v1/tickets')));
    }

    #[Test]
    public function un_tecnico_no_ve_los_tickets_de_otros_grupos(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->otherTechnician);

        $this->assertError($this->request('GET', "/api/v1/tickets/{$id}"), 404, 'not_found');
        $this->assertError($this->patchTicket($id, ['assigneeId' => $this->otherTechnician]), 404, 'not_found');
        self::assertSame(0, $this->json($this->request('GET', '/api/v1/tickets'))['meta']['total'] ?? null);
    }

    #[Test]
    public function la_supervision_ve_todos_los_tickets(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->supervisor);

        self::assertSame($id, $this->ticket($id)['id']);
        self::assertSame([$id], array_column($this->data($this->request('GET', '/api/v1/tickets')), 'id'));
    }

    #[Test]
    public function un_usuario_no_puede_clasificar_ni_asignar_al_abrir(): void
    {
        $this->as($this->user);

        $response = $this->request('POST', '/api/v1/tickets', [
            'type' => 'incident',
            'title' => 'Quiero prioridad',
            'description' => 'Urgente',
            'categoryId' => $this->category,
            'impact' => 'high',
            'urgency' => 'high',
            'assigneeId' => $this->technician,
            'requesterId' => $this->otherUser,
        ]);

        $this->assertFieldError($response, 'impact');
        $this->assertFieldError($response, 'urgency');
        $this->assertFieldError($response, 'assigneeId');
        $this->assertFieldError($response, 'requesterId');
    }

    #[Test]
    public function un_usuario_no_puede_clasificar_ni_asignar_despues(): void
    {
        $id = $this->ticketOpenedBy($this->user);

        $this->assertError($this->patchTicket($id, ['impact' => 'high']), 403, 'forbidden');
        $this->assertError($this->patchTicket($id, ['urgency' => 'high']), 403, 'forbidden');
        $this->assertError($this->patchTicket($id, ['assigneeId' => $this->technician]), 403, 'forbidden');
        $this->assertError($this->patchTicket($id, ['groupId' => $this->groupN2]), 403, 'forbidden');
        $this->assertError($this->changeStatus($id, 'resolved', 'Ya está'), 409, 'invalid_transition');
    }

    #[Test]
    public function un_usuario_no_puede_escribir_notas_internas(): void
    {
        $id = $this->ticketOpenedBy($this->user);

        $this->assertError($this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Secreto', 'internal' => true]), 403, 'forbidden');
    }

    #[Test]
    public function un_tecnico_no_mueve_tickets_a_otro_grupo(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);

        $this->assertError($this->patchTicket($id, ['groupId' => $this->groupN2]), 403, 'forbidden');
    }

    #[Test]
    public function el_responsable_debe_ser_tecnico_activo_del_grupo(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $inactive = $this->createUser('technician', ['active' => false]);
        $this->pdo->prepare('INSERT INTO support_group_user (support_group_id, user_id) VALUES (?, ?)')->execute([$this->groupN1, $inactive]);
        $this->as($this->technician);

        $this->assertFieldError($this->patchTicket($id, ['assigneeId' => $this->otherTechnician]), 'assigneeId');
        $this->assertFieldError($this->patchTicket($id, ['assigneeId' => $this->user]), 'assigneeId');
        $this->assertFieldError($this->patchTicket($id, ['assigneeId' => $inactive]), 'assigneeId');
    }

    #[Test]
    public function el_responsable_de_otro_grupo_atiende_el_ticket_que_tiene_asignado(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        // Situación posible si Nicolás tenía el ticket asignado y después dejó el grupo N1.
        $this->pdo->prepare('UPDATE tickets SET assignee_id = ?, status = ? WHERE id = ?')->execute([$this->otherTechnician, 'assigned', $id]);
        $this->as($this->otherTechnician);

        self::assertSame('in_progress', $this->data($this->changeStatus($id, 'in_progress'))['status']);
    }

    #[Test]
    public function catalogo_y_busquedas_de_personas_segun_el_perfil(): void
    {
        $this->as($this->user);
        $catalog = $this->data($this->request('GET', '/api/v1/tickets/catalog'));
        self::assertSame([], $catalog['groups']);
        self::assertSame(['P1', 'P2', 'P3', 'P4'], array_column(self::list($catalog['priorities']), 'code'));
        $this->assertError($this->request('GET', '/api/v1/tickets/assignees'), 403, 'forbidden');
        $this->assertError($this->request('GET', '/api/v1/tickets/requesters?search=a'), 403, 'forbidden');

        $this->as($this->technician);
        self::assertNotSame([], $this->data($this->request('GET', '/api/v1/tickets/catalog'))['groups']);
        self::assertSame(
            [['id' => $this->technician, 'name' => 'Teresa']],
            $this->data($this->request('GET', "/api/v1/tickets/assignees?groupId={$this->groupN1}")),
        );
        $requesters = $this->data($this->request('GET', '/api/v1/tickets/requesters?search=Ulises'));
        self::assertSame([$this->user], array_column(self::list($requesters), 'id'));
    }

    #[Test]
    public function no_se_pueden_borrar_grupos_con_tickets(): void
    {
        $this->ticketOpenedBy($this->user);
        $this->pdo->prepare('DELETE FROM support_group_user WHERE support_group_id = ?')->execute([$this->groupN1]);
        $this->actingAs('admin');

        $this->assertError($this->request('DELETE', "/api/v1/support-groups/{$this->groupN1}"), 409, 'group_in_use');
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function list(mixed $value): array
    {
        self::assertIsArray($value);
        self::assertTrue(array_is_list($value));

        /** @var list<array<array-key, mixed>> */
        return $value;
    }
}
