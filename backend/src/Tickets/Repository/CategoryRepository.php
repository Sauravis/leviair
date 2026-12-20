<?php

declare(strict_types=1);

namespace Leviair\Tickets\Repository;

use Leviair\Shared\Database\Rows;
use PDO;

/**
 * @phpstan-type CategoryView array{id: int, name: string, description: string|null, defaultGroup: array{id: int, name: string}|null, isActive: bool, ticketCount: int}
 */
final readonly class CategoryRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * @return list<CategoryView>
     */
    public function all(bool $activeOnly = false): array
    {
        $rows = $this->pdo->query(
            'SELECT c.id, c.name, c.description, c.is_active, c.default_group_id, g.name AS group_name,
                    (SELECT COUNT(*) FROM tickets t WHERE t.category_id = c.id) AS ticket_count
             FROM ticket_categories c LEFT JOIN support_groups g ON g.id = c.default_group_id'
            . ($activeOnly ? ' WHERE c.is_active = 1' : '')
            . ' ORDER BY c.name',
        );

        return array_values(array_map(self::hydrate(...), $rows === false ? [] : $rows->fetchAll()));
    }

    /**
     * @return CategoryView|null
     */
    public function find(int $id): ?array
    {
        foreach ($this->all() as $category) {
            if ($category['id'] === $id) {
                return $category;
            }
        }

        return null;
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM ticket_categories WHERE name = ? AND id <> ?');
        $statement->execute([$name, $exceptId ?? 0]);

        return $statement->fetchColumn() !== false;
    }

    public function insert(string $name, ?string $description, ?int $defaultGroupId, bool $isActive, string $now): int
    {
        $this->pdo->prepare(
            'INSERT INTO ticket_categories (name, description, default_group_id, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)',
        )->execute([$name, $description, $defaultGroupId, $isActive ? 1 : 0, $now, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $name, ?string $description, ?int $defaultGroupId, bool $isActive, string $now): void
    {
        $this->pdo->prepare(
            'UPDATE ticket_categories SET name = ?, description = ?, default_group_id = ?, is_active = ?, updated_at = ? WHERE id = ?',
        )->execute([$name, $description, $defaultGroupId, $isActive ? 1 : 0, $now, $id]);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM ticket_categories WHERE id = ?')->execute([$id]);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return CategoryView
     */
    private static function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'description' => Rows::nullableString($row['description']),
            'defaultGroup' => Rows::reference($row['default_group_id'], $row['group_name']),
            'isActive' => (bool) $row['is_active'],
            'ticketCount' => (int) $row['ticket_count'],
        ];
    }
}
