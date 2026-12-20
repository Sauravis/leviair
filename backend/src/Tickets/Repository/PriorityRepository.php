<?php

declare(strict_types=1);

namespace Leviair\Tickets\Repository;

use Leviair\Sla\Domain\SlaTarget;
use LogicException;
use PDO;

/**
 * Prioridades P1–P4 (datos de referencia fijos).
 */
final readonly class PriorityRepository
{
    public const string DEFAULT_CODE = 'P3';

    public function __construct(private PDO $pdo) {}

    /**
     * @return list<array{code: string, name: string}>
     */
    public function all(): array
    {
        $rows = $this->pdo->query('SELECT code, name FROM priorities ORDER BY sort');

        return array_values(array_map(
            static fn(array $row): array => ['code' => (string) $row['code'], 'name' => (string) $row['name']],
            $rows === false ? [] : $rows->fetchAll(),
        ));
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_column($this->all(), 'code');
    }

    public function idOf(string $code): int
    {
        $statement = $this->pdo->prepare('SELECT id FROM priorities WHERE code = ?');
        $statement->execute([$code]);
        $id = $statement->fetchColumn();

        if ($id === false) {
            throw new LogicException(sprintf('Prioridad desconocida: %s', $code));
        }

        return (int) $id;
    }

    public function target(string $code): SlaTarget
    {
        $statement = $this->pdo->prepare('SELECT code, response_minutes, resolution_minutes FROM priorities WHERE code = ?');
        $statement->execute([$code]);
        $row = $statement->fetch();

        if (!is_array($row)) {
            throw new LogicException(sprintf('Prioridad desconocida: %s', $code));
        }

        return new SlaTarget((string) $row['code'], (int) $row['response_minutes'], (int) $row['resolution_minutes']);
    }

    /**
     * Prioridades con sus objetivos de SLA.
     *
     * @return list<array{code: string, name: string, responseMinutes: int, resolutionMinutes: int}>
     */
    public function targets(): array
    {
        $rows = $this->pdo->query('SELECT code, name, response_minutes, resolution_minutes FROM priorities ORDER BY sort');

        return array_values(array_map(static fn(array $row): array => [
            'code' => (string) $row['code'],
            'name' => (string) $row['name'],
            'responseMinutes' => (int) $row['response_minutes'],
            'resolutionMinutes' => (int) $row['resolution_minutes'],
        ], $rows === false ? [] : $rows->fetchAll()));
    }

    /**
     * Objetivos de una prioridad, con la fila bloqueada hasta el final de la transacción.
     *
     * @return array{id: int, code: string, responseMinutes: int, resolutionMinutes: int}|null
     */
    public function lockTargets(string $code): ?array
    {
        $statement = $this->pdo->prepare('SELECT id, code, response_minutes, resolution_minutes FROM priorities WHERE code = ? FOR UPDATE');
        $statement->execute([$code]);
        $row = $statement->fetch();

        return is_array($row) ? [
            'id' => (int) $row['id'],
            'code' => (string) $row['code'],
            'responseMinutes' => (int) $row['response_minutes'],
            'resolutionMinutes' => (int) $row['resolution_minutes'],
        ] : null;
    }

    public function updateTargets(string $code, int $responseMinutes, int $resolutionMinutes): void
    {
        $this->pdo->prepare('UPDATE priorities SET response_minutes = ?, resolution_minutes = ? WHERE code = ?')
            ->execute([$responseMinutes, $resolutionMinutes, $code]);
    }
}
