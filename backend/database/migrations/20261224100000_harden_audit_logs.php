<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 5 · Registro de auditoría consultable y protegido.
 *
 * - actor_type: quién origina la acción (user, system, anonymous). Las filas
 *   anteriores quedan a NULL y se interpretan al leer (sin autor = sistema),
 *   porque el registro no se reescribe nunca.
 * - Índice por fecha para el visor (orden y rango de fechas).
 * - La clave del autor pasa de SET NULL a RESTRICT: las acciones en cascada no
 *   activan triggers, así que borrar un usuario habría anonimizado sus entradas
 *   sin pasar por la protección. Los usuarios nunca se borran (se desactivan).
 *
 * Los triggers que impiden modificar y borrar los crea el aprovisionamiento
 * de cuentas como root (docker/mysql/provision-accounts.sh), no esta migración.
 */
final class HardenAuditLogs extends AbstractMigration
{
    public function up(): void
    {
        $this->table('audit_logs')
            ->dropForeignKey('user_id')
            ->addColumn('actor_type', 'string', ['limit' => 16, 'null' => true, 'after' => 'user_id'])
            ->addIndex(['created_at', 'id'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'RESTRICT'])
            ->update();
    }

    public function down(): void
    {
        $this->table('audit_logs')
            ->dropForeignKey('user_id')
            ->removeIndex(['created_at', 'id'])
            ->removeColumn('actor_type')
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'SET_NULL'])
            ->update();
    }
}
