<?php

declare(strict_types=1);

namespace Leviair\Users\Repository;

use PDO;

final readonly class SupportGroupRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * @return list<array{id: int, name: string, description: string|null, autoAssign: bool, memberCount: int}>
     */
    public function all(): array
    {
        $rows = $this->pdo->query(
            'SELECT g.id, g.name, g.description, g.auto_assign, COUNT(sgu.user_id) AS member_count
             FROM support_groups g LEFT JOIN support_group_user sgu ON sgu.support_group_id = g.id
             GROUP BY g.id, g.name, g.description, g.auto_assign ORDER BY g.name',
        );

        return array_values(array_map(
            static fn(array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'description' => is_string($row['description']) ? $row['description'] : null,
                'autoAssign' => (bool) $row['auto_assign'],
                'memberCount' => (int) $row['member_count'],
            ],
            $rows === false ? [] : $rows->fetchAll(),
        ));
    }

    /**
     * @return array{id: int, name: string, description: string|null, autoAssign: bool, memberCount: int}|null
     */
    public function find(int $id): ?array
    {
        foreach ($this->all() as $group) {
            if ($group['id'] === $id) {
                return $group;
            }
        }

        return null;
    }

    /**
     * @param list<int> $ids
     */
    public function allExist(array $ids): bool
    {
        if ($ids === []) {
            return true;
        }

        $statement = $this->pdo->prepare(
            sprintf('SELECT COUNT(*) FROM support_groups WHERE id IN (%s)', implode(',', array_fill(0, count($ids), '?'))),
        );
        $statement->execute($ids);

        return (int) $statement->fetchColumn() === count($ids);
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM support_groups WHERE name = ? AND id <> ?');
        $statement->execute([$name, $exceptId ?? 0]);

        return $statement->fetchColumn() !== false;
    }

    public function insert(string $name, ?string $description, bool $autoAssign, string $now): int
    {
        $this->pdo->prepare('INSERT INTO support_groups (name, description, auto_assign, created_at, updated_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$name, $description, $autoAssign ? 1 : 0, $now, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $name, ?string $description, bool $autoAssign, string $now): void
    {
        $this->pdo->prepare('UPDATE support_groups SET name = ?, description = ?, auto_assign = ?, updated_at = ? WHERE id = ?')
            ->execute([$name, $description, $autoAssign ? 1 : 0, $now, $id]);
    }

    public function hasTickets(int $id): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM tickets WHERE group_id = ? LIMIT 1');
        $statement->execute([$id]);

        return $statement->fetchColumn() !== false;
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM support_groups WHERE id = ?')->execute([$id]);
    }
}
