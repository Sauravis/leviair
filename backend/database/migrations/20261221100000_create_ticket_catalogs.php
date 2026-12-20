<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 2 · Catálogos de tickets: prioridades (datos de referencia fijos) y
 * categorías (configurables por el administrador, con unas iniciales).
 */
final class CreateTicketCatalogs extends AbstractMigration
{
    /** La matriz impacto × urgencia de la fase 3 calculará una de estas prioridades. */
    private const array PRIORITIES = [
        ['code' => 'P1', 'name' => 'Crítica', 'sort' => 1],
        ['code' => 'P2', 'name' => 'Alta', 'sort' => 2],
        ['code' => 'P3', 'name' => 'Media', 'sort' => 3],
        ['code' => 'P4', 'name' => 'Baja', 'sort' => 4],
    ];

    /** Categorías iniciales para que la plataforma sea usable desde el primer día. */
    private const array CATEGORIES = [
        ['name' => 'Hardware', 'description' => 'Equipos, periféricos e impresoras'],
        ['name' => 'Software', 'description' => 'Aplicaciones, instalaciones y licencias'],
        ['name' => 'Red y conectividad', 'description' => 'Wifi, VPN, cableado e Internet'],
        ['name' => 'Cuentas y accesos', 'description' => 'Altas, permisos y contraseñas de otros sistemas'],
        ['name' => 'Otros', 'description' => null],
    ];

    public function up(): void
    {
        $this->table('priorities', ['signed' => false])
            ->addColumn('code', 'string', ['limit' => 8, 'null' => false])
            ->addColumn('name', 'string', ['limit' => 40, 'null' => false])
            ->addColumn('sort', 'integer', ['signed' => false, 'null' => false])
            ->addIndex(['code'], ['unique' => true])
            ->create();

        $this->table('ticket_categories', ['signed' => false])
            ->addColumn('name', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('description', 'string', ['limit' => 255, 'null' => true])
            // Grupo al que se envían los tickets nuevos de esta categoría.
            ->addColumn('default_group_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('is_active', 'boolean', ['default' => true, 'null' => false])
            ->addTimestamps()
            ->addIndex(['name'], ['unique' => true])
            ->addForeignKey('default_group_id', 'support_groups', 'id', ['delete' => 'SET_NULL'])
            ->create();

        $this->table('priorities')->insert(self::PRIORITIES)->saveData();
        $this->table('ticket_categories')->insert(self::CATEGORIES)->saveData();
    }

    public function down(): void
    {
        $this->table('ticket_categories')->drop()->save();
        $this->table('priorities')->drop()->save();
    }
}
