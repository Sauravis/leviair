<?php

declare(strict_types=1);

namespace Leviair\Tickets\Repository;

use PDO;

/**
 * Consultas de personas y grupos que necesita el módulo de tickets: grupos del
 * actor, posibles responsables y posibles solicitantes. Solo cuentas activas.
 */
final readonly class TicketPeopleRepository
{
    /** Roles que pueden ser responsables de un ticket (personal de soporte). */
    private const string STAFF_ROLES = "('technician', 'supervisor', 'admin')";

    public function __construct(private PDO $pdo) {}

    /**
     * @return list<int>
     */
    public function groupIdsOf(int $userId): array
    {
        $statement = $this->pdo->prepare('SELECT support_group_id FROM support_group_user WHERE user_id = ? ORDER BY support_group_id');
        $statement->execute([$userId]);

        return array_values(array_map(intval(...), $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * Personal de soporte activo; si se indica un grupo, solo sus miembros.
     *
     * @return list<array{id: int, name: string}>
     */
    public function assignees(?int $groupId): array
    {
        $sql = 'SELECT u.id, u.name FROM users u JOIN roles r ON r.id = u.role_id
                WHERE u.is_active = 1 AND r.code IN ' . self::STAFF_ROLES;
        $params = [];

        if ($groupId !== null) {
            $sql .= ' AND EXISTS (SELECT 1 FROM support_group_user sgu WHERE sgu.user_id = u.id AND sgu.support_group_id = ?)';
            $params[] = $groupId;
        }

        $statement = $this->pdo->prepare($sql . ' ORDER BY u.name, u.id');
        $statement->execute($params);

        return array_values(array_map(
            static fn(array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
            $statement->fetchAll(),
        ));
    }

    /**
     * Asignación automática: si el grupo la tiene activada, el miembro activo con menos
     * tickets abiertos asignados (a igualdad, el de id menor).
     *
     * Bloquea la fila del grupo hasta el final de la transacción: dos tickets que llegan
     * a la vez al mismo grupo se reparten uno detrás de otro con la carga ya actualizada.
     */
    public function autoAssignee(int $groupId): ?int
    {
        $group = $this->pdo->prepare('SELECT auto_assign FROM support_groups WHERE id = ? FOR UPDATE');
        $group->execute([$groupId]);
        if ((int) $group->fetchColumn() !== 1) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT u.id FROM users u
             JOIN roles r ON r.id = u.role_id
             JOIN support_group_user sgu ON sgu.user_id = u.id AND sgu.support_group_id = ?
             WHERE u.is_active = 1 AND r.code IN ' . self::STAFF_ROLES . "
             ORDER BY (SELECT COUNT(*) FROM tickets t WHERE t.assignee_id = u.id AND t.status NOT IN ('resolved', 'closed')), u.id
             LIMIT 1",
        );
        $statement->execute([$groupId]);
        $id = $statement->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    public function isAssignable(int $userId, ?int $groupId): bool
    {
        foreach ($this->assignees($groupId) as $assignee) {
            if ($assignee['id'] === $userId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cuentas activas que coinciden con la búsqueda (para abrir un ticket en nombre de alguien).
     *
     * @return list<array{id: int, name: string, email: string}>
     */
    public function requesters(string $search, int $limit = 20): array
    {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $statement = $this->pdo->prepare(
            'SELECT id, name, email FROM users WHERE is_active = 1 AND (name LIKE ? OR email LIKE ?) ORDER BY name, id LIMIT ?',
        );
        $statement->bindValue(1, $like);
        $statement->bindValue(2, $like);
        $statement->bindValue(3, $limit, PDO::PARAM_INT);
        $statement->execute();

        return array_values(array_map(
            static fn(array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'email' => (string) $row['email']],
            $statement->fetchAll(),
        ));
    }

    public function isActiveUser(int $userId): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM users WHERE id = ? AND is_active = 1');
        $statement->execute([$userId]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function groups(): array
    {
        $rows = $this->pdo->query('SELECT id, name FROM support_groups ORDER BY name');

        return array_values(array_map(
            static fn(array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
            $rows === false ? [] : $rows->fetchAll(),
        ));
    }

    public function groupExists(int $groupId): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM support_groups WHERE id = ?');
        $statement->execute([$groupId]);

        return $statement->fetchColumn() !== false;
    }

    public function userName(?int $id): ?string
    {
        return $id === null ? null : $this->name('SELECT name FROM users WHERE id = ?', $id);
    }

    public function groupName(?int $id): ?string
    {
        return $id === null ? null : $this->name('SELECT name FROM support_groups WHERE id = ?', $id);
    }

    public function categoryName(int $id): ?string
    {
        return $this->name('SELECT name FROM ticket_categories WHERE id = ?', $id);
    }

    private function name(string $sql, int $id): ?string
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute([$id]);
        $name = $statement->fetchColumn();

        return is_string($name) ? $name : null;
    }
}
