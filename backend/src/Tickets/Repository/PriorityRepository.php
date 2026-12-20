<?php

declare(strict_types=1);

namespace Leviair\Tickets\Repository;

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
}
