<?php

declare(strict_types=1);

namespace Leviair\Users\Repository;

use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Auth\Domain\Role;
use Leviair\Shared\Http\Pagination;
use PDO;

/**
 * Acceso a la tabla users. Las vistas que devuelve ya tienen el formato de la API.
 */
final readonly class UserRepository
{
    private const string VIEW_SELECT = <<<'SQL'
        SELECT u.id, u.name, u.email, u.phone, u.is_active, u.last_login_at, u.created_at, u.updated_at,
               r.code AS role_code, r.name AS role_name,
               d.id AS department_id, d.name AS department_name
        FROM users u
        JOIN roles r ON r.id = u.role_id
        LEFT JOIN departments d ON d.id = u.department_id
        SQL;

    /** Columnas que se pueden modificar con update(). */
    private const array UPDATABLE = ['name', 'email', 'phone', 'role_id', 'department_id', 'is_active', 'updated_at'];

    public function __construct(private PDO $pdo) {}

    /**
     * @return array{id: int, email: string, password_hash: string, is_active: bool}|null
     */
    public function findForLogin(string $email): ?array
    {
        $statement = $this->pdo->prepare('SELECT id, email, password_hash, is_active FROM users WHERE email = ?');
        $statement->execute([$email]);
        $row = $statement->fetch();

        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'email' => (string) $row['email'],
            'password_hash' => (string) $row['password_hash'],
            'is_active' => (bool) $row['is_active'],
        ];
    }

    public function findAuthenticated(int $id): ?AuthenticatedUser
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id, u.name, u.email, u.is_active, u.session_version, u.role_id, r.code AS role_code, r.name AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?',
        );
        $statement->execute([$id]);
        $row = $statement->fetch();

        if (!is_array($row)) {
            return null;
        }

        $permissions = $this->pdo->prepare(
            'SELECT p.code FROM role_permission rp JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = ? ORDER BY p.code',
        );
        $permissions->execute([$row['role_id']]);

        /** @var list<string> $codes */
        $codes = $permissions->fetchAll(PDO::FETCH_COLUMN);

        return new AuthenticatedUser(
            id: (int) $row['id'],
            name: (string) $row['name'],
            email: (string) $row['email'],
            role: Role::from((string) $row['role_code']),
            roleName: (string) $row['role_name'],
            isActive: (bool) $row['is_active'],
            sessionVersion: (int) $row['session_version'],
            permissions: $codes,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findView(int $id): ?array
    {
        $statement = $this->pdo->prepare(self::VIEW_SELECT . ' WHERE u.id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        if (!is_array($row)) {
            return null;
        }

        return $this->withGroups([$row])[0];
    }

    /**
     * @param array{search?: string|null, role?: string|null, active?: bool|null, departmentId?: int|null} $filters
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function search(array $filters, Pagination $pagination): array
    {
        $where = [];
        $params = [];

        if (($filters['search'] ?? null) !== null) {
            // Con consultas preparadas reales un parámetro con nombre no se puede repetir.
            $where[] = '(u.name LIKE :search_name OR u.email LIKE :search_email)';
            $params['search_name'] = $params['search_email'] = '%' . addcslashes($filters['search'], '%_\\') . '%';
        }
        if (($filters['role'] ?? null) !== null) {
            $where[] = 'r.code = :role';
            $params['role'] = $filters['role'];
        }
        if (($filters['active'] ?? null) !== null) {
            $where[] = 'u.is_active = :active';
            $params['active'] = $filters['active'] ? 1 : 0;
        }
        if (($filters['departmentId'] ?? null) !== null) {
            $where[] = 'u.department_id = :department_id';
            $params['department_id'] = $filters['departmentId'];
        }

        $whereSql = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';

        $count = $this->pdo->prepare('SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id' . $whereSql);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $statement = $this->pdo->prepare(
            self::VIEW_SELECT . $whereSql . ' ORDER BY u.name ASC, u.id ASC LIMIT :limit OFFSET :offset',
        );
        foreach ($params as $key => $value) {
            $statement->bindValue($key, $value);
        }
        $statement->bindValue('limit', $pagination->perPage, PDO::PARAM_INT);
        $statement->bindValue('offset', $pagination->offset(), PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll();

        return ['items' => $this->withGroups($rows), 'total' => $total];
    }

    public function emailExists(string $email, ?int $exceptId = null): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
        $statement->execute([$email, $exceptId ?? 0]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * @param array{name: string, email: string, password_hash: string, role_id: int, department_id: int|null, phone: string|null, is_active: bool, now: string} $data
     */
    public function insert(array $data): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role_id, department_id, phone, is_active, password_changed_at, created_at, updated_at)
             VALUES (:name, :email, :password_hash, :role_id, :department_id, :phone, :is_active, :password_changed_at, :created_at, :updated_at)',
        );
        $statement->execute([
            'name' => $data['name'],
            'email' => $data['email'],
            'password_hash' => $data['password_hash'],
            'role_id' => $data['role_id'],
            'department_id' => $data['department_id'],
            'phone' => $data['phone'],
            'is_active' => $data['is_active'] ? 1 : 0,
            'password_changed_at' => $data['now'],
            'created_at' => $data['now'],
            'updated_at' => $data['now'],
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

        $assignments = implode(', ', array_map(static fn(string $column): string => "{$column} = :{$column}", array_keys($fields)));
        $statement = $this->pdo->prepare("UPDATE users SET {$assignments} WHERE id = :id");

        foreach ($fields as $column => $value) {
            $statement->bindValue($column, is_bool($value) ? (int) $value : $value);
        }
        $statement->bindValue('id', $id, PDO::PARAM_INT);
        $statement->execute();
    }

    /**
     * Cambia la contraseña e invalida todas las sesiones abiertas del usuario
     * y los enlaces de recuperación pendientes.
     *
     * @return int nueva session_version
     */
    public function updatePassword(int $id, string $passwordHash, string $now): int
    {
        $statement = $this->pdo->prepare(
            'UPDATE users SET password_hash = ?, password_changed_at = ?, updated_at = ?, session_version = session_version + 1 WHERE id = ?',
        );
        $statement->execute([$passwordHash, $now, $now, $id]);
        $this->invalidatePasswordResets($id, $now);

        return $this->sessionVersion($id);
    }

    /**
     * Anula los enlaces de recuperación pendientes del usuario (cambio de
     * contraseña o de correo, desactivación).
     */
    public function invalidatePasswordResets(int $id, string $now): void
    {
        $this->pdo->prepare('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL')->execute([$now, $id]);
    }

    /**
     * Rehash transparente (p. ej. al cambiar los parámetros de Argon2id). No invalida sesiones.
     */
    public function rehashPassword(int $id, string $passwordHash): void
    {
        $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$passwordHash, $id]);
    }

    /**
     * @return int nueva session_version
     */
    public function bumpSessionVersion(int $id): int
    {
        $this->pdo->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = ?')->execute([$id]);

        return $this->sessionVersion($id);
    }

    public function touchLogin(int $id, string $now): void
    {
        $this->pdo->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')->execute([$now, $id]);
    }

    /**
     * Cuenta los usuarios activos con el rol y BLOQUEA sus filas hasta el final
     * de la transacción en curso: dos peticiones simultáneas no pueden retirar
     * a la vez a los dos últimos administradores. Llamar dentro de una transacción.
     */
    public function lockActiveWithRole(Role $role): int
    {
        $statement = $this->pdo->prepare(
            'SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = ? AND u.is_active = 1 FOR UPDATE',
        );
        $statement->execute([$role->value]);

        return count($statement->fetchAll());
    }

    /**
     * @param list<int> $groupIds
     */
    public function replaceGroups(int $userId, array $groupIds): void
    {
        $this->pdo->prepare('DELETE FROM support_group_user WHERE user_id = ?')->execute([$userId]);

        $insert = $this->pdo->prepare('INSERT INTO support_group_user (support_group_id, user_id) VALUES (?, ?)');
        foreach ($groupIds as $groupId) {
            $insert->execute([$groupId, $userId]);
        }
    }

    private function sessionVersion(int $id): int
    {
        $statement = $this->pdo->prepare('SELECT session_version FROM users WHERE id = ?');
        $statement->execute([$id]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function withGroups(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = array_map(static fn(array $row): int => (int) $row['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->pdo->prepare(
            "SELECT sgu.user_id, g.id, g.name FROM support_group_user sgu
             JOIN support_groups g ON g.id = sgu.support_group_id
             WHERE sgu.user_id IN ({$placeholders}) ORDER BY g.name",
        );
        $statement->execute($ids);

        $groupsByUser = [];
        foreach ($statement->fetchAll() as $group) {
            /** @var array{user_id: int, id: int, name: string} $group */
            $groupsByUser[(int) $group['user_id']][] = ['id' => (int) $group['id'], 'name' => (string) $group['name']];
        }

        return array_map(fn(array $row): array => $this->toView($row, $groupsByUser[(int) $row['id']] ?? []), $rows);
    }

    /**
     * @param array<string, mixed>                $row
     * @param list<array{id: int, name: string}> $groups
     *
     * @return array<string, mixed>
     */
    private function toView(array $row, array $groups): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'isActive' => (bool) $row['is_active'],
            'role' => ['code' => $row['role_code'], 'name' => $row['role_name']],
            'department' => $row['department_id'] !== null
                ? ['id' => (int) $row['department_id'], 'name' => $row['department_name']]
                : null,
            'groups' => $groups,
            'lastLoginAt' => self::isoDate($row['last_login_at']),
            'createdAt' => self::isoDate($row['created_at']),
            'updatedAt' => self::isoDate($row['updated_at']),
        ];
    }

    private static function isoDate(mixed $value): ?string
    {
        return is_string($value) ? str_replace(' ', 'T', $value) . 'Z' : null;
    }
}
