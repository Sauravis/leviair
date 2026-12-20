<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 2 · Tickets, comentarios (públicos y notas internas), adjuntos e historial.
 *
 * Los tickets no se borran: las claves foráneas son RESTRICT para que un grupo,
 * categoría o usuario con tickets no pueda desaparecer y dejar huérfano el historial.
 */
final class CreateTickets extends AbstractMigration
{
    public function change(): void
    {
        $this->table('tickets', ['signed' => false])
            ->addColumn('type', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('title', 'string', ['limit' => 200, 'null' => false])
            ->addColumn('description', 'text', ['null' => false])
            ->addColumn('status', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('priority_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('category_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('requester_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('created_by', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('group_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('assignee_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('resolved_at', 'datetime', ['null' => true])
            ->addColumn('closed_at', 'datetime', ['null' => true])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addColumn('updated_at', 'datetime', ['null' => false])
            ->addIndex(['status', 'updated_at'])
            ->addIndex(['requester_id', 'status'])
            ->addIndex(['assignee_id', 'status'])
            ->addIndex(['group_id', 'status'])
            ->addIndex(['updated_at'])
            ->addForeignKey('priority_id', 'priorities', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('category_id', 'ticket_categories', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('requester_id', 'users', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('created_by', 'users', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('group_id', 'support_groups', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('assignee_id', 'users', 'id', ['delete' => 'RESTRICT'])
            ->create();

        $this->table('ticket_comments', ['signed' => false])
            ->addColumn('ticket_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('user_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('body', 'text', ['null' => false])
            // Nota interna: solo la ve el personal de soporte, nunca el solicitante.
            ->addColumn('is_internal', 'boolean', ['default' => false, 'null' => false])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addIndex(['ticket_id', 'id'])
            ->addForeignKey('ticket_id', 'tickets', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'RESTRICT'])
            ->create();

        $this->table('ticket_attachments', ['signed' => false])
            ->addColumn('ticket_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('uploaded_by', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('original_name', 'string', ['limit' => 255, 'null' => false])
            // Nombre aleatorio en disco, sin extensión ni relación con el original.
            ->addColumn('stored_name', 'char', ['limit' => 64, 'null' => false])
            ->addColumn('mime', 'string', ['limit' => 127, 'null' => false])
            ->addColumn('size', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addIndex(['stored_name'], ['unique' => true])
            ->addIndex(['ticket_id'])
            ->addForeignKey('ticket_id', 'tickets', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('uploaded_by', 'users', 'id', ['delete' => 'RESTRICT'])
            ->create();

        $this->table('ticket_history', ['signed' => false])
            ->addColumn('ticket_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('user_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('field', 'string', ['limit' => 40, 'null' => false])
            ->addColumn('old_value', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('new_value', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('created_at', 'datetime', ['null' => false])
            ->addIndex(['ticket_id', 'id'])
            ->addForeignKey('ticket_id', 'tickets', 'id', ['delete' => 'RESTRICT'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'RESTRICT'])
            ->create();
    }
}
