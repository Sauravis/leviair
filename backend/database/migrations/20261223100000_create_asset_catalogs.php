<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 4 · Catálogos del inventario: categorías de activos y ubicaciones físicas
 * (configurables por la administración). Una categoría o ubicación en uso no se
 * borra: se desactiva y deja de ofrecerse.
 */
final class CreateAssetCatalogs extends AbstractMigration
{
    /** Categorías iniciales para que el inventario sea usable desde el primer día. */
    private const array CATEGORIES = [
        ['name' => 'Puesto de trabajo', 'description' => 'Ordenadores, monitores y periféricos de los empleados'],
        ['name' => 'Movilidad', 'description' => 'Portátiles, móviles y tabletas'],
        ['name' => 'Impresión', 'description' => 'Impresoras y escáneres'],
        ['name' => 'Infraestructura', 'description' => 'Servidores y equipos de red'],
    ];

    public function up(): void
    {
        $this->table('asset_categories', ['signed' => false])
            ->addColumn('name', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('description', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('is_active', 'boolean', ['default' => true, 'null' => false])
            ->addTimestamps()
            ->addIndex(['name'], ['unique' => true])
            ->create();

        $this->table('locations', ['signed' => false])
            ->addColumn('name', 'string', ['limit' => 120, 'null' => false])
            // Edificio, planta, dirección o cualquier indicación para encontrarla.
            ->addColumn('description', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('is_active', 'boolean', ['default' => true, 'null' => false])
            ->addTimestamps()
            ->addIndex(['name'], ['unique' => true])
            ->create();

        $this->table('asset_categories')->insert(self::CATEGORIES)->saveData();
    }

    public function down(): void
    {
        $this->table('locations')->drop()->save();
        $this->table('asset_categories')->drop()->save();
    }
}
