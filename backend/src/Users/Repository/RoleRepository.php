<?php

declare(strict_types=1);

namespace Leviair\Users\Repository;

use Leviair\Auth\Domain\Role;
use LogicException;
use PDO;

final readonly class RoleRepository
{
    public function __construct(private PDO $pdo) {}

    public function idOf(Role $role): int
    {
        $statement = $this->pdo->prepare('SELECT id FROM roles WHERE code = ?');
        $statement->execute([$role->value]);
        $id = $statement->fetchColumn();

        if ($id === false) {
            throw new LogicException(sprintf('El rol %s no existe: ¿faltan migraciones?', $role->value));
        }

        return (int) $id;
    }

    /**
     * @return list<array{code: string, name: string, description: string|null, permissions: list<string>}>
     */
    public function allWithPermissions(): array
    {
        $rows = $this->pdo->query(
            'SELECT r.code, r.name, r.description, p.code AS permission
             FROM roles r
             LEFT JOIN role_permission rp ON rp.role_id = r.id
             LEFT JOIN permissions p ON p.id = rp.permission_id
             ORDER BY r.id, p.code',
        );

        $roles = [];
        foreach ($rows === false ? [] : $rows->fetchAll() as $row) {
            /** @var array{code: string, name: string, description: string|null, permission: string|null} $row */
            $roles[$row['code']] ??= ['code' => $row['code'], 'name' => $row['name'], 'description' => $row['description'], 'permissions' => []];
            if ($row['permission'] !== null) {
                $roles[$row['code']]['permissions'][] = $row['permission'];
            }
        }

        return array_values($roles);
    }
}
