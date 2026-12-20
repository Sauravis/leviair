<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 4 · Permisos del inventario y su asignación a los roles (datos de referencia).
 * Consultar los equipos propios no necesita permiso: lo puede hacer cualquier sesión.
 */
final class AddAssetPermissions extends AbstractMigration
{
    private const array PERMISSIONS = [
        'assets.view' => 'Consultar el inventario completo y vincular activos a los tickets que atiende',
        'assets.repair' => 'Enviar activos a reparación y darlos por reparados',
        'assets.manage' => 'Dar de alta, editar, asignar, devolver y retirar activos',
        'asset_catalogs.manage' => 'Gestionar las categorías de activos y las ubicaciones',
    ];

    private const array ROLE_PERMISSIONS = [
        'technician' => ['assets.view', 'assets.repair'],
        'supervisor' => ['assets.view', 'assets.repair', 'assets.manage'],
        'admin' => ['assets.view', 'assets.repair', 'assets.manage', 'asset_catalogs.manage'],
    ];

    public function up(): void
    {
        $rows = [];
        foreach (self::PERMISSIONS as $code => $description) {
            $rows[] = ['code' => $code, 'description' => $description];
        }
        $this->table('permissions')->insert($rows)->saveData();

        $connection = $this->getAdapter()->getConnection();
        foreach (self::ROLE_PERMISSIONS as $role => $codes) {
            foreach ($codes as $code) {
                $this->execute(sprintf(
                    'INSERT INTO role_permission (role_id, permission_id)
                     SELECT r.id, p.id FROM roles r, permissions p WHERE r.code = %s AND p.code = %s',
                    $connection->quote($role),
                    $connection->quote($code),
                ));
            }
        }
    }

    public function down(): void
    {
        $connection = $this->getAdapter()->getConnection();
        $codes = implode(', ', array_map(static fn(string $code): string => (string) $connection->quote($code), array_keys(self::PERMISSIONS)));

        // role_permission se borra en cascada.
        $this->execute("DELETE FROM permissions WHERE code IN ({$codes})");
    }
}
