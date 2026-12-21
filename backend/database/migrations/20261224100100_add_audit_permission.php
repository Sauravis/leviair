<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 5 · Permiso para consultar el registro de auditoría (solo administración).
 */
final class AddAuditPermission extends AbstractMigration
{
    public function up(): void
    {
        $this->table('permissions')->insert([[
            'code' => 'audit.view',
            'description' => 'Consultar el registro de auditoría',
        ]])->saveData();

        $this->execute(
            "INSERT INTO role_permission (role_id, permission_id)
             SELECT r.id, p.id FROM roles r, permissions p WHERE r.code = 'admin' AND p.code = 'audit.view'",
        );
    }

    public function down(): void
    {
        // role_permission se borra en cascada.
        $this->execute("DELETE FROM permissions WHERE code = 'audit.view'");
    }
}
