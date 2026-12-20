<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 3 · Permiso para configurar los objetivos de SLA (solo administración).
 */
final class AddSlaPermission extends AbstractMigration
{
    public function up(): void
    {
        $this->table('permissions')->insert([['code' => 'sla.manage', 'description' => 'Configurar los objetivos de SLA']])->saveData();
        $this->execute(
            "INSERT INTO role_permission (role_id, permission_id)
             SELECT r.id, p.id FROM roles r, permissions p WHERE r.code = 'admin' AND p.code = 'sla.manage'",
        );
    }

    public function down(): void
    {
        $this->execute("DELETE FROM permissions WHERE code = 'sla.manage'");
    }
}
