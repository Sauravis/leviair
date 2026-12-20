<?php

declare(strict_types=1);

namespace Leviair\Shared\Database;

use PDO;
use Throwable;

/**
 * Ejecuta una operación dentro de una transacción. Si ya hay una transacción
 * abierta (por ejemplo, la que envuelve cada prueba) usa un SAVEPOINT.
 */
final class TransactionRunner
{
    private int $savepoints = 0;

    public function __construct(private readonly PDO $pdo) {}

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function run(callable $operation): mixed
    {
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();

            try {
                $result = $operation();
                $this->pdo->commit();

                return $result;
            } catch (Throwable $e) {
                $this->pdo->rollBack();

                throw $e;
            }
        }

        $savepoint = 'sp_' . ++$this->savepoints;
        $this->pdo->exec('SAVEPOINT ' . $savepoint);

        try {
            $result = $operation();
            $this->pdo->exec('RELEASE SAVEPOINT ' . $savepoint);

            return $result;
        } catch (Throwable $e) {
            $this->pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint);

            throw $e;
        }
    }
}
