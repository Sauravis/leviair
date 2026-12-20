<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 1 · Intentos de inicio de sesión, recuperación de contraseña y auditoría básica.
 */
final class CreateSecurityTables extends AbstractMigration
{
    public function change(): void
    {
        $this->table('login_attempts', ['signed' => false])
            ->addColumn('email', 'string', ['limit' => 190, 'null' => false])
            ->addColumn('ip', 'string', ['limit' => 45, 'null' => false])
            ->addColumn('success', 'boolean', ['null' => false])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['email', 'created_at'])
            ->addIndex(['ip', 'created_at'])
            ->create();

        $this->table('password_resets', ['signed' => false])
            ->addColumn('user_id', 'integer', ['signed' => false, 'null' => false])
            // Solo se guarda el hash SHA-256 del token, nunca el token en claro.
            ->addColumn('token_hash', 'char', ['limit' => 64, 'null' => false])
            ->addColumn('expires_at', 'datetime', ['null' => false])
            ->addColumn('used_at', 'datetime', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['token_hash'], ['unique' => true])
            ->addIndex(['user_id', 'created_at'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
            ->create();

        $this->table('audit_logs', ['signed' => false])
            ->addColumn('user_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('action', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('entity_type', 'string', ['limit' => 64, 'null' => true])
            ->addColumn('entity_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('old_values', 'json', ['null' => true])
            ->addColumn('new_values', 'json', ['null' => true])
            ->addColumn('ip', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('user_agent', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['entity_type', 'entity_id'])
            ->addIndex(['user_id', 'created_at'])
            ->addIndex(['action', 'created_at'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'SET_NULL'])
            ->create();
    }
}
