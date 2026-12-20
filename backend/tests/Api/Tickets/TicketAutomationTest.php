<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Tickets;

use Leviair\Tests\Support\TicketApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Automatizaciones de la fase 3: asignación automática, cierre de resueltos
 * y reactivación cuando el solicitante responde.
 */
final class TicketAutomationTest extends TicketApiTestCase
{
    private int $networkGroup;
    private int $networkCategory;
    private int $alice;
    private int $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alice = $this->createUser('technician', ['name' => 'Alicia']);
        $this->bob = $this->createUser('technician', ['name' => 'Bruno']);
        $this->networkGroup = $this->createGroup('Redes', $this->alice, $this->bob);
        $this->pdo->prepare('UPDATE support_groups SET auto_assign = 1 WHERE id = ?')->execute([$this->networkGroup]);
        $this->networkCategory = $this->createCategory('Red', $this->networkGroup);
    }

    #[Test]
    public function el_grupo_con_reparto_automatico_asigna_al_miembro_con_menos_carga(): void
    {
        $first = $this->openNetworkTicket();
        self::assertSame('assigned', $first['status']);
        self::assertSame($this->alice, self::assigneeId($first));

        // Alicia ya tiene uno abierto: el siguiente va a Bruno, y el tercero de nuevo a Alicia.
        self::assertSame($this->bob, self::assigneeId($this->openNetworkTicket()));
        self::assertSame($this->alice, self::assigneeId($this->openNetworkTicket()));

        self::assertIsInt($first['id']);
        $assignment = array_values(array_filter($this->history($first['id']), static fn(array $row): bool => $row['field'] === 'assignee'));
        self::assertCount(1, $assignment);
        self::assertNull($assignment[0]['user_id'], 'La asignación automática la hace el sistema');

        self::assertSame(2, $this->notificationsOf($this->alice, 'ticket.assigned'));
        self::assertSame(1, $this->notificationsOf($this->bob, 'ticket.assigned'));
    }

    #[Test]
    public function los_tickets_cerrados_no_cuentan_como_carga_ni_los_miembros_inactivos_reciben_tickets(): void
    {
        $first = $this->openNetworkTicket();
        self::assertSame($this->alice, self::assigneeId($first));
        self::assertIsInt($first['id']);
        $this->pdo->prepare("UPDATE tickets SET status = 'closed' WHERE id = ?")->execute([$first['id']]);
        $this->pdo->prepare('UPDATE users SET is_active = 0 WHERE id = ?')->execute([$this->bob]);

        self::assertSame($this->alice, self::assigneeId($this->openNetworkTicket()));
    }

    #[Test]
    public function sin_reparto_automatico_el_ticket_queda_sin_asignar_y_avisa_al_grupo(): void
    {
        $this->as($this->user);
        $ticket = $this->openTicket();

        self::assertSame('new', $ticket['status']);
        self::assertNull($ticket['assignee']);
        self::assertSame(1, $this->notificationsOf($this->technician, 'ticket.unassigned'));
    }

    #[Test]
    public function mover_un_ticket_a_un_grupo_con_reparto_lo_asigna_salvo_que_se_elija_responsable(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->supervisor);

        $moved = $this->data($this->patchTicket($id, ['groupId' => $this->networkGroup]));
        self::assertSame($this->alice, self::assigneeId($moved));

        $other = $this->ticketOpenedBy($this->user);
        $this->as($this->supervisor);
        $chosen = $this->data($this->patchTicket($other, ['groupId' => $this->networkGroup, 'assigneeId' => $this->alice]));
        self::assertSame($this->alice, self::assigneeId($chosen));
    }

    #[Test]
    public function el_worker_cierra_los_resueltos_tras_siete_dias(): void
    {
        $id = $this->resolvedTicket();

        $this->clock->advance(7 * 86400 - 60);
        $this->runWorker(tasks: true);
        self::assertSame('resolved', $this->statusOf($id));

        $this->clock->advance(120);
        $this->runWorker(tasks: true);
        self::assertSame('closed', $this->statusOf($id));

        $closing = array_values(array_filter($this->history($id), static fn(array $row): bool => $row['new_value'] === 'closed'));
        self::assertCount(1, $closing);
        self::assertNull($closing[0]['user_id']);
        self::assertCount(1, $this->auditEntries('ticket.auto_closed'));
        self::assertSame(1, $this->notificationsOf($this->user, 'ticket.auto_closed'));
        // El correo de aviso sale por la cola.
        self::assertContains($this->emailOf($this->user), array_column($this->mailer->sent, 'to'));
    }

    #[Test]
    public function un_ticket_reabierto_no_se_cierra_solo(): void
    {
        $id = $this->resolvedTicket();
        $this->clock->advance(3600);
        $this->as($this->user);
        $this->changeStatus($id, 'reopened', 'Vuelve a fallar.');

        $this->clock->advance(8 * 86400);
        $this->runWorker(tasks: true);

        self::assertSame('reopened', $this->statusOf($id));
    }

    #[Test]
    public function la_respuesta_del_solicitante_reactiva_un_ticket_pendiente_y_avisa_al_responsable(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        $this->patchTicket($id, ['assigneeId' => $this->technician]);
        $this->changeStatus($id, 'pending');

        $this->as($this->user);
        $ticket = $this->data($this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Te adjunto lo que pedías.']));

        self::assertSame('in_progress', $ticket['status']);
        $reactivation = array_values(array_filter($this->history($id), static fn(array $row): bool => $row['new_value'] === 'in_progress'));
        self::assertCount(1, $reactivation);
        self::assertNull($reactivation[0]['user_id']);
        $audit = $this->auditEntries('ticket.status_changed');
        $last = end($audit);
        self::assertIsArray($last);
        self::assertNull($last['user_id']);
        // Lo hace el sistema, y queda constancia de quién lo provocó.
        self::assertSame('system', $last['actor_type']);
        self::assertEquals(['status' => 'in_progress', 'reason' => 'requester_reply', 'triggeredBy' => $this->user], json_decode((string) $last['new_values'], true));
        self::assertSame(1, $this->notificationsOf($this->technician, 'ticket.requester_reply'));
    }

    #[Test]
    public function otros_comentarios_no_cambian_el_estado(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        $this->patchTicket($id, ['assigneeId' => $this->technician]);
        $this->changeStatus($id, 'pending');

        // Ni las notas internas ni los comentarios públicos del soporte reactivan el ticket.
        $this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Esperando al usuario.', 'internal' => true]);
        $this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => '¿Pudiste probarlo?']);
        self::assertSame('pending', $this->statusOf($id));

        // Un comentario del solicitante en un ticket que no está pendiente tampoco.
        $other = $this->ticketOpenedBy($this->user);
        $this->request('POST', "/api/v1/tickets/{$other}/comments", ['body' => 'Más detalles.']);
        self::assertSame('new', $this->statusOf($other));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function openNetworkTicket(): array
    {
        $this->as($this->user);

        return $this->openTicket(['categoryId' => $this->networkCategory, 'title' => 'Sin wifi en la sala 2']);
    }

    private function resolvedTicket(): int
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        $this->patchTicket($id, ['assigneeId' => $this->technician]);
        self::assertSame(200, $this->changeStatus($id, 'resolved', 'Solucionado.')->getStatusCode());

        return $id;
    }

    private function statusOf(int $id): string
    {
        $statement = $this->pdo->prepare('SELECT status FROM tickets WHERE id = ?');
        $statement->execute([$id]);

        return (string) $statement->fetchColumn();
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
    private static function assigneeId(array $ticket): int
    {
        self::assertIsArray($ticket['assignee'], 'El ticket debería tener responsable');
        self::assertIsInt($ticket['assignee']['id']);

        return $ticket['assignee']['id'];
    }
}
