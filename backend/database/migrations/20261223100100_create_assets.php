<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 4 · Activos, su historial de asignaciones, su línea de tiempo y el vínculo con tickets.
 *
 * Los activos no se borran (se retiran) y las claves foráneas son RESTRICT: una
 * categoría, ubicación, usuario o ticket referenciado no puede desaparecer y dejar
 * huérfano el historial.
 */
final class CreateAssets extends AbstractMigration
{
    public function change(): void
    {
        $this->table('assets', ['signed' => false])
            // Código de inventario (etiqueta física), único y en mayúsculas.
            ->addColumn('code', 'string', ['limit' => 40, 'null' => false])
            // Opcional; si se indica, único (MySQL admite varios NULL en un índice único).
            ->addColumn('serial_number', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('type', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('category_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('manufacturer', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('model', 'string', ['limit' => 120, 'null' => false])
            ->addColumn('description', 'text', ['null' => true])
            ->addColumn('status', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('location_id', 'integer', ['signed' => false, 'null' => true])
            // Responsable actual (la asignación abierta de asset_assignments).
            ->addColumn('assignee_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('purchase_date', 'date', ['null' => true])
            ->addColumn('supplier', 'string', ['limit' => 120, 'null' => true])
            ->addColumn('cost', 'decimal', ['precision' => 10, 'scale' => 2, 'signed' => false, 'null' => true])
            ->addColumn('warranty_end', 'date', ['null' => true])
            // Observaciones internas del equipo de soporte.
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('retired_at', 'datetime', ['null' => true])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addColumn('updated_at', 'datetime', ['null' => false])
            ->addIndex(['code'], ['unique' => true])
            ->addIndex(['serial_number'], ['unique' => true])
            ->addIndex(['status'])
            ->addIndex(['assignee_id'])
            ->addIndex(['location_id'])
            ->addIndex(['category_id'])
            ->addForeignKey('category_id', 'asset_categories', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('location_id', 'locations', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('assignee_id', 'users', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('created_by', 'users', 'id', ['delete' => 'RESTRICT'])
            ->create();

        // Historial de asignaciones: una fila por entrega; returned_at NULL = asignación vigente.
        $this->table('asset_assignments', ['signed' => false])
            ->addColumn('asset_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('user_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('assigned_by', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('assigned_at', 'datetime', ['null' => false])
            ->addColumn('assign_notes', 'string', ['limit' => 500, 'null' => true])
            ->addColumn('returned_by', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('returned_at', 'datetime', ['null' => true])
            ->addColumn('return_notes', 'string', ['limit' => 500, 'null' => true])
            ->addIndex(['asset_id', 'id'])
            ->addIndex(['user_id', 'returned_at'])
            ->addForeignKey('asset_id', 'assets', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('assigned_by', 'users', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('returned_by', 'users', 'id', ['delete' => 'RESTRICT'])
            ->create();

        // Línea de tiempo del activo (solo inserciones; no hay endpoints que la modifiquen).
        $this->table('asset_history', ['signed' => false])
            ->addColumn('asset_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('user_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('field', 'string', ['limit' => 40, 'null' => false])
            ->addColumn('old_value', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('new_value', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addIndex(['asset_id', 'id'])
            ->addForeignKey('asset_id', 'assets', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'RESTRICT'])
            ->create();

        $this->table('ticket_assets', ['id' => false, 'primary_key' => ['ticket_id', 'asset_id']])
            ->addColumn('ticket_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('asset_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('linked_by', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addIndex(['asset_id'])
            ->addForeignKey('ticket_id', 'tickets', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('asset_id', 'assets', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('linked_by', 'users', 'id', ['delete' => 'RESTRICT'])
            ->create();
    }
}
