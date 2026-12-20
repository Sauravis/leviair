<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 3 · Cola de trabajos del worker (en MySQL, sin Redis) y notificaciones.
 *
 * - jobs: los trabajos pendientes se reclaman con SELECT … FOR UPDATE SKIP LOCKED,
 *   así varios workers no cogen el mismo. Los completados se borran; los fallidos
 *   se conservan para revisarlos (y se purgan pasados 30 días).
 * - notifications: avisos de la aplicación para cada usuario.
 */
final class CreateJobsAndNotifications extends AbstractMigration
{
    public function up(): void
    {
        $this->table('jobs', ['signed' => false])
            ->addColumn('type', 'string', ['limit' => 60, 'null' => false])
            ->addColumn('payload', 'json', ['null' => false])
            // pending | processing | failed
            ->addColumn('status', 'string', ['limit' => 12, 'null' => false, 'default' => 'pending'])
            ->addColumn('attempts', 'integer', ['signed' => false, 'null' => false, 'default' => 0])
            ->addColumn('available_at', 'datetime', ['null' => false])
            ->addColumn('reserved_at', 'datetime', ['null' => true])
            ->addColumn('last_error', 'string', ['limit' => 500, 'null' => true])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addColumn('updated_at', 'datetime', ['null' => false])
            ->addIndex(['status', 'available_at'])
            ->create();

        $this->table('notifications', ['signed' => false])
            ->addColumn('user_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('ticket_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('type', 'string', ['limit' => 40, 'null' => false])
            ->addColumn('title', 'string', ['limit' => 200, 'null' => false])
            ->addColumn('body', 'string', ['limit' => 500, 'null' => true])
            ->addColumn('read_at', 'datetime', ['null' => true])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addIndex(['user_id', 'read_at'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('ticket_id', 'tickets', 'id', ['delete' => 'CASCADE'])
            ->create();
    }

    public function down(): void
    {
        $this->table('notifications')->drop()->save();
        $this->table('jobs')->drop()->save();
    }
}
