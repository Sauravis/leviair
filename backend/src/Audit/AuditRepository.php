<?php

declare(strict_types=1);

namespace Leviair\Audit;

use Leviair\Shared\Database\Rows;
use Leviair\Shared\Http\Pagination;
use PDO;

/**
 * Lectura del registro de auditoría. No hay métodos para modificar ni borrar:
 * la escritura es de AuditLogger y la purga, de AuditRetention.
 *
 * @phpstan-type AuditFilters array{
 *     module?: string|null,
 *     action?: string|null,
 *     entityType?: string|null,
 *     entityId?: int|null,
 *     actorId?: int|null,
 *     actorType?: string|null,
 *     ip?: string|null,
 *     from?: string|null,
 *     to?: string|null,
 * }
 * @phpstan-type AuditRow array{
 *     id: int,
 *     createdAt: string|null,
 *     action: string,
 *     storedAction: string,
 *     actorType: string,
 *     actor: array{id: int, name: string}|null,
 *     entityType: string|null,
 *     entityId: int|null,
 *     ip: string|null,
 *     userAgent: string|null,
 *     oldValues: mixed,
 *     newValues: mixed,
 * }
 */
final readonly class AuditRepository
{
    private const string SELECT = 'SELECT a.id, a.user_id, a.actor_type, a.action, a.entity_type, a.entity_id, a.old_values, a.new_values,
                a.ip, a.user_agent, a.created_at, u.name AS actor_name
         FROM audit_logs a
         LEFT JOIN users u ON u.id = a.user_id';

    public function __construct(private PDO $pdo) {}

    /**
     * @param AuditFilters $filters
     *
     * @return array{items: list<AuditRow>, total: int}
     */
    public function search(array $filters, Pagination $pagination): array
    {
        [$where, $params] = self::where($filters);
        $clause = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $count = $this->pdo->prepare('SELECT COUNT(*) FROM audit_logs a' . $clause);
        $count->execute($params);

        $statement = $this->pdo->prepare(sprintf(
            '%s%s ORDER BY a.created_at DESC, a.id DESC LIMIT %d OFFSET %d',
            self::SELECT,
            $clause,
            $pagination->perPage,
            $pagination->offset(),
        ));
        $statement->execute($params);

        return [
            'items' => array_values(array_map(self::row(...), $statement->fetchAll())),
            'total' => (int) $count->fetchColumn(),
        ];
    }

    /**
     * @return AuditRow|null
     */
    public function find(int $id): ?array
    {
        $statement = $this->pdo->prepare(self::SELECT . ' WHERE a.id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return is_array($row) ? self::row($row) : null;
    }

    /**
     * Nombres visibles de las entidades citadas, por tipo: [tipo => [id => etiqueta]].
     * Las que ya no existen (borradas) no aparecen.
     *
     * @param array<string, list<int>> $idsByType
     *
     * @return array<string, array<int, string>>
     */
    public function labels(array $idsByType): array
    {
        $sources = [
            'user' => 'SELECT id, name AS label FROM users',
            'department' => 'SELECT id, name AS label FROM departments',
            'support_group' => 'SELECT id, name AS label FROM support_groups',
            'ticket' => 'SELECT id, type AS label FROM tickets',
            'ticket_category' => 'SELECT id, name AS label FROM ticket_categories',
            'sla_policy' => 'SELECT id, CONCAT(code, \' · \', name) AS label FROM priorities',
            'asset' => 'SELECT id, code AS label FROM assets',
            'asset_category' => 'SELECT id, name AS label FROM asset_categories',
            'location' => 'SELECT id, name AS label FROM locations',
        ];

        $labels = [];
        foreach ($idsByType as $type => $ids) {
            if (!isset($sources[$type]) || $ids === []) {
                continue;
            }
            $ids = array_values(array_unique($ids));
            $statement = $this->pdo->prepare(sprintf('%s WHERE id IN (%s)', $sources[$type], implode(', ', array_fill(0, count($ids), '?'))));
            $statement->execute($ids);
            foreach ($statement->fetchAll() as $row) {
                $labels[$type][(int) $row['id']] = (string) $row['label'];
            }
        }

        return $labels;
    }

    /**
     * Filtros ya validados (AuditService). Las acciones y tipos de entidad se buscan
     * también por sus códigos de versiones anteriores.
     *
     * @param AuditFilters $filters
     *
     * @return array{0: list<string>, 1: list<int|string>}
     */
    private static function where(array $filters): array
    {
        $where = [];
        $params = [];
        $in = static function (string $column, array $values) use (&$where, &$params): void {
            $where[] = sprintf('%s IN (%s)', $column, implode(', ', array_fill(0, count($values), '?')));
            array_push($params, ...$values);
        };

        if (($filters['module'] ?? null) !== null) {
            $in('a.action', AuditCatalog::storedCodesOfModule($filters['module']));
        }
        if (($filters['action'] ?? null) !== null) {
            $in('a.action', AuditCatalog::storedCodes($filters['action']));
        }
        if (($filters['entityType'] ?? null) !== null) {
            $in('a.entity_type', AuditCatalog::storedEntityTypes($filters['entityType']));
        }
        if (($filters['entityId'] ?? null) !== null) {
            $where[] = 'a.entity_id = ?';
            $params[] = $filters['entityId'];
        }
        if (($filters['actorId'] ?? null) !== null) {
            $where[] = 'a.user_id = ?';
            $params[] = $filters['actorId'];
        }
        if (($filters['actorType'] ?? null) !== null) {
            // Entradas anteriores a la fase 5: sin tipo guardado, sin autor = sistema.
            $where[] = "COALESCE(a.actor_type, IF(a.user_id IS NULL, 'system', 'user')) = ?";
            $params[] = $filters['actorType'];
        }
        if (($filters['ip'] ?? null) !== null) {
            $where[] = 'a.ip = ?';
            $params[] = $filters['ip'];
        }
        if (($filters['from'] ?? null) !== null) {
            $where[] = 'a.created_at >= ?';
            $params[] = $filters['from'] . ' 00:00:00';
        }
        if (($filters['to'] ?? null) !== null) {
            $where[] = 'a.created_at < DATE_ADD(?, INTERVAL 1 DAY)';
            $params[] = $filters['to'];
        }

        return [$where, $params];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return AuditRow
     */
    private static function row(array $row): array
    {
        $userId = $row['user_id'] === null ? null : (int) $row['user_id'];

        return [
            'id' => (int) $row['id'],
            'createdAt' => Rows::isoDate($row['created_at']),
            'action' => AuditCatalog::canonical((string) $row['action']),
            'storedAction' => (string) $row['action'],
            'actorType' => ActorType::resolve(Rows::nullableString($row['actor_type']), $userId)->value,
            'actor' => $userId === null ? null : ['id' => $userId, 'name' => (string) $row['actor_name']],
            'entityType' => AuditCatalog::canonicalEntityType(Rows::nullableString($row['entity_type'])),
            'entityId' => $row['entity_id'] === null ? null : (int) $row['entity_id'],
            'ip' => Rows::nullableString($row['ip']),
            'userAgent' => Rows::nullableString($row['user_agent']),
            'oldValues' => self::json($row['old_values']),
            'newValues' => self::json($row['new_values']),
        ];
    }

    private static function json(mixed $value): mixed
    {
        return is_string($value) ? json_decode($value, true, 32, JSON_THROW_ON_ERROR) : null;
    }
}
