<?php

declare(strict_types=1);

namespace Leviair\Notifications;

use Leviair\Shared\Database\Rows;
use Leviair\Shared\Http\Pagination;
use PDO;

/**
 * Notificaciones de la aplicación. Cada consulta filtra por usuario: nadie lee ni
 * marca las de otra persona.
 */
final readonly class NotificationRepository
{
    public function __construct(private PDO $pdo) {}

    public function insert(int $userId, ?int $ticketId, string $type, string $title, ?string $body, string $now): int
    {
        $this->pdo->prepare('INSERT INTO notifications (user_id, ticket_id, type, title, body, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$userId, $ticketId, $type, mb_substr($title, 0, 200), $body !== null ? mb_substr($body, 0, 500) : null, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function forUser(int $userId, bool $unreadOnly, Pagination $pagination): array
    {
        $where = 'WHERE user_id = ?' . ($unreadOnly ? ' AND read_at IS NULL' : '');

        $count = $this->pdo->prepare("SELECT COUNT(*) FROM notifications {$where}");
        $count->execute([$userId]);

        $statement = $this->pdo->prepare(
            "SELECT id, ticket_id, type, title, body, read_at, created_at FROM notifications {$where} ORDER BY id DESC LIMIT ? OFFSET ?",
        );
        $statement->bindValue(1, $userId, PDO::PARAM_INT);
        $statement->bindValue(2, $pagination->perPage, PDO::PARAM_INT);
        $statement->bindValue(3, $pagination->offset(), PDO::PARAM_INT);
        $statement->execute();

        return [
            'items' => array_values(array_map(static fn(array $row): array => [
                'id' => (int) $row['id'],
                'ticketId' => Rows::nullableInt($row['ticket_id']),
                'type' => (string) $row['type'],
                'title' => (string) $row['title'],
                'body' => Rows::nullableString($row['body']),
                'readAt' => Rows::isoDate($row['read_at']),
                'createdAt' => Rows::isoDate($row['created_at']),
            ], $statement->fetchAll())),
            'total' => (int) $count->fetchColumn(),
        ];
    }

    public function unreadCount(int $userId): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL');
        $statement->execute([$userId]);

        return (int) $statement->fetchColumn();
    }

    public function exists(int $userId, int $id): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM notifications WHERE id = ? AND user_id = ?');
        $statement->execute([$id, $userId]);

        return $statement->fetchColumn() !== false;
    }

    public function markRead(int $userId, int $id, string $now): void
    {
        $this->pdo->prepare('UPDATE notifications SET read_at = ? WHERE id = ? AND user_id = ? AND read_at IS NULL')->execute([$now, $id, $userId]);
    }

    public function markAllRead(int $userId, string $now): int
    {
        $statement = $this->pdo->prepare('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL');
        $statement->execute([$now, $userId]);

        return $statement->rowCount();
    }

    /**
     * Destinatarios activos entre los indicados, con su correo.
     *
     * @param list<int> $userIds
     *
     * @return list<array{id: int, email: string}>
     */
    public function activeRecipients(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $statement = $this->pdo->prepare(sprintf(
            'SELECT id, email FROM users WHERE is_active = 1 AND id IN (%s) ORDER BY id',
            implode(', ', array_fill(0, count($userIds), '?')),
        ));
        $statement->execute($userIds);

        return array_values(array_map(
            static fn(array $row): array => ['id' => (int) $row['id'], 'email' => (string) $row['email']],
            $statement->fetchAll(),
        ));
    }

    /**
     * Supervisión: usuarios activos con un permiso (para escalar avisos de SLA).
     *
     * @return list<int>
     */
    public function usersWithPermission(string $permission): array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id FROM users u
             JOIN role_permission rp ON rp.role_id = u.role_id
             JOIN permissions p ON p.id = rp.permission_id
             WHERE u.is_active = 1 AND p.code = ? ORDER BY u.id',
        );
        $statement->execute([$permission]);

        return array_values(array_map(intval(...), $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * Miembros activos de un grupo de soporte.
     *
     * @return list<int>
     */
    public function groupMembers(int $groupId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id FROM users u JOIN support_group_user sgu ON sgu.user_id = u.id WHERE sgu.support_group_id = ? AND u.is_active = 1 ORDER BY u.id',
        );
        $statement->execute([$groupId]);

        return array_values(array_map(intval(...), $statement->fetchAll(PDO::FETCH_COLUMN)));
    }
}
