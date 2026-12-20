<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Notifications;

use Leviair\Tests\Support\TicketApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Notificaciones internas y correos en cola por eventos de tickets.
 */
final class NotificationTest extends TicketApiTestCase
{
    #[Test]
    public function la_asignacion_avisa_al_responsable_en_la_aplicacion_y_por_correo(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->supervisor);
        $this->patchTicket($id, ['assigneeId' => $this->technician]);

        // El correo espera en la cola hasta que pasa el worker.
        self::assertSame([], $this->mailsTo($this->technician));
        $this->runWorker();
        $mails = $this->mailsTo($this->technician);
        // Uno al llegar al grupo y otro al asignárselo.
        self::assertCount(2, $mails);
        self::assertSame(sprintf('LEVIAIR · INC-%06d te ha sido asignado', $id), $mails[1]['subject']);
        self::assertStringContainsString("/tickets/{$id}", $mails[1]['body']);

        $this->as($this->technician);
        $list = $this->json($this->request('GET', '/api/v1/notifications'));
        self::assertIsArray($list['data']);
        $assigned = array_values(array_filter($list['data'], static fn(mixed $item): bool => is_array($item) && $item['type'] === 'ticket.assigned'));
        self::assertCount(1, $assigned);
        self::assertSame($id, $assigned[0]['ticketId']);
        self::assertNull($assigned[0]['readAt']);
        self::assertIsArray($list['meta']);
        self::assertSame(2, $list['meta']['unread'], 'Llegada al grupo y asignación');
    }

    #[Test]
    public function las_notas_internas_nunca_avisan_al_solicitante(): void
    {
        $id = $this->assignedTicket();
        $this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Sospecho del disco.', 'internal' => true]);
        self::assertSame(0, $this->unreadOf($this->user));

        $this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => '¿Puedes reiniciar?']);
        self::assertSame(1, $this->unreadOf($this->user));
    }

    #[Test]
    public function nadie_recibe_avisos_de_sus_propias_acciones_ni_los_usuarios_inactivos(): void
    {
        // La técnica se asigna su ticket: no se avisa a sí misma.
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        $before = $this->unreadOf($this->technician);
        $this->patchTicket($id, ['assigneeId' => $this->technician]);
        self::assertSame($before, $this->unreadOf($this->technician));

        // Un solicitante desactivado no recibe nada.
        $this->pdo->prepare('UPDATE users SET is_active = 0 WHERE id = ?')->execute([$this->user]);
        $this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Lo reviso.']);
        self::assertSame(0, $this->unreadOf($this->user));
    }

    #[Test]
    public function cada_usuario_gestiona_solo_sus_notificaciones(): void
    {
        $id = $this->assignedTicket();
        $this->request('POST', "/api/v1/tickets/{$id}/comments", ['body' => 'Primera respuesta.']);
        $this->changeStatus($id, 'pending');

        $this->as($this->user);
        self::assertSame(['unread' => 2], $this->data($this->request('GET', '/api/v1/notifications/unread-count')));
        $items = $this->data($this->request('GET', '/api/v1/notifications?unread=1'));
        self::assertCount(2, $items);
        self::assertIsArray($items[0]);
        $notificationId = $items[0]['id'];
        self::assertIsInt($notificationId);

        // Otra persona no puede marcarla.
        $this->as($this->otherUser);
        $this->assertError($this->request('POST', "/api/v1/notifications/{$notificationId}/read", []), 404, 'not_found');

        $this->as($this->user);
        self::assertSame(['unread' => 1], $this->data($this->request('POST', "/api/v1/notifications/{$notificationId}/read", [])));
        self::assertCount(1, $this->data($this->request('GET', '/api/v1/notifications?unread=1')));
        self::assertCount(2, $this->data($this->request('GET', '/api/v1/notifications')));

        self::assertSame(['unread' => 0], $this->data($this->request('POST', '/api/v1/notifications/read-all', [])));
        self::assertSame(0, $this->unreadOf($this->user));
    }

    #[Test]
    public function las_notificaciones_requieren_sesion_y_token_csrf(): void
    {
        $this->assertError($this->request('GET', '/api/v1/notifications'), 401, 'unauthenticated');

        $this->as($this->user);
        $this->forgetCsrfToken();
        $this->assertError($this->request('POST', '/api/v1/notifications/read-all', []), 403, 'csrf_token_invalid');
    }

    private function assignedTicket(): int
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        $this->patchTicket($id, ['assigneeId' => $this->technician]);

        return $id;
    }

    private function unreadOf(int $userId): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
        $statement->execute([$userId]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @return list<array{to: string, subject: string, body: string}>
     */
    private function mailsTo(int $userId): array
    {
        $email = $this->emailOf($userId);

        return array_values(array_filter($this->mailer->sent, static fn(array $mail): bool => $mail['to'] === $email));
    }
}
