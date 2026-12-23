<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Tickets;

use Leviair\Tests\Support\TicketApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Carga de trabajo de la supervisión (página de inicio): tickets abiertos por
 * responsable, pendientes e incumplidos. El reloj empieza el 2026-12-20 a las 10:00 UTC.
 */
final class TicketWorkloadTest extends TicketApiTestCase
{
    #[Test]
    public function la_supervision_ve_los_abiertos_por_responsable_y_los_sin_asignar(): void
    {
        $inProgress = $this->ticketOpenedBy($this->user);
        $pending = $this->ticketOpenedBy($this->user);
        $resolved = $this->ticketOpenedBy($this->user);
        $forNicolas = $this->ticketOpenedBy($this->otherUser);
        $this->ticketOpenedBy($this->otherUser);

        $this->as($this->supervisor);
        foreach ([$inProgress, $pending, $resolved] as $id) {
            self::assertSame(200, $this->patchTicket($id, ['assigneeId' => $this->technician])->getStatusCode());
        }
        self::assertSame(200, $this->patchTicket($forNicolas, ['groupId' => $this->groupN2, 'assigneeId' => $this->otherTechnician])->getStatusCode());

        $this->as($this->technician);
        self::assertSame(200, $this->changeStatus($inProgress, 'in_progress')->getStatusCode());
        self::assertSame(200, $this->changeStatus($pending, 'pending')->getStatusCode());
        self::assertSame(200, $this->changeStatus($resolved, 'resolved', 'Cambiado el cable.')->getStatusCode());

        // P3: 4 h para la primera respuesta. El ticket sin asignar nadie lo ha respondido.
        $this->clock->advance(5 * 3600);
        $this->as($this->supervisor);
        $response = $this->request('GET', '/api/v1/tickets/workload');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $data = $this->data($response);
        self::assertSame(['open' => 1, 'pending' => 0, 'breached' => 1], $data['unassigned']);
        self::assertSame([
            // Teresa: el resuelto no cuenta; el pendiente sí, y su SLA está en pausa.
            ['user' => ['id' => $this->technician, 'name' => 'Teresa'], 'open' => 2, 'pending' => 1, 'breached' => 0],
            ['user' => ['id' => $this->otherTechnician, 'name' => 'Nicolás'], 'open' => 1, 'pending' => 0, 'breached' => 1],
        ], $data['assignees']);
    }

    #[Test]
    public function sin_tickets_abiertos_devuelve_ceros_y_ninguna_persona(): void
    {
        $this->as($this->supervisor);
        $response = $this->request('GET', '/api/v1/tickets/workload');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['unassigned' => ['open' => 0, 'pending' => 0, 'breached' => 0], 'assignees' => []], $this->data($response));
    }

    #[Test]
    public function solo_la_supervision_consulta_la_carga_de_trabajo(): void
    {
        foreach ([$this->user, $this->technician] as $userId) {
            $this->as($userId);
            $this->assertError($this->request('GET', '/api/v1/tickets/workload'), 403, 'forbidden');
        }
    }
}
