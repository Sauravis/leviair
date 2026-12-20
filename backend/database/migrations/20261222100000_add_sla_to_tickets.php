<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Fase 3 · SLA y matriz de prioridad.
 *
 * - priorities: objetivos de respuesta y resolución (minutos, tiempo natural 24×7).
 * - tickets: impacto y urgencia (la prioridad se calcula con la matriz), vencimientos,
 *   primera respuesta, pausa del reloj (pendiente) y marcas de aviso ya notificados.
 * - support_groups: asignación automática.
 *
 * Los tickets existentes se completan: impacto y urgencia según su prioridad actual
 * y vencimientos calculados desde su fecha de creación.
 */
final class AddSlaToTickets extends AbstractMigration
{
    /** código => [respuesta, resolución, impacto, urgencia equivalentes] */
    private const array TARGETS = [
        'P1' => [15, 240, 'high', 'high'],
        'P2' => [60, 480, 'high', 'medium'],
        'P3' => [240, 1440, 'medium', 'medium'],
        'P4' => [480, 4320, 'low', 'low'],
    ];

    public function up(): void
    {
        $this->table('priorities')
            ->addColumn('response_minutes', 'integer', ['signed' => false, 'null' => false, 'default' => 240])
            ->addColumn('resolution_minutes', 'integer', ['signed' => false, 'null' => false, 'default' => 1440])
            ->update();

        $this->table('tickets')
            ->addColumn('impact', 'string', ['limit' => 10, 'null' => false, 'default' => 'medium', 'after' => 'priority_id'])
            ->addColumn('urgency', 'string', ['limit' => 10, 'null' => false, 'default' => 'medium', 'after' => 'impact'])
            ->addColumn('first_response_at', 'datetime', ['null' => true, 'after' => 'assignee_id'])
            ->addColumn('response_due_at', 'datetime', ['null' => true, 'after' => 'first_response_at'])
            ->addColumn('resolution_due_at', 'datetime', ['null' => true, 'after' => 'response_due_at'])
            // Inicio de la pausa actual del reloj de resolución (ticket pendiente).
            ->addColumn('sla_paused_at', 'datetime', ['null' => true, 'after' => 'resolution_due_at'])
            // Avisos ya enviados (cada uno se notifica una sola vez).
            ->addColumn('response_breached_at', 'datetime', ['null' => true, 'after' => 'sla_paused_at'])
            ->addColumn('resolution_warned_at', 'datetime', ['null' => true, 'after' => 'response_breached_at'])
            ->addColumn('resolution_breached_at', 'datetime', ['null' => true, 'after' => 'resolution_warned_at'])
            ->addIndex(['status', 'resolution_due_at'])
            ->addIndex(['status', 'response_due_at'])
            ->update();

        $this->table('support_groups')
            ->addColumn('auto_assign', 'boolean', ['null' => false, 'default' => false, 'after' => 'description'])
            ->update();

        $connection = $this->getAdapter()->getConnection();
        foreach (self::TARGETS as $code => [$response, $resolution, $impact, $urgency]) {
            $this->execute(sprintf(
                'UPDATE priorities SET response_minutes = %d, resolution_minutes = %d WHERE code = %s',
                $response,
                $resolution,
                $connection->quote($code),
            ));
            $this->execute(sprintf(
                'UPDATE tickets t JOIN priorities p ON p.id = t.priority_id SET t.impact = %s, t.urgency = %s WHERE p.code = %s',
                $connection->quote($impact),
                $connection->quote($urgency),
                $connection->quote($code),
            ));
        }

        // Vencimientos de los tickets existentes, desde su creación.
        $this->execute(
            'UPDATE tickets t JOIN priorities p ON p.id = t.priority_id
             SET t.response_due_at = t.created_at + INTERVAL p.response_minutes MINUTE,
                 t.resolution_due_at = t.created_at + INTERVAL p.resolution_minutes MINUTE',
        );

        // Primera respuesta: primer comentario público o cambio de estado de alguien distinto del solicitante.
        $this->execute(
            "UPDATE tickets t SET t.first_response_at = LEAST(
                COALESCE((SELECT MIN(c.created_at) FROM ticket_comments c WHERE c.ticket_id = t.id AND c.is_internal = 0 AND c.user_id <> t.requester_id), '9999-12-31'),
                COALESCE((SELECT MIN(h.created_at) FROM ticket_history h WHERE h.ticket_id = t.id AND h.field = 'status'
                          AND h.new_value IN ('in_progress', 'pending', 'resolved') AND h.user_id <> t.requester_id), '9999-12-31')
             )",
        );
        $this->execute("UPDATE tickets SET first_response_at = NULL WHERE first_response_at = '9999-12-31'");

        // Los pendientes empiezan con el reloj de resolución en pausa.
        $this->execute("UPDATE tickets SET sla_paused_at = updated_at WHERE status = 'pending'");
    }

    public function down(): void
    {
        $this->table('support_groups')->removeColumn('auto_assign')->update();

        $this->table('tickets')
            ->removeIndex(['status', 'resolution_due_at'])
            ->removeIndex(['status', 'response_due_at'])
            ->removeColumn('impact')
            ->removeColumn('urgency')
            ->removeColumn('first_response_at')
            ->removeColumn('response_due_at')
            ->removeColumn('resolution_due_at')
            ->removeColumn('sla_paused_at')
            ->removeColumn('response_breached_at')
            ->removeColumn('resolution_warned_at')
            ->removeColumn('resolution_breached_at')
            ->update();

        $this->table('priorities')
            ->removeColumn('response_minutes')
            ->removeColumn('resolution_minutes')
            ->update();
    }
}
