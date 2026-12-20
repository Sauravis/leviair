<?php

declare(strict_types=1);

namespace Leviair\Assets\Repository;

use Leviair\Assets\Domain\Catalog;
use Leviair\Shared\Database\Rows;
use PDO;

/**
 * Categorías de activos y ubicaciones (misma estructura). La tabla sale de una
 * lista cerrada (Catalog), nunca de la petición.
 *
 * @phpstan-type CatalogItem array{id: int, name: string, description: string|null, isActive: bool, assetCount: int}
 */
final readonly class CatalogRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * @return list<CatalogItem>
     */
    public function all(Catalog $catalog, bool $activeOnly = false): array
    {
        $rows = $this->pdo->query(sprintf(
            'SELECT c.id, c.name, c.description, c.is_active, (SELECT COUNT(*) FROM assets a WHERE a.%s = c.id) AS asset_count
             FROM %s c%s ORDER BY c.name',
            $catalog->assetColumn(),
            $catalog->table(),
            $activeOnly ? ' WHERE c.is_active = 1' : '',
        ));

        return array_values(array_map(self::hydrate(...), $rows === false ? [] : $rows->fetchAll()));
    }

    /**
     * @return CatalogItem|null
     */
    public function find(Catalog $catalog, int $id): ?array
    {
        $statement = $this->pdo->prepare(sprintf(
            'SELECT c.id, c.name, c.description, c.is_active, (SELECT COUNT(*) FROM assets a WHERE a.%s = c.id) AS asset_count
             FROM %s c WHERE c.id = ?',
            $catalog->assetColumn(),
            $catalog->table(),
        ));
        $statement->execute([$id]);
        $row = $statement->fetch();

        return is_array($row) ? self::hydrate($row) : null;
    }

    public function nameExists(Catalog $catalog, string $name, ?int $exceptId = null): bool
    {
        $statement = $this->pdo->prepare(sprintf('SELECT 1 FROM %s WHERE name = ? AND id <> ?', $catalog->table()));
        $statement->execute([$name, $exceptId ?? 0]);

        return $statement->fetchColumn() !== false;
    }

    public function insert(Catalog $catalog, string $name, ?string $description, bool $isActive, string $now): int
    {
        $this->pdo->prepare(sprintf('INSERT INTO %s (name, description, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?)', $catalog->table()))
            ->execute([$name, $description, $isActive ? 1 : 0, $now, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(Catalog $catalog, int $id, string $name, ?string $description, bool $isActive, string $now): void
    {
        $this->pdo->prepare(sprintf('UPDATE %s SET name = ?, description = ?, is_active = ?, updated_at = ? WHERE id = ?', $catalog->table()))
            ->execute([$name, $description, $isActive ? 1 : 0, $now, $id]);
    }

    public function delete(Catalog $catalog, int $id): void
    {
        $this->pdo->prepare(sprintf('DELETE FROM %s WHERE id = ?', $catalog->table()))->execute([$id]);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return CatalogItem
     */
    private static function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'description' => Rows::nullableString($row['description']),
            'isActive' => (bool) $row['is_active'],
            'assetCount' => (int) $row['asset_count'],
        ];
    }
}
