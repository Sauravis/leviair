<?php

declare(strict_types=1);

namespace Leviair\Tickets\Repository;

use DateTimeImmutable;
use DateTimeZone;
use Leviair\Shared\Database\Rows;
use Leviair\Shared\Http\Pagination;
use Leviair\Tickets\Domain\Ticket;
use Leviair\Tickets\Domain\TicketActor;
use Leviair\Tickets\Domain\TicketStatus;
use Leviair\Tickets\Domain\TicketType;
use PDO;

/**
 * Tickets, su historial, comentarios y adjuntos.
 *
 * @phpstan-type TicketFilters array{search?: string|null, status?: string|null, priority?: string|null, type?: string|null, categoryId?: int|null, groupId?: int|null, assignee?: string|null, requester?: string|null, sort?: string|null}
 */
final readonly class TicketRepository
{
    /** Columnas modificables con update(). */
    private const array UPDATABLE = ['type', 'title', 'description', 'status', 'priority_id', 'category_id', 'group_id', 'assignee_id', 'resolved_at', 'closed_at', 'updated_at'];

    /** Orden permitido (lista blanca). */
    private const array SORTS = [
        'updated' => 't.updated_at DESC, t.id DESC',
        'created' => 't.created_at DESC, t.id DESC',
        'priority' => 'p.sort ASC, t.updated_at DESC, t.id DESC',
    ];

    private const string VIEW_SELECT = <<<'SQL'
        SELECT t.id, t.type, t.title, t.status, t.created_at, t.updated_at, t.resolved_at, t.closed_at,
               p.code AS priority_code, p.name AS priority_name,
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

    public function __construct(private PDO $pdo) {}

    /**
     * @param array{type: string, title: string, description: string, status: string, priority_id: int, category_id: int, requester_id: int, created_by: int, group_id: int|null, assignee_id: int|null, now: string} $data
     */
    public function insert(array $data): int
    {
        $this->pdo->prepare(
            'INSERT INTO tickets (type, title, description, status, priority_id, category_id, requester_id, created_by, group_id, assignee_id, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $data['type'], $data['title'], $data['description'], $data['status'], $data['priority_id'], $data['category_id'],
            $data['requester_id'], $data['created_by'], $data['group_id'], $data['assignee_id'], $data['now'], $data['now'],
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
     * @return array<string, mixed>|null
     */
    public function detail(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            str_replace('SELECT t.id,', 'SELECT t.id, t.description, t.created_by, cb.name AS creator_name,', self::VIEW_SELECT)
            . ' JOIN users cb ON cb.id = t.created_by WHERE t.id = ?',
        );
        $statement->execute([$id]);
        $row = $statement->fetch();

        if (!is_array($row)) {
            return null;
        }

        return self::view($row) + [
            'description' => (string) $row['description'],
            'requester' => ['id' => (int) $row['requester_id'], 'name' => (string) $row['requester_name'], 'email' => (string) $row['requester_email']],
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
    public function search(TicketActor $actor, array $filters, Pagination $pagination): array
    {
        [$where, $params] = $this->visibility($actor);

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

        $whereSql = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';
        $order = self::SORTS[$filters['sort'] ?? 'updated'] ?? self::SORTS['updated'];

        $count = $this->pdo->prepare('SELECT COUNT(*) FROM tickets t JOIN priorities p ON p.id = t.priority_id' . $whereSql);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $statement = $this->pdo->prepare(self::VIEW_SELECT . $whereSql . " ORDER BY {$order} LIMIT ? OFFSET ?");
        foreach ([...$params, $pagination->perPage, $pagination->offset()] as $index => $value) {
            $statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();

        return ['items' => array_values(array_map(self::view(...), $statement->fetchAll())), 'total' => $total];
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
            'SELECT t.id, t.type, t.title, t.description, t.status, p.code AS priority_code, t.category_id, t.requester_id, t.created_by, t.group_id, t.assignee_id, t.resolved_at
             FROM tickets t JOIN priorities p ON p.id = t.priority_id WHERE t.id = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
        );
        $statement->execute([$id]);
        $row = $statement->fetch();

        if (!is_array($row)) {
            return null;
        }

        return new Ticket(
            id: (int) $row['id'],
            type: TicketType::from((string) $row['type']),
            title: (string) $row['title'],
            description: (string) $row['description'],
            status: TicketStatus::from((string) $row['status']),
            priorityCode: (string) $row['priority_code'],
            categoryId: (int) $row['category_id'],
            requesterId: (int) $row['requester_id'],
            createdBy: (int) $row['created_by'],
            groupId: Rows::nullableInt($row['group_id']),
            assigneeId: Rows::nullableInt($row['assignee_id']),
            resolvedAt: is_string($row['resolved_at']) ? new DateTimeImmutable($row['resolved_at'], new DateTimeZone('UTC')) : null,
        );
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function view(array $row): array
    {
        $type = TicketType::from((string) $row['type']);

        return [
            'id' => (int) $row['id'],
            'code' => $type->codeFor((int) $row['id']),
            'type' => $type->value,
            'title' => (string) $row['title'],
            'status' => (string) $row['status'],
            'priority' => ['code' => (string) $row['priority_code'], 'name' => (string) $row['priority_name']],
            'category' => ['id' => (int) $row['category_id'], 'name' => (string) $row['category_name']],
            'group' => Rows::reference($row['group_id'], $row['group_name']),
            'assignee' => Rows::reference($row['assignee_id'], $row['assignee_name']),
            'requester' => ['id' => (int) $row['requester_id'], 'name' => (string) $row['requester_name']],
            'createdAt' => Rows::isoDate($row['created_at']),
            'updatedAt' => Rows::isoDate($row['updated_at']),
            'resolvedAt' => Rows::isoDate($row['resolved_at']),
            'closedAt' => Rows::isoDate($row['closed_at']),
        ];
    }

    private static function clip(?string $value): ?string
    {
        return $value === null ? null : mb_substr($value, 0, 255);
    }
}
