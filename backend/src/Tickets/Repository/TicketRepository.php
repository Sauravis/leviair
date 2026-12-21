<?php

declare(strict_types=1);

namespace Leviair\Tickets\Repository;

use DateTimeImmutable;
use DateTimeZone;
use Leviair\Shared\Database\Rows;
use Leviair\Shared\Http\Pagination;
use Leviair\Sla\Domain\Level;
use Leviair\Sla\Domain\SlaClock;
use Leviair\Sla\Domain\SlaTarget;
use Leviair\Tickets\Domain\Ticket;
use Leviair\Tickets\Domain\TicketActor;
use Leviair\Tickets\Domain\TicketStatus;
use Leviair\Tickets\Domain\TicketType;
use PDO;

/**
 * Tickets, su historial, comentarios y adjuntos.
 *
 * @phpstan-type TicketFilters array{search?: string|null, status?: string|null, priority?: string|null, type?: string|null, categoryId?: int|null, groupId?: int|null, assignee?: string|null, requester?: string|null, groups?: string|null, sla?: string|null, sort?: string|null}
 */
final readonly class TicketRepository
{
    /** Columnas modificables con update(). */
    private const array UPDATABLE = [
        'type', 'title', 'description', 'status', 'priority_id', 'impact', 'urgency', 'category_id', 'group_id', 'assignee_id',
        'first_response_at', 'response_due_at', 'resolution_due_at', 'sla_paused_at', 'response_breached_at', 'resolution_warned_at',
        'resolution_breached_at', 'resolved_at', 'closed_at', 'updated_at',
    ];

    /** Orden permitido (lista blanca). */
    private const array SORTS = [
        'updated' => 't.updated_at DESC, t.id DESC',
        'created' => 't.created_at DESC, t.id DESC',
        'priority' => 'p.sort ASC, t.updated_at DESC, t.id DESC',
        // Primero lo que vence antes (los tickets sin vencimiento, al final).
        'due' => 't.resolution_due_at IS NULL, t.resolution_due_at ASC, t.id ASC',
    ];

    private const string VIEW_SELECT = <<<'SQL'
        SELECT t.id, t.type, t.title, t.status, t.created_at, t.updated_at, t.resolved_at, t.closed_at, t.created_by,
               t.impact, t.urgency, t.first_response_at, t.response_due_at, t.resolution_due_at, t.sla_paused_at,
               p.code AS priority_code, p.name AS priority_name, p.response_minutes, p.resolution_minutes,
               t.category_id, c.name AS category_name,
               t.group_id, g.name AS group_name,
               t.assignee_id, a.name AS assignee_name,
               t.requester_id, r.name AS requester_name, r.email AS requester_email
        FROM tickets t
        JOIN priorities p ON p.id = t.priority_id
        JOIN ticket_categories c ON c.id = t.category_id
        JOIN users r ON r.id = t.requester_id
        LEFT JOIN support_groups g ON g.id = t.group_id
        LEFT JOIN users a ON a.id = t.assignee_id
        SQL;

    /** Abierto y con algún plazo superado (respuesta sin dar o resolución). */
    private const string SLA_BREACHED = <<<'SQL'
        (t.status NOT IN ('resolved', 'closed') AND (
            (t.first_response_at IS NULL AND t.response_due_at < ?)
            OR (t.sla_paused_at IS NULL AND t.resolution_due_at < ?)
            OR (t.sla_paused_at IS NOT NULL AND t.resolution_due_at < t.sla_paused_at)
        ))
        SQL;

    /** Abierto, sin incumplir, y con menos del 25 % del tiempo objetivo por delante (15 s por minuto objetivo). */
    private const string SLA_AT_RISK = <<<'SQL'
        (t.status NOT IN ('resolved', 'closed') AND NOT %s AND (
            (t.first_response_at IS NULL AND TIMESTAMPDIFF(SECOND, ?, t.response_due_at) <= p.response_minutes * 15)
            OR (t.sla_paused_at IS NULL AND TIMESTAMPDIFF(SECOND, ?, t.resolution_due_at) <= p.resolution_minutes * 15)
        ))
        SQL;

    public function __construct(private PDO $pdo) {}

    /**
     * @param array{type: string, title: string, description: string, status: string, priority_id: int, impact: string, urgency: string, category_id: int, requester_id: int, created_by: int, group_id: int|null, assignee_id: int|null, response_due_at: string, resolution_due_at: string, now: string} $data
     */
    public function insert(array $data): int
    {
        $this->pdo->prepare(
            'INSERT INTO tickets (type, title, description, status, priority_id, impact, urgency, category_id, requester_id, created_by, group_id, assignee_id,
                                  response_due_at, resolution_due_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $data['type'], $data['title'], $data['description'], $data['status'], $data['priority_id'], $data['impact'], $data['urgency'],
            $data['category_id'], $data['requester_id'], $data['created_by'], $data['group_id'], $data['assignee_id'],
            $data['response_due_at'], $data['resolution_due_at'], $data['now'], $data['now'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function find(int $id): ?Ticket
    {
        return $this->fetchTicket($id, false);
    }

    /**
     * Lee el ticket bloqueando su fila hasta el final de la transacción en curso:
     * dos cambios simultáneos sobre el mismo ticket se aplican uno detrás de otro.
     */
    public function lock(int $id): ?Ticket
    {
        return $this->fetchTicket($id, true);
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
        $this->pdo->prepare("UPDATE tickets SET {$assignments} WHERE id = ?")->execute([...array_values($fields), $id]);
    }

    /**
     * Marca un aviso de SLA como enviado solo si no lo estaba: aunque dos workers
     * revisen el mismo ticket a la vez, solo uno lo consigue (y solo uno avisa).
     *
     * @param 'response_breached_at'|'resolution_warned_at'|'resolution_breached_at' $column
     */
    public function claimSlaAlert(int $id, string $column, string $now): bool
    {
        $statement = $this->pdo->prepare("UPDATE tickets SET {$column} = ? WHERE id = ? AND {$column} IS NULL");
        $statement->execute([$now, $id]);

        return $statement->rowCount() === 1;
    }

    /**
     * @param DateTimeImmutable|null $now con fecha, incluye la situación del SLA (solo para el soporte)
     *
     * @return array<string, mixed>|null
     */
    public function detail(int $id, ?DateTimeImmutable $now = null): ?array
    {
        $statement = $this->pdo->prepare(
            str_replace('SELECT t.id,', 'SELECT t.id, t.description, cb.name AS creator_name,', self::VIEW_SELECT)
            . ' JOIN users cb ON cb.id = t.created_by WHERE t.id = ?',
        );
        $statement->execute([$id]);
        $row = $statement->fetch();

        if (!is_array($row)) {
            return null;
        }

        return self::view($row, $now) + [
            'description' => (string) $row['description'],
            'createdBy' => ['id' => (int) $row['created_by'], 'name' => (string) $row['creator_name']],
        ];
    }

    /**
     * Tickets visibles para el actor, con filtros, orden y paginación.
     *
     * @param TicketFilters $filters
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function search(TicketActor $actor, array $filters, Pagination $pagination, DateTimeImmutable $now): array
    {
        [$whereSql, $params] = $this->where($actor, $filters, $now);
        $order = self::SORTS[$filters['sort'] ?? 'updated'] ?? self::SORTS['updated'];

        $statement = $this->pdo->prepare(self::VIEW_SELECT . $whereSql . " ORDER BY {$order} LIMIT ? OFFSET ?");
        foreach ([...$params, $pagination->perPage, $pagination->offset()] as $index => $value) {
            $statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();

        $withSla = $actor->isHandler() ? $now : null;

        return [
            'items' => array_values(array_map(static fn(array $row): array => self::view($row, $withSla), $statement->fetchAll())),
            'total' => $this->count($actor, $filters, $now),
        ];
    }

    /**
     * @param TicketFilters $filters
     */
    public function count(TicketActor $actor, array $filters, DateTimeImmutable $now): int
    {
        [$whereSql, $params] = $this->where($actor, $filters, $now);

        $count = $this->pdo->prepare('SELECT COUNT(*) FROM tickets t JOIN priorities p ON p.id = t.priority_id' . $whereSql);
        $count->execute($params);

        return (int) $count->fetchColumn();
    }

    /**
     * Carga de trabajo: tickets abiertos por responsable (null: sin asignar), con los
     * pendientes del solicitante y los que tienen algún plazo SLA incumplido. Misma
     * visibilidad que el listado.
     *
     * @return list<array{assigneeId: int|null, name: string|null, open: int, pending: int, breached: int}>
     */
    public function workload(TicketActor $actor, DateTimeImmutable $now): array
    {
        [$whereSql, $params] = $this->where($actor, ['status' => 'open'], $now);
        $at = $now->format('Y-m-d H:i:s');

        $statement = $this->pdo->prepare(
            'SELECT t.assignee_id, u.name, COUNT(*) AS open_count, SUM(t.status = \'pending\') AS pending_count, SUM(' . self::SLA_BREACHED . ') AS breached_count
             FROM tickets t JOIN priorities p ON p.id = t.priority_id LEFT JOIN users u ON u.id = t.assignee_id'
            . $whereSql
            . ' GROUP BY t.assignee_id, u.name ORDER BY t.assignee_id IS NULL, open_count DESC, u.name',
        );
        $statement->execute([$at, $at, ...$params]);

        return array_values(array_map(static fn(array $row): array => [
            'assigneeId' => $row['assignee_id'] !== null ? (int) $row['assignee_id'] : null,
            'name' => $row['name'] !== null ? (string) $row['name'] : null,
            'open' => (int) $row['open_count'],
            'pending' => (int) $row['pending_count'],
            'breached' => (int) $row['breached_count'],
        ], $statement->fetchAll()));
    }

    /**
     * Tickets vinculados a un activo que el actor puede ver (misma visibilidad que el
     * listado): los demás no aparecen ni cuentan, para no revelar que existen.
     *
     * @return list<array<string, mixed>>
     */
    public function forAsset(TicketActor $actor, int $assetId): array
    {
        [$where, $params] = $this->visibility($actor);
        $where[] = 't.id IN (SELECT ta.ticket_id FROM ticket_assets ta WHERE ta.asset_id = ?)';
        $params[] = $assetId;

        $statement = $this->pdo->prepare(self::VIEW_SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY t.created_at DESC, t.id DESC');
        $statement->execute($params);

        return array_values(array_map(static fn(array $row): array => self::view($row), $statement->fetchAll()));
    }

    /**
     * Abiertos con algún plazo de SLA superado que aún no se ha avisado, o en riesgo sin avisar.
     *
     * @return list<array{id: int, alert: 'response_breached_at'|'resolution_warned_at'|'resolution_breached_at'}>
     */
    public function pendingSlaAlerts(DateTimeImmutable $now, int $limit): array
    {
        $at = $now->format('Y-m-d H:i:s');
        $alerts = [];
        $queries = [
            'response_breached_at' => ['t.response_breached_at IS NULL AND t.first_response_at IS NULL AND t.response_due_at < ?', [$at]],
            'resolution_breached_at' => ['t.resolution_breached_at IS NULL AND t.sla_paused_at IS NULL AND t.resolution_due_at < ?', [$at]],
            'resolution_warned_at' => [
                't.resolution_warned_at IS NULL AND t.resolution_breached_at IS NULL AND t.sla_paused_at IS NULL
                 AND t.resolution_due_at >= ? AND TIMESTAMPDIFF(SECOND, ?, t.resolution_due_at) <= p.resolution_minutes * 15',
                [$at, $at],
            ],
        ];

        foreach ($queries as $alert => [$condition, $params]) {
            $statement = $this->pdo->prepare(
                "SELECT t.id FROM tickets t JOIN priorities p ON p.id = t.priority_id
                 WHERE t.status NOT IN ('resolved', 'closed') AND {$condition} ORDER BY t.id LIMIT ?",
            );
            foreach ([...$params, $limit] as $index => $value) {
                $statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $statement->execute();
            foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $alerts[] = ['id' => (int) $id, 'alert' => $alert];
            }
        }

        return $alerts;
    }

    /**
     * Resueltos antes de la fecha indicada (candidatos al cierre automático).
     *
     * @return list<int>
     */
    public function resolvedBefore(DateTimeImmutable $before, int $limit): array
    {
        $statement = $this->pdo->prepare("SELECT id FROM tickets WHERE status = 'resolved' AND resolved_at <= ? ORDER BY resolved_at, id LIMIT ?");
        $statement->bindValue(1, $before->format('Y-m-d H:i:s'));
        $statement->bindValue(2, $limit, PDO::PARAM_INT);
        $statement->execute();

        return array_values(array_map(intval(...), $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * Condiciones de visibilidad y filtros.
     *
     * @param TicketFilters $filters
     *
     * @return array{string, list<int|string>}
     */
    private function where(TicketActor $actor, array $filters, DateTimeImmutable $now): array
    {
        [$where, $params] = $this->visibility($actor);
        $at = $now->format('Y-m-d H:i:s');

        $search = $filters['search'] ?? null;
        if ($search !== null) {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $id = TicketType::idFromCode($search);
            if ($id !== null) {
                $where[] = '(t.id = ? OR t.title LIKE ?)';
                $params[] = $id;
            } else {
                $where[] = 't.title LIKE ?';
            }
            $params[] = $like;
        }

        $status = $filters['status'] ?? null;
        if ($status === 'open') {
            $open = TicketStatus::openCodes();
            $where[] = 't.status IN (' . implode(', ', array_fill(0, count($open), '?')) . ')';
            array_push($params, ...$open);
        } elseif ($status !== null) {
            $where[] = 't.status = ?';
            $params[] = $status;
        }

        foreach (['priority' => 'p.code', 'type' => 't.type', 'categoryId' => 't.category_id', 'groupId' => 't.group_id'] as $filter => $column) {
            if (($filters[$filter] ?? null) !== null) {
                $where[] = "{$column} = ?";
                $params[] = $filters[$filter];
            }
        }

        $assignee = $filters['assignee'] ?? null;
        if ($assignee === 'me') {
            $where[] = 't.assignee_id = ?';
            $params[] = $actor->id();
        } elseif ($assignee === 'none') {
            $where[] = 't.assignee_id IS NULL';
        }

        if (($filters['requester'] ?? null) === 'me') {
            $where[] = 't.requester_id = ?';
            $params[] = $actor->id();
        }

        // Bandeja del grupo: solo los tickets de los grupos del actor.
        if (($filters['groups'] ?? null) === 'mine') {
            if ($actor->groupIds === []) {
                $where[] = '1 = 0';
            } else {
                $where[] = 't.group_id IN (' . implode(', ', array_fill(0, count($actor->groupIds), '?')) . ')';
                array_push($params, ...$actor->groupIds);
            }
        }

        $sla = $filters['sla'] ?? null;
        if ($sla === 'breached') {
            $where[] = self::SLA_BREACHED;
            array_push($params, $at, $at);
        } elseif ($sla === 'at_risk') {
            $where[] = sprintf(self::SLA_AT_RISK, self::SLA_BREACHED);
            array_push($params, $at, $at, $at, $at);
        }

        return [$where !== [] ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }

    public function addHistory(int $ticketId, ?int $userId, string $field, ?string $oldValue, ?string $newValue, string $now): void
    {
        $this->pdo->prepare('INSERT INTO ticket_history (ticket_id, user_id, field, old_value, new_value, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$ticketId, $userId, $field, self::clip($oldValue), self::clip($newValue), $now]);
    }

    public function addComment(int $ticketId, int $userId, string $body, bool $internal, string $now): int
    {
        $this->pdo->prepare('INSERT INTO ticket_comments (ticket_id, user_id, body, is_internal, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$ticketId, $userId, $body, $internal ? 1 : 0, $now]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Línea de tiempo: comentarios y cambios en orden cronológico. Sin notas
     * internas si el lector no es personal de soporte del ticket.
     *
     * @return list<array<string, mixed>>
     */
    public function activity(int $ticketId, bool $includeInternal): array
    {
        $comments = $this->pdo->prepare(
            'SELECT c.id, c.body, c.is_internal, c.created_at, c.user_id, u.name AS user_name
             FROM ticket_comments c JOIN users u ON u.id = c.user_id
             WHERE c.ticket_id = ?' . ($includeInternal ? '' : ' AND c.is_internal = 0') . ' ORDER BY c.id',
        );
        $comments->execute([$ticketId]);

        $changes = $this->pdo->prepare(
            'SELECT h.id, h.field, h.old_value, h.new_value, h.created_at, h.user_id, u.name AS user_name
             FROM ticket_history h LEFT JOIN users u ON u.id = h.user_id
             WHERE h.ticket_id = ? ORDER BY h.id',
        );
        $changes->execute([$ticketId]);

        $entries = [];
        foreach ($changes->fetchAll() as $row) {
            $entries[] = [
                'kind' => 'change',
                'id' => (int) $row['id'],
                'author' => Rows::reference($row['user_id'], $row['user_name']),
                'field' => (string) $row['field'],
                'oldValue' => Rows::nullableString($row['old_value']),
                'newValue' => Rows::nullableString($row['new_value']),
                'createdAt' => Rows::isoDate($row['created_at']),
            ];
        }
        foreach ($comments->fetchAll() as $row) {
            $entries[] = [
                'kind' => 'comment',
                'id' => (int) $row['id'],
                'author' => Rows::reference($row['user_id'], $row['user_name']),
                'body' => (string) $row['body'],
                'internal' => (bool) $row['is_internal'],
                'createdAt' => Rows::isoDate($row['created_at']),
            ];
        }

        // Cronológico; a igualdad de instante, el cambio antes que el comentario que lo explica.
        usort($entries, static fn(array $a, array $b): int => [$a['createdAt'], $a['kind'], $a['id']] <=> [$b['createdAt'], $b['kind'], $b['id']]);

        return $entries;
    }

    /**
     * @param array{ticket_id: int, uploaded_by: int, original_name: string, stored_name: string, mime: string, size: int, now: string} $data
     */
    public function addAttachment(array $data): int
    {
        $this->pdo->prepare(
            'INSERT INTO ticket_attachments (ticket_id, uploaded_by, original_name, stored_name, mime, size, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        )->execute([$data['ticket_id'], $data['uploaded_by'], $data['original_name'], $data['stored_name'], $data['mime'], $data['size'], $data['now']]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<array{id: int, name: string, mime: string, size: int, uploadedBy: array{id: int, name: string}, createdAt: string|null}>
     */
    public function attachments(int $ticketId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT a.id, a.original_name, a.mime, a.size, a.created_at, a.uploaded_by, u.name AS user_name
             FROM ticket_attachments a JOIN users u ON u.id = a.uploaded_by WHERE a.ticket_id = ? ORDER BY a.id',
        );
        $statement->execute([$ticketId]);

        return array_values(array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['original_name'],
            'mime' => (string) $row['mime'],
            'size' => (int) $row['size'],
            'uploadedBy' => ['id' => (int) $row['uploaded_by'], 'name' => (string) $row['user_name']],
            'createdAt' => Rows::isoDate($row['created_at']),
        ], $statement->fetchAll()));
    }

    public function countAttachments(int $ticketId): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM ticket_attachments WHERE ticket_id = ?');
        $statement->execute([$ticketId]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @return array{name: string, stored_name: string, mime: string, size: int}|null
     */
    public function findAttachment(int $ticketId, int $attachmentId): ?array
    {
        $statement = $this->pdo->prepare('SELECT original_name, stored_name, mime, size FROM ticket_attachments WHERE id = ? AND ticket_id = ?');
        $statement->execute([$attachmentId, $ticketId]);
        $row = $statement->fetch();

        return is_array($row)
            ? ['name' => (string) $row['original_name'], 'stored_name' => (string) $row['stored_name'], 'mime' => (string) $row['mime'], 'size' => (int) $row['size']]
            : null;
    }

    /**
     * Condiciones de visibilidad según el actor (comprobación de propiedad en SQL).
     *
     * @return array{list<string>, list<int|string>}
     */
    private function visibility(TicketActor $actor): array
    {
        if ($actor->seesAll()) {
            return [[], []];
        }

        if (!$actor->isHandler()) {
            return [['(t.requester_id = ? OR t.created_by = ?)'], [$actor->id(), $actor->id()]];
        }

        $conditions = ['t.requester_id = ?', 't.created_by = ?', 't.assignee_id = ?'];
        $params = [$actor->id(), $actor->id(), $actor->id()];
        if ($actor->groupIds !== []) {
            $conditions[] = 't.group_id IN (' . implode(', ', array_fill(0, count($actor->groupIds), '?')) . ')';
            array_push($params, ...$actor->groupIds);
        }

        return [['(' . implode(' OR ', $conditions) . ')'], $params];
    }

    private function fetchTicket(int $id, bool $forUpdate): ?Ticket
    {
        $statement = $this->pdo->prepare(
            'SELECT t.id, t.type, t.title, t.description, t.status, p.code AS priority_code, t.impact, t.urgency, t.category_id, t.requester_id,
                    t.created_by, t.group_id, t.assignee_id, t.resolved_at, t.created_at, t.first_response_at, t.response_due_at,
                    t.resolution_due_at, t.sla_paused_at
             FROM tickets t JOIN priorities p ON p.id = t.priority_id WHERE t.id = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
        );
        $statement->execute([$id]);
        $row = $statement->fetch();

        return is_array($row) ? self::hydrate($row) : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate(array $row): Ticket
    {
        return new Ticket(
            id: (int) $row['id'],
            type: TicketType::from((string) $row['type']),
            title: (string) $row['title'],
            description: (string) ($row['description'] ?? ''),
            status: TicketStatus::from((string) $row['status']),
            priorityCode: (string) $row['priority_code'],
            categoryId: (int) $row['category_id'],
            requesterId: (int) $row['requester_id'],
            createdBy: (int) $row['created_by'],
            groupId: Rows::nullableInt($row['group_id']),
            assigneeId: Rows::nullableInt($row['assignee_id']),
            resolvedAt: self::date($row['resolved_at']),
            impact: Level::tryFrom((string) $row['impact']) ?? Level::Medium,
            urgency: Level::tryFrom((string) $row['urgency']) ?? Level::Medium,
            createdAt: self::date($row['created_at']),
            firstResponseAt: self::date($row['first_response_at']),
            responseDueAt: self::date($row['response_due_at']),
            resolutionDueAt: self::date($row['resolution_due_at']),
            slaPausedAt: self::date($row['sla_paused_at']),
        );
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) ? new DateTimeImmutable($value, new DateTimeZone('UTC')) : null;
    }

    /**
     * @param array<string, mixed>   $row
     * @param DateTimeImmutable|null $now con fecha, añade la situación del SLA
     *
     * @return array<string, mixed>
     */
    private static function view(array $row, ?DateTimeImmutable $now = null): array
    {
        $type = TicketType::from((string) $row['type']);

        $view = [
            'id' => (int) $row['id'],
            'code' => $type->codeFor((int) $row['id']),
            'type' => $type->value,
            'title' => (string) $row['title'],
            'status' => (string) $row['status'],
            'priority' => ['code' => (string) $row['priority_code'], 'name' => (string) $row['priority_name']],
            'impact' => (string) $row['impact'],
            'urgency' => (string) $row['urgency'],
            'category' => ['id' => (int) $row['category_id'], 'name' => (string) $row['category_name']],
            'group' => Rows::reference($row['group_id'], $row['group_name']),
            'assignee' => Rows::reference($row['assignee_id'], $row['assignee_name']),
            'requester' => ['id' => (int) $row['requester_id'], 'name' => (string) $row['requester_name']],
            'createdAt' => Rows::isoDate($row['created_at']),
            'updatedAt' => Rows::isoDate($row['updated_at']),
            'resolvedAt' => Rows::isoDate($row['resolved_at']),
            'closedAt' => Rows::isoDate($row['closed_at']),
        ];

        if ($now !== null) {
            $view['sla'] = self::sla(self::hydrate($row), new SlaTarget((string) $row['priority_code'], (int) $row['response_minutes'], (int) $row['resolution_minutes']), $now);
        }

        return $view;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function sla(Ticket $ticket, SlaTarget $target, DateTimeImmutable $now): ?array
    {
        $sla = SlaClock::evaluate($ticket, $target, $now);
        if ($sla === null) {
            return null;
        }

        $iso = static fn(DateTimeImmutable $date): string => $date->format('Y-m-d\TH:i:s\Z');

        return [
            'state' => $sla['state']->value,
            'response' => $sla['response'] === null ? null : [
                'dueAt' => $iso($sla['response']['dueAt']),
                'state' => $sla['response']['state']->value,
                'respondedAt' => $ticket->firstResponseAt !== null ? $iso($ticket->firstResponseAt) : null,
            ],
            'resolution' => $sla['resolution'] === null ? null : [
                'dueAt' => $iso($sla['resolution']['dueAt']),
                'state' => $sla['resolution']['state']->value,
                'pausedSince' => $ticket->slaPausedAt !== null ? $iso($ticket->slaPausedAt) : null,
            ],
            'targets' => ['responseMinutes' => $target->responseMinutes, 'resolutionMinutes' => $target->resolutionMinutes],
        ];
    }

    private static function clip(?string $value): ?string
    {
        return $value === null ? null : mb_substr($value, 0, 255);
    }
}
