<?php

declare(strict_types=1);

namespace Leviair\Tests\Support;

use Leviair\Auth\Service\PasswordHasher;
use Leviair\Shared\Config\Settings;
use Leviair\Shared\Database\ConnectionFactory;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Prueba con base de datos real (leviair_test). Cada prueba se ejecuta dentro de
 * una transacción que se revierte al terminar, así que no deja datos.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected const string PASSWORD = 'Contrasena.Segura.2026';

    protected PDO $pdo;
    private static ?PasswordHasher $hasher = null;

    protected function setUp(): void
    {
        $this->pdo = (new ConnectionFactory(Settings::fromEnv()->database))->create();
        $this->pdo->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /**
     * @param array{name?: string, email?: string, password?: string, active?: bool, departmentId?: int|null} $attributes
     */
    protected function createUser(string $role = 'user', array $attributes = []): int
    {
        self::$hasher ??= new PasswordHasher(memoryCost: 1024, timeCost: 1);
        static $sequence = 0;
        ++$sequence;

        $statement = $this->pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role_id, department_id, is_active, created_at, updated_at)
             SELECT ?, ?, ?, id, ?, ?, NOW(), NOW() FROM roles WHERE code = ?',
        );
        $statement->execute([
            $attributes['name'] ?? sprintf('Usuario %d', $sequence),
            $attributes['email'] ?? sprintf('persona%d.%s@leviair.test', $sequence, bin2hex(random_bytes(3))),
            self::$hasher->hash($attributes['password'] ?? self::PASSWORD),
            $attributes['departmentId'] ?? null,
            ($attributes['active'] ?? true) ? 1 : 0,
            $role,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    protected function createDepartment(string $name): int
    {
        $this->pdo->prepare('INSERT INTO departments (name, created_at, updated_at) VALUES (?, NOW(), NOW())')->execute([$name]);

        return (int) $this->pdo->lastInsertId();
    }

    protected function createGroup(string $name, int ...$memberIds): int
    {
        $this->pdo->prepare('INSERT INTO support_groups (name, created_at, updated_at) VALUES (?, NOW(), NOW())')->execute([$name]);
        $groupId = (int) $this->pdo->lastInsertId();

        foreach ($memberIds as $userId) {
            $this->pdo->prepare('INSERT INTO support_group_user (support_group_id, user_id) VALUES (?, ?)')->execute([$groupId, $userId]);
        }

        return $groupId;
    }

    /**
     * @return array<string, mixed>
     */
    protected function userRow(int $id): array
    {
        $statement = $this->pdo->prepare('SELECT u.*, r.code AS role_code FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();
        self::assertIsArray($row);

        /** @var array<string, mixed> $row */
        return $row;
    }

    protected function emailOf(int $userId): string
    {
        return (string) $this->userRow($userId)['email'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function auditEntries(string $action): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM audit_logs WHERE action = ? ORDER BY id');
        $statement->execute([$action]);

        /** @var list<array<string, mixed>> */
        return $statement->fetchAll();
    }
}
