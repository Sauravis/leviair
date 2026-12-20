<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 1 · Roles, permisos y su relación, con los datos de referencia.
 *
 * Los roles y permisos son datos de referencia que deben existir en todos los
 * entornos (también en producción), por eso se insertan en la migración y no
 * en una semilla.
 */
final class CreateAccessControl extends AbstractMigration
{
    private const array ROLES = [
        ['code' => 'user', 'name' => 'Usuario', 'description' => 'Crea y consulta sus propios tickets desde el portal.'],
        ['code' => 'technician', 'name' => 'Técnico', 'description' => 'Atiende los tickets de sus grupos de soporte.'],
        ['code' => 'supervisor', 'name' => 'Supervisor', 'description' => 'Supervisa la operación y la carga de los técnicos.'],
        ['code' => 'admin', 'name' => 'Administrador', 'description' => 'Gestiona usuarios y configuración de la plataforma.'],
    ];

    private const array PERMISSIONS = [
        'users.view' => 'Ver usuarios',
        'users.manage' => 'Crear y modificar usuarios',
        'departments.manage' => 'Gestionar departamentos',
        'groups.manage' => 'Gestionar grupos de soporte',
    ];

    private const array ROLE_PERMISSIONS = [
        'user' => [],
        'technician' => [],
        'supervisor' => ['users.view'],
        'admin' => ['users.view', 'users.manage', 'departments.manage', 'groups.manage'],
    ];

    public function up(): void
    {
        $this->table('roles', ['signed' => false])
            ->addColumn('code', 'string', ['limit' => 32, 'null' => false])
            ->addColumn('name', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('description', 'string', ['limit' => 255, 'null' => true])
            ->addIndex(['code'], ['unique' => true])
            ->create();

        $this->table('permissions', ['signed' => false])
            ->addColumn('code', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('description', 'string', ['limit' => 255, 'null' => false])
            ->addIndex(['code'], ['unique' => true])
            ->create();

        $this->table('role_permission', ['id' => false, 'primary_key' => ['role_id', 'permission_id']])
            ->addColumn('role_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('permission_id', 'integer', ['signed' => false, 'null' => false])
            ->addForeignKey('role_id', 'roles', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('permission_id', 'permissions', 'id', ['delete' => 'CASCADE'])
            ->create();

        $this->table('roles')->insert(self::ROLES)->saveData();

        $permissions = [];
        foreach (self::PERMISSIONS as $code => $description) {
            $permissions[] = ['code' => $code, 'description' => $description];
        }
        $this->table('permissions')->insert($permissions)->saveData();

        foreach (self::ROLE_PERMISSIONS as $role => $codes) {
            foreach ($codes as $code) {
                $this->execute(sprintf(
                    'INSERT INTO role_permission (role_id, permission_id)
                     SELECT r.id, p.id FROM roles r, permissions p WHERE r.code = %s AND p.code = %s',
                    $this->getAdapter()->getConnection()->quote($role),
                    $this->getAdapter()->getConnection()->quote($code),
                ));
            }
        }
    }

    public function down(): void
    {
        $this->table('role_permission')->drop()->save();
        $this->table('permissions')->drop()->save();
        $this->table('roles')->drop()->save();
    }
}
