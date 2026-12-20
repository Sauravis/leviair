<?php

declare(strict_types=1);

namespace Leviair\Users\Repository;

use PDO;

final readonly class DepartmentRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * @return list<array{id: int, name: string, userCount: int}>
     */
    public function all(): array
    {
        $rows = $this->pdo->query(
            'SELECT d.id, d.name, COUNT(u.id) AS user_count
             FROM departments d LEFT JOIN users u ON u.department_id = d.id
             GROUP BY d.id, d.name ORDER BY d.name',
        );

        return array_values(array_map(
            static fn(array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'userCount' => (int) $row['user_count']],
            $rows === false ? [] : $rows->fetchAll(),
        ));
    }

    /**
     * @return array{id: int, name: string, userCount: int}|null
     */
    public function find(int $id): ?array
    {
        foreach ($this->all() as $department) {
            if ($department['id'] === $id) {
                return $department;
            }
        }

        return null;
    }

    public function exists(int $id): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM departments WHERE id = ?');
        $statement->execute([$id]);

        return $statement->fetchColumn() !== false;
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM departments WHERE name = ? AND id <> ?');
        $statement->execute([$name, $exceptId ?? 0]);

        return $statement->fetchColumn() !== false;
    }

    public function insert(string $name, string $now): int
    {
        $this->pdo->prepare('INSERT INTO departments (name, created_at, updated_at) VALUES (?, ?, ?)')->execute([$name, $now, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    public function rename(int $id, string $name, string $now): void
    {
        $this->pdo->prepare('UPDATE departments SET name = ?, updated_at = ? WHERE id = ?')->execute([$name, $now, $id]);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM departments WHERE id = ?')->execute([$id]);
    }
}
