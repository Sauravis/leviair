<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 2 · Permisos de tickets y su asignación a los roles (datos de referencia).
 */
final class AddTicketPermissions extends AbstractMigration
{
    private const array PERMISSIONS = [
        'tickets.create' => 'Crear tickets y consultar los propios',
        'tickets.handle' => 'Atender los tickets de sus grupos de soporte',
        'tickets.view_all' => 'Ver y gestionar todos los tickets y reasignarlos entre grupos',
        'categories.manage' => 'Gestionar las categorías de tickets',
    ];

    private const array ROLE_PERMISSIONS = [
        'user' => ['tickets.create'],
        'technician' => ['tickets.create', 'tickets.handle'],
        'supervisor' => ['tickets.create', 'tickets.handle', 'tickets.view_all'],
        'admin' => ['tickets.create', 'tickets.handle', 'tickets.view_all', 'categories.manage'],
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
