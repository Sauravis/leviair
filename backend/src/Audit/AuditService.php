<?php

declare(strict_types=1);

namespace Leviair\Audit;

use DateTimeImmutable;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\Pagination;
use Leviair\Tickets\Domain\TicketType;

/**
 * Consulta del registro de auditoría (permiso audit.view, solo administración).
 *
 * - Filtros cerrados: solo valores del catálogo, identificadores, una IP y fechas
 *   válidas. Cualquier otro valor responde 422; nunca llega texto libre a SQL.
 * - Los valores se devuelven con las claves sensibles ocultas, aunque el registro
 *   nunca debería contenerlas (defensa en profundidad).
 *
 * @phpstan-import-type AuditFilters from AuditRepository
 * @phpstan-import-type AuditRow from AuditRepository
 */
final readonly class AuditService
{
    public const string REDACTED = '[oculto]';

    /** Claves que nunca se muestran, en cualquier nivel de los valores. */
    private const string SENSITIVE_KEYS = '/pass|token|secret|hash|csrf|cookie|authorization|api[_-]?key/i';

    /** Un año como máximo por consulta: evita barridos completos de la tabla. */
    private const int MAX_RANGE_DAYS = 366;

    public function __construct(private AuditRepository $audit) {}

    /**
     * @param array<string, mixed> $query parámetros de la petición
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function search(array $query, Pagination $pagination): array
    {
        $result = $this->audit->search($this->filters($query), $pagination);
        $labels = $this->labelsFor($result['items']);

        return [
            'items' => array_map(fn(array $row): array => $this->summary($row, $labels), $result['items']),
            'total' => $result['total'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function get(int $id): array
    {
        $row = $this->audit->find($id) ?? throw ApiException::notFound('Entrada de auditoría no encontrada.');
        $labels = $this->labelsFor([$row]);

        return $this->summary($row, $labels) + [
            'userAgent' => $row['userAgent'],
            'oldValues' => self::redact($row['oldValues']),
            'newValues' => self::redact($row['newValues']),
            'legacyAction' => $row['storedAction'] !== $row['action'] ? $row['storedAction'] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function catalog(): array
    {
        return [
            'modules' => AuditCatalog::modules(),
            'actions' => array_map(
                static fn(string $action, string $entityType): array => ['code' => $action, 'module' => AuditCatalog::moduleOf($action), 'entityType' => $entityType],
                array_keys(AuditCatalog::ACTIONS),
                array_values(AuditCatalog::ACTIONS),
            ),
            'entityTypes' => AuditCatalog::entityTypes(),
            'actorTypes' => ActorType::codes(),
        ];
    }

    /** Oculta los valores de claves sensibles en cualquier nivel. */
    public static function redact(mixed $values): mixed
    {
        if (!is_array($values)) {
            return $values;
        }

        $redacted = [];
        foreach ($values as $key => $value) {
            $redacted[$key] = is_string($key) && preg_match(self::SENSITIVE_KEYS, $key) === 1 ? self::REDACTED : self::redact($value);
        }

        return $redacted;
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return AuditFilters
     */
    private function filters(array $query): array
    {
        $errors = [];
        $text = static fn(string $key): ?string => is_string($query[$key] ?? null) && trim($query[$key]) !== '' ? trim($query[$key]) : null;
        $oneOf = static function (string $key, array $allowed) use ($text, &$errors): ?string {
            $value = $text($key);
            if ($value !== null && !in_array($value, $allowed, true)) {
                $errors[$key] = 'Valor no válido.';

                return null;
            }

            return $value;
        };
        $id = static function (string $key) use ($text, &$errors): ?int {
            $value = $text($key);
            if ($value === null) {
                return null;
            }
            $int = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($int === false) {
                $errors[$key] = 'Debe ser un identificador.';

                return null;
            }

            return $int;
        };
        $date = static function (string $key) use ($text, &$errors): ?string {
            $value = $text($key);
            if ($value === null) {
                return null;
            }
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
                $errors[$key] = 'Usa el formato AAAA-MM-DD.';

                return null;
            }

            return $value;
        };

        $filters = [
            'module' => $oneOf('module', AuditCatalog::modules()),
            'action' => $oneOf('action', array_keys(AuditCatalog::ACTIONS)),
            'entityType' => $oneOf('entityType', AuditCatalog::entityTypes()),
            'entityId' => $id('entityId'),
            'actorId' => $id('actorId'),
            'actorType' => $oneOf('actorType', ActorType::codes()),
            'ip' => $text('ip'),
            'from' => $date('from'),
            'to' => $date('to'),
        ];

        if ($filters['ip'] !== null && filter_var($filters['ip'], FILTER_VALIDATE_IP) === false) {
            $errors['ip'] = 'No es una dirección IP válida.';
        }
        if ($filters['entityId'] !== null && $filters['entityType'] === null) {
            $errors['entityId'] = 'Indica también el tipo de entidad.';
        }
        if ($filters['from'] !== null && $filters['to'] !== null) {
            $days = (new DateTimeImmutable($filters['from']))->diff(new DateTimeImmutable($filters['to']));
            if ($days->invert === 1) {
                $errors['to'] = 'La fecha final no puede ser anterior a la inicial.';
            } elseif ((int) $days->days > self::MAX_RANGE_DAYS) {
                $errors['to'] = 'El intervalo no puede superar un año.';
            }
        }

        if ($errors !== []) {
            throw ApiException::validation($errors);
        }

        return $filters;
    }

    /**
     * @param list<AuditRow> $rows
     *
     * @return array<string, array<int, string>>
     */
    private function labelsFor(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if ($row['entityType'] !== null && $row['entityId'] !== null) {
                $ids[$row['entityType']][] = $row['entityId'];
            }
        }

        $labels = $this->audit->labels($ids);
        // El código del ticket se deriva de su tipo y su id.
        foreach ($labels['ticket'] ?? [] as $ticketId => $type) {
            $labels['ticket'][$ticketId] = TicketType::tryFrom($type)?->codeFor($ticketId) ?? (string) $ticketId;
        }

        return $labels;
    }

    /**
     * @param AuditRow $row
     * @param array<string, array<int, string>> $labels
     *
     * @return array<string, mixed>
     */
    private function summary(array $row, array $labels): array
    {
        $entity = null;
        if ($row['entityType'] !== null) {
            $entity = [
                'type' => $row['entityType'],
                'id' => $row['entityId'],
                'label' => $row['entityId'] !== null ? ($labels[$row['entityType']][$row['entityId']] ?? null) : null,
            ];
        }

        return [
            'id' => $row['id'],
            'createdAt' => $row['createdAt'],
            'action' => $row['action'],
            'module' => AuditCatalog::moduleOf($row['action']),
            'actorType' => $row['actorType'],
            'actor' => $row['actor'],
            'entity' => $entity,
            'ip' => $row['ip'],
        ];
    }
}
