<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 1 · Departamentos, grupos de soporte y usuarios.
 */
final class CreateOrganizationAndUsers extends AbstractMigration
{
    public function change(): void
    {
        $this->table('departments', ['signed' => false])
            ->addColumn('name', 'string', ['limit' => 120, 'null' => false])
            ->addTimestamps()
            ->addIndex(['name'], ['unique' => true])
            ->create();

        $this->table('support_groups', ['signed' => false])
            ->addColumn('name', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('description', 'string', ['limit' => 255, 'null' => true])
            ->addTimestamps()
            ->addIndex(['name'], ['unique' => true])
            ->create();

        $this->table('users', ['signed' => false])
            ->addColumn('name', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('email', 'string', ['limit' => 190, 'null' => false])
            ->addColumn('password_hash', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('role_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('department_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('phone', 'string', ['limit' => 30, 'null' => true])
            ->addColumn('is_active', 'boolean', ['default' => true, 'null' => false])
            // Se incrementa para invalidar todas las sesiones abiertas del usuario (ADR 0002).
            ->addColumn('session_version', 'integer', ['signed' => false, 'default' => 1, 'null' => false])
            ->addColumn('last_login_at', 'datetime', ['null' => true])
            ->addColumn('password_changed_at', 'datetime', ['null' => true])
            ->addTimestamps()
            ->addIndex(['email'], ['unique' => true])
            ->addIndex(['role_id'])
            ->addIndex(['is_active'])
            ->addForeignKey('role_id', 'roles', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('department_id', 'departments', 'id', ['delete' => 'SET_NULL'])
            ->create();

        $this->table('support_group_user', ['id' => false, 'primary_key' => ['support_group_id', 'user_id']])
            ->addColumn('support_group_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('user_id', 'integer', ['signed' => false, 'null' => false])
            ->addIndex(['user_id'])
            ->addForeignKey('support_group_id', 'support_groups', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
