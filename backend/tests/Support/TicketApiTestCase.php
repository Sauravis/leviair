<?php

declare(strict_types=1);

namespace Leviair\Tests\Support;

use Psr\Http\Message\ResponseInterface;

/**
 * Escenario común de las pruebas de tickets:
 *
 * - Grupo «Soporte N1» con la técnica Teresa; grupo «Soporte N2» con el técnico Nicolás.
 * - Categoría «Hardware» que envía los tickets a N1.
 * - Ulises (usuario), Úrsula (otra usuaria) y Sara (supervisora, sin grupos).
 */
abstract class TicketApiTestCase extends ApiTestCase
{
    protected int $user;
    protected int $otherUser;
    protected int $technician;
    protected int $otherTechnician;
    protected int $supervisor;
    protected int $groupN1;
    protected int $groupN2;
    protected int $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUser('user', ['name' => 'Ulises']);
        $this->otherUser = $this->createUser('user', ['name' => 'Úrsula']);
        $this->technician = $this->createUser('technician', ['name' => 'Teresa']);
        $this->otherTechnician = $this->createUser('technician', ['name' => 'Nicolás']);
        $this->supervisor = $this->createUser('supervisor', ['name' => 'Sara']);
        $this->groupN1 = $this->createGroup('Soporte N1', $this->technician);
        $this->groupN2 = $this->createGroup('Soporte N2', $this->otherTechnician);
        $this->category = $this->createCategory('Hardware', $this->groupN1);
    }

    protected function createCategory(string $name, ?int $defaultGroupId = null, bool $active = true): int
    {
        $this->pdo->prepare('INSERT INTO ticket_categories (name, default_group_id, is_active, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())')
            ->execute([$name . ' ' . bin2hex(random_bytes(3)), $defaultGroupId, $active ? 1 : 0]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Cambia de «navegador» e inicia sesión como el usuario indicado.
     */
    protected function as(int $userId): void
    {
        $this->newBrowser();
        $this->loginAs($this->emailOf($userId));
    }

    /**
     * Abre un ticket con la sesión actual y devuelve su ficha.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<array-key, mixed>
     */
    protected function openTicket(array $overrides = []): array
    {
        $response = $this->request('POST', '/api/v1/tickets', $overrides + [
            'type' => 'incident',
            'title' => 'El portátil no enciende',
            'description' => 'Desde esta mañana la pantalla se queda en negro.',
            'categoryId' => $this->category,
        ]);
        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());

        return $this->data($response);
    }

    /**
     * Abre un ticket como el usuario indicado y devuelve su id.
     *
     * @param array<string, mixed> $overrides
     */
    protected function ticketOpenedBy(int $userId, array $overrides = []): int
    {
        $this->as($userId);
        $id = $this->openTicket($overrides)['id'];
        self::assertIsInt($id);

        return $id;
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function ticket(int $id): array
    {
        $response = $this->request('GET', "/api/v1/tickets/{$id}");
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return $this->data($response);
    }

    /**
     * @param array<string, mixed> $body
     */
    protected function patchTicket(int $id, array $body): ResponseInterface
    {
        return $this->request('PATCH', "/api/v1/tickets/{$id}", $body);
    }

    protected function changeStatus(int $id, string $status, ?string $comment = null): ResponseInterface
    {
        return $this->request('POST', "/api/v1/tickets/{$id}/status", array_filter(['status' => $status, 'comment' => $comment]));
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function history(int $ticketId): array
    {
        $statement = $this->pdo->prepare('SELECT field, old_value, new_value, user_id FROM ticket_history WHERE ticket_id = ? ORDER BY id');
        $statement->execute([$ticketId]);

        /** @var list<array<string, mixed>> */
        return $statement->fetchAll();
    }

    /**
     * @param array<array-key, mixed> $ticket
     *
     * @return list<string>
     */
    protected static function activityKinds(array $ticket): array
    {
        self::assertIsArray($ticket['activity']);

        return array_values(array_map(static function (mixed $entry): string {
            self::assertIsArray($entry);

            return $entry['kind'] === 'comment' ? 'comment:' . (string) $entry['body'] : 'change:' . (string) $entry['field'];
        }, $ticket['activity']));
    }
}
