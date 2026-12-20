<?php

declare(strict_types=1);

namespace Leviair\Assets\Repository;

use Leviair\Assets\Domain\Asset;
use Leviair\Assets\Domain\AssetStatus;
use Leviair\Assets\Domain\AssetType;
use Leviair\Shared\Database\Rows;
use Leviair\Shared\Http\Pagination;
use PDO;

/**
 * Activos, sus asignaciones, su línea de tiempo y su vínculo con tickets.
 *
 * @phpstan-type AssetFilters array{search?: string|null, status?: string|null, type?: string|null, categoryId?: int|null, locationId?: int|null, assigneeId?: int|null, sort?: string|null}
 * @phpstan-type AssetFields array{code: string, serial_number: string|null, type: string, category_id: int, manufacturer: string, model: string, description: string|null, location_id: int|null, purchase_date: string|null, supplier: string|null, cost: string|null, warranty_end: string|null, notes: string|null}
 */
final readonly class AssetRepository
{
    /** Columnas modificables con update(). */
    private const array UPDATABLE = [
        'code', 'serial_number', 'type', 'category_id', 'manufacturer', 'model', 'description', 'status', 'location_id', 'assignee_id',
        'purchase_date', 'supplier', 'cost', 'warranty_end', 'notes', 'retired_at', 'updated_at',
    ];

    /** Orden permitido (lista blanca). */
    private const array SORTS = [
        'code' => 'a.code ASC',
        'updated' => 'a.updated_at DESC, a.id DESC',
        // Primero las garantías que vencen antes (los activos sin fecha, al final).
        'warranty' => 'a.warranty_end IS NULL, a.warranty_end ASC, a.code ASC',
    ];

    private const string VIEW_SELECT = <<<'SQL'
        SELECT a.id, a.code, a.serial_number, a.type, a.manufacturer, a.model, a.status, a.warranty_end, a.updated_at,
               a.category_id, c.name AS category_name,
               a.location_id, l.name AS location_name,
               a.assignee_id, u.name AS assignee_name
        FROM assets a
        JOIN asset_categories c ON c.id = a.category_id
        LEFT JOIN locations l ON l.id = a.location_id
        LEFT JOIN users u ON u.id = a.assignee_id
        SQL;

    public function __construct(private PDO $pdo) {}

    /**
     * @param AssetFields $fields
     */
    public function insert(array $fields, int $createdBy, string $now): int
    {
        $this->pdo->prepare(
            'INSERT INTO assets (code, serial_number, type, category_id, manufacturer, model, description, status, location_id,
                                 purchase_date, supplier, cost, warranty_end, notes, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $fields['code'], $fields['serial_number'], $fields['type'], $fields['category_id'], $fields['manufacturer'], $fields['model'],
            $fields['description'], AssetStatus::Available->value, $fields['location_id'], $fields['purchase_date'], $fields['supplier'],
            $fields['cost'], $fields['warranty_end'], $fields['notes'], $createdBy, $now, $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, scalar|null> $fields columna => valor (solo columnas de UPDATABLE)
     */
    public function update(int $id, array $fields): void
    {
        $fields = array_intersect_key($fields, array_flip(self::UPDATABLE));
        if ($fields === []) {
            return;
        }

        $assignments = implode(', ', array_map(static fn(string $column): string => "{$column} = ?", array_keys($fields)));
        $this->pdo->prepare("UPDATE assets SET {$assignments} WHERE id = ?")->execute([...array_values($fields), $id]);
    }

    public function find(int $id): ?Asset
    {
        return $this->fetchAsset($id, false);
    }

    /**
     * Lee el activo bloqueando su fila hasta el final de la transacción: dos
     * asignaciones o cambios de estado simultáneos se aplican uno detrás de otro,
     * y el segundo ve ya el resultado del primero.
     */
    public function lock(int $id): ?Asset
    {
        return $this->fetchAsset($id, true);
    }

    public function codeExists(string $code, ?int $exceptId = null): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM assets WHERE code = ? AND id <> ?');
        $statement->execute([$code, $exceptId ?? 0]);

        return $statement->fetchColumn() !== false;
    }

    public function serialExists(string $serialNumber, ?int $exceptId = null): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM assets WHERE serial_number = ? AND id <> ?');
        $statement->execute([$serialNumber, $exceptId ?? 0]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * @param AssetFilters $filters
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function search(array $filters, Pagination $pagination): array
    {
        [$whereSql, $params] = self::where($filters);
        $order = self::SORTS[$filters['sort'] ?? 'code'] ?? self::SORTS['code'];

        $statement = $this->pdo->prepare(self::VIEW_SELECT . $whereSql . " ORDER BY {$order}, a.id LIMIT ? OFFSET ?");
        foreach ([...$params, $pagination->perPage, $pagination->offset()] as $index => $value) {
            $statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();

        $count = $this->pdo->prepare('SELECT COUNT(*) FROM assets a' . $whereSql);
        $count->execute($params);

        return [
            'items' => array_values(array_map(self::summary(...), $statement->fetchAll())),
            'total' => (int) $count->fetchColumn(),
        ];
    }

    /**
     * Ficha completa (para quien consulta el inventario).
     *
     * @return array<string, mixed>|null
     */
    public function detail(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            str_replace(
                'SELECT a.id,',
                'SELECT a.id, a.description, a.purchase_date, a.supplier, a.cost, a.notes, a.created_at, a.retired_at, a.created_by, cb.name AS creator_name,
                        (SELECT s.assigned_at FROM asset_assignments s WHERE s.asset_id = a.id AND s.returned_at IS NULL ORDER BY s.id DESC LIMIT 1) AS assigned_at,',
                self::VIEW_SELECT,
            ) . ' JOIN users cb ON cb.id = a.created_by WHERE a.id = ?',
        );
        $statement->execute([$id]);
        $row = $statement->fetch();

        if (!is_array($row)) {
            return null;
        }

        return self::summary($row) + [
            'description' => Rows::nullableString($row['description']),
            'purchaseDate' => Rows::nullableString($row['purchase_date']),
            'supplier' => Rows::nullableString($row['supplier']),
            'cost' => $row['cost'] === null ? null : (float) $row['cost'],
            'notes' => Rows::nullableString($row['notes']),
            'assignedAt' => Rows::isoDate($row['assigned_at']),
            'createdBy' => ['id' => (int) $row['created_by'], 'name' => (string) $row['creator_name']],
            'createdAt' => Rows::isoDate($row['created_at']),
            'retiredAt' => Rows::isoDate($row['retired_at']),
        ];
    }

    /**
     * Equipos asignados ahora a una persona, sin datos internos (coste, proveedor ni observaciones).
     *
     * @return list<array<string, mixed>>
     */
    public function assignedTo(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT a.id, a.code, a.serial_number, a.type, a.manufacturer, a.model, a.status, a.warranty_end,
                    c.name AS category_name, a.location_id, l.name AS location_name, s.assigned_at
             FROM assets a
             JOIN asset_categories c ON c.id = a.category_id
             LEFT JOIN locations l ON l.id = a.location_id
             LEFT JOIN asset_assignments s ON s.asset_id = a.id AND s.returned_at IS NULL
             WHERE a.assignee_id = ? ORDER BY a.code',
        );
        $statement->execute([$userId]);

        return array_values(array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'code' => (string) $row['code'],
            'serialNumber' => Rows::nullableString($row['serial_number']),
            'type' => (string) $row['type'],
            'category' => (string) $row['category_name'],
            'manufacturer' => (string) $row['manufacturer'],
            'model' => (string) $row['model'],
            'status' => (string) $row['status'],
            'location' => Rows::reference($row['location_id'], $row['location_name']),
            'warrantyEnd' => Rows::nullableString($row['warranty_end']),
            'assignedAt' => Rows::isoDate($row['assigned_at']),
        ], $statement->fetchAll()));
    }

    /** ¿Está asignado ahora a esta persona? */
    public function isAssignedTo(int $assetId, int $userId): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM assets WHERE id = ? AND assignee_id = ?');
        $statement->execute([$assetId, $userId]);

        return $statement->fetchColumn() !== false;
    }

    public function openAssignment(int $assetId, int $userId, int $assignedBy, ?string $notes, string $now): void
    {
        $this->pdo->prepare('INSERT INTO asset_assignments (asset_id, user_id, assigned_by, assigned_at, assign_notes) VALUES (?, ?, ?, ?, ?)')
            ->execute([$assetId, $userId, $assignedBy, $now, $notes]);
    }

    public function closeAssignment(int $assetId, int $returnedBy, ?string $notes, string $now): void
    {
        $this->pdo->prepare('UPDATE asset_assignments SET returned_by = ?, returned_at = ?, return_notes = ? WHERE asset_id = ? AND returned_at IS NULL')
            ->execute([$returnedBy, $now, $notes, $assetId]);
    }

    /**
     * Historial de asignaciones, de la más reciente a la más antigua.
     *
     * @return list<array<string, mixed>>
     */
    public function assignments(int $assetId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT s.id, s.user_id, u.name AS user_name, s.assigned_by, ab.name AS assigned_by_name, s.assigned_at, s.assign_notes,
                    s.returned_by, rb.name AS returned_by_name, s.returned_at, s.return_notes
             FROM asset_assignments s
             JOIN users u ON u.id = s.user_id
             JOIN users ab ON ab.id = s.assigned_by
             LEFT JOIN users rb ON rb.id = s.returned_by
             WHERE s.asset_id = ? ORDER BY s.id DESC',
        );
        $statement->execute([$assetId]);

        return array_values(array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'user' => ['id' => (int) $row['user_id'], 'name' => (string) $row['user_name']],
            'assignedBy' => ['id' => (int) $row['assigned_by'], 'name' => (string) $row['assigned_by_name']],
            'assignedAt' => Rows::isoDate($row['assigned_at']),
            'assignNotes' => Rows::nullableString($row['assign_notes']),
            'returnedBy' => Rows::reference($row['returned_by'], $row['returned_by_name']),
            'returnedAt' => Rows::isoDate($row['returned_at']),
            'returnNotes' => Rows::nullableString($row['return_notes']),
        ], $statement->fetchAll()));
    }

    public function addHistory(int $assetId, ?int $userId, string $field, ?string $oldValue, ?string $newValue, string $now): void
    {
        $this->pdo->prepare('INSERT INTO asset_history (asset_id, user_id, field, old_value, new_value, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$assetId, $userId, $field, self::clip($oldValue), self::clip($newValue), $now]);
    }

    /**
     * Línea de tiempo del activo, de lo más reciente a lo más antiguo.
     *
     * @return list<array<string, mixed>>
     */
    public function history(int $assetId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT h.id, h.field, h.old_value, h.new_value, h.created_at, h.user_id, u.name AS user_name
             FROM asset_history h LEFT JOIN users u ON u.id = h.user_id
             WHERE h.asset_id = ? ORDER BY h.id DESC',
        );
        $statement->execute([$assetId]);

        return array_values(array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'author' => Rows::reference($row['user_id'], $row['user_name']),
            'field' => (string) $row['field'],
            'oldValue' => Rows::nullableString($row['old_value']),
            'newValue' => Rows::nullableString($row['new_value']),
            'createdAt' => Rows::isoDate($row['created_at']),
        ], $statement->fetchAll()));
    }

    public function isLinked(int $ticketId, int $assetId): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM ticket_assets WHERE ticket_id = ? AND asset_id = ?');
        $statement->execute([$ticketId, $assetId]);

        return $statement->fetchColumn() !== false;
    }

    public function link(int $ticketId, int $assetId, int $linkedBy, string $now): void
    {
        $this->pdo->prepare('INSERT INTO ticket_assets (ticket_id, asset_id, linked_by, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$ticketId, $assetId, $linkedBy, $now]);
    }

    public function unlink(int $ticketId, int $assetId): void
    {
        $this->pdo->prepare('DELETE FROM ticket_assets WHERE ticket_id = ? AND asset_id = ?')->execute([$ticketId, $assetId]);
    }

    public function countLinked(int $ticketId): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM ticket_assets WHERE ticket_id = ?');
        $statement->execute([$ticketId]);

        return (int) $statement->fetchColumn();
    }

    /**
     * Activos vinculados a un ticket. Sin $full (el solicitante), solo los datos
     * que identifican el equipo: ni su estado ni a quién está asignado.
     *
     * @return list<array<string, mixed>>
     */
    public function forTicket(int $ticketId, bool $full): array
    {
        $statement = $this->pdo->prepare(
            'SELECT a.id, a.code, a.type, a.manufacturer, a.model, a.status, a.assignee_id, u.name AS assignee_name
             FROM ticket_assets ta JOIN assets a ON a.id = ta.asset_id LEFT JOIN users u ON u.id = a.assignee_id
             WHERE ta.ticket_id = ? ORDER BY a.code',
        );
        $statement->execute([$ticketId]);

        return array_values(array_map(static function (array $row) use ($full): array {
            $view = [
                'id' => (int) $row['id'],
                'code' => (string) $row['code'],
                'type' => (string) $row['type'],
                'manufacturer' => (string) $row['manufacturer'],
                'model' => (string) $row['model'],
            ];

            return $full ? $view + ['status' => (string) $row['status'], 'assignee' => Rows::reference($row['assignee_id'], $row['assignee_name'])] : $view;
        }, $statement->fetchAll()));
    }

    /**
     * @param AssetFilters $filters
     *
     * @return array{string, list<int|string>}
     */
    private static function where(array $filters): array
    {
        $where = [];
        $params = [];

        $search = $filters['search'] ?? null;
        if ($search !== null) {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $where[] = '(a.code LIKE ? OR a.serial_number LIKE ? OR a.manufacturer LIKE ? OR a.model LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }

        $status = $filters['status'] ?? null;
        if ($status === 'in_service') {
            $where[] = 'a.status <> ?';
            $params[] = AssetStatus::Retired->value;
        } elseif ($status !== null) {
            $where[] = 'a.status = ?';
            $params[] = $status;
        }

        foreach (['type' => 'a.type', 'categoryId' => 'a.category_id', 'locationId' => 'a.location_id', 'assigneeId' => 'a.assignee_id'] as $filter => $column) {
            if (($filters[$filter] ?? null) !== null) {
                $where[] = "{$column} = ?";
                $params[] = $filters[$filter];
            }
        }

        return [$where !== [] ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    private function fetchAsset(int $id, bool $forUpdate): ?Asset
    {
        $statement = $this->pdo->prepare(
            'SELECT id, code, serial_number, type, category_id, manufacturer, model, description, status, location_id, assignee_id,
                    purchase_date, supplier, cost, warranty_end, notes
             FROM assets WHERE id = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
        );
        $statement->execute([$id]);
        $row = $statement->fetch();

        if (!is_array($row)) {
            return null;
        }

        return new Asset(
            id: (int) $row['id'],
            code: (string) $row['code'],
            serialNumber: Rows::nullableString($row['serial_number']),
            type: AssetType::from((string) $row['type']),
            categoryId: (int) $row['category_id'],
            manufacturer: (string) $row['manufacturer'],
            model: (string) $row['model'],
            description: Rows::nullableString($row['description']),
            status: AssetStatus::from((string) $row['status']),
            locationId: Rows::nullableInt($row['location_id']),
            assigneeId: Rows::nullableInt($row['assignee_id']),
            purchaseDate: Rows::nullableString($row['purchase_date']),
            supplier: Rows::nullableString($row['supplier']),
            cost: Rows::nullableString($row['cost']),
            warrantyEnd: Rows::nullableString($row['warranty_end']),
            notes: Rows::nullableString($row['notes']),
        );
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function summary(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'code' => (string) $row['code'],
            'serialNumber' => Rows::nullableString($row['serial_number']),
            'type' => (string) $row['type'],
            'category' => ['id' => (int) $row['category_id'], 'name' => (string) $row['category_name']],
            'manufacturer' => (string) $row['manufacturer'],
            'model' => (string) $row['model'],
            'status' => (string) $row['status'],
            'location' => Rows::reference($row['location_id'], $row['location_name']),
            'assignee' => Rows::reference($row['assignee_id'], $row['assignee_name']),
            'warrantyEnd' => Rows::nullableString($row['warranty_end']),
            'updatedAt' => Rows::isoDate($row['updated_at']),
        ];
    }

    private static function clip(?string $value): ?string
    {
        return $value === null ? null : mb_substr($value, 0, 255);
    }
}
