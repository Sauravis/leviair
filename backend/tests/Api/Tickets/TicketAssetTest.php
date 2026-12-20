<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Tickets;

use Leviair\Tests\Support\AssetApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Activos vinculados a tickets: quién los vincula, qué ve cada uno y que la ficha
 * de un activo nunca revele tickets que el lector no puede consultar.
 */
final class TicketAssetTest extends AssetApiTestCase
{
    #[Test]
    public function el_tecnico_vincula_y_desvincula_activos_de_un_ticket_de_su_grupo(): void
    {
        $assetId = $this->assetCreatedByAdmin(['code' => 'IMP-0001', 'type' => 'printer', 'manufacturer' => 'HP', 'model' => 'LaserJet M507']);
        $ticketId = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        self::assertTrue($this->ticket($ticketId)['allowed']['linkAssets'] ?? null);

        $response = $this->request('POST', "/api/v1/tickets/{$ticketId}/assets", ['assetId' => $assetId]);
        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $ticket = $this->data($response);
        self::assertSame([[
            'id' => $assetId,
            'code' => 'IMP-0001',
            'type' => 'printer',
            'manufacturer' => 'HP',
            'model' => 'LaserJet M507',
            'status' => 'available',
            'assignee' => null,
        ]], $ticket['assets']);
        self::assertContains('change:asset', self::activityKinds($ticket));
        self::assertSame(['field' => 'asset', 'old_value' => null, 'new_value' => 'IMP-0001', 'user_id' => $this->technician], array_slice($this->history($ticketId), -1)[0]);
        self::assertCount(1, $this->auditEntries('ticket.asset_linked'));

        // Desde el activo se ve el ticket.
        $tickets = $this->asset($assetId)['tickets'];
        self::assertIsArray($tickets);
        self::assertSame([$ticketId], array_column($tickets, 'id'));

        $this->assertError($this->request('POST', "/api/v1/tickets/{$ticketId}/assets", ['assetId' => $assetId]), 409, 'already_linked');

        $response = $this->request('DELETE', "/api/v1/tickets/{$ticketId}/assets/{$assetId}");
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame([], $this->data($response)['assets']);
        self::assertSame(['field' => 'asset', 'old_value' => 'IMP-0001', 'new_value' => null, 'user_id' => $this->technician], array_slice($this->history($ticketId), -1)[0]);
        self::assertCount(1, $this->auditEntries('ticket.asset_unlinked'));
        $this->assertError($this->request('DELETE', "/api/v1/tickets/{$ticketId}/assets/{$assetId}"), 404, 'not_found');

        // El vínculo no deja rastro en la línea de tiempo del activo.
        self::assertSame(['created:→available'], $this->assetHistory($assetId));
    }

    #[Test]
    public function el_solicitante_ve_que_equipos_tiene_su_ticket_pero_no_sus_datos_internos_ni_los_cambia(): void
    {
        $assetId = $this->assetCreatedByAdmin(['code' => 'POR-0001']);
        $this->assign($assetId, $this->otherUser);
        $ticketId = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        $this->request('POST', "/api/v1/tickets/{$ticketId}/assets", ['assetId' => $assetId]);

        $this->as($this->user);
        $ticket = $this->ticket($ticketId);
        self::assertSame([['id' => $assetId, 'code' => 'POR-0001', 'type' => 'laptop', 'manufacturer' => 'Lenovo', 'model' => 'ThinkPad T14']], $ticket['assets']);
        self::assertStringNotContainsString('Úrsula', json_encode($ticket, JSON_THROW_ON_ERROR), 'No revela a quién está asignado.');
        self::assertFalse($ticket['allowed']['linkAssets'] ?? null);

        $this->assertError($this->request('POST', "/api/v1/tickets/{$ticketId}/assets", ['assetId' => $assetId]), 403, 'forbidden');
        $this->assertError($this->request('DELETE', "/api/v1/tickets/{$ticketId}/assets/{$assetId}"), 403, 'forbidden');
    }

    #[Test]
    public function al_abrir_un_ticket_el_usuario_solo_vincula_sus_propios_equipos(): void
    {
        $mine = $this->assetCreatedByAdmin(['code' => 'POR-0001']);
        $someoneElses = $this->newAsset(['code' => 'POR-0002'])['id'];
        $free = $this->newAsset(['code' => 'POR-0003'])['id'];
        self::assertIsInt($someoneElses);
        self::assertIsInt($free);
        $this->assign($mine, $this->user);
        $this->assign($someoneElses, $this->otherUser);

        $this->as($this->user);
        $ticket = $this->openTicket(['assetIds' => [$mine]]);
        self::assertSame(['POR-0001'], array_column((array) $ticket['assets'], 'code'));
        self::assertSame('asset', array_slice($this->history((int) $ticket['id']), -1)[0]['field']);

        // Ajeno, libre o inexistente: mismo error, sin revelar cuál existe.
        foreach ([$someoneElses, $free, 999999] as $assetId) {
            $response = $this->request('POST', '/api/v1/tickets', [
                'type' => 'incident',
                'title' => 'No funciona',
                'description' => 'Detalle',
                'categoryId' => $this->category,
                'assetIds' => [$assetId],
            ]);
            $this->assertFieldError($response, 'assetIds');
            self::assertStringContainsString('Solo puedes indicar equipos que tengas asignados.', (string) $response->getBody());
        }
        $this->assertFieldError($this->request('POST', '/api/v1/tickets', ['assetIds' => 'POR-0001']), 'assetIds');
    }

    #[Test]
    public function el_soporte_con_inventario_vincula_cualquier_activo_en_servicio_al_abrir_un_ticket(): void
    {
        $free = $this->assetCreatedByAdmin(['code' => 'POR-0001']);
        $retired = $this->newAsset(['code' => 'POR-0002'])['id'];
        self::assertIsInt($retired);
        $this->assetStatus($retired, 'retired');

        $this->as($this->supervisor);
        $ticket = $this->openTicket(['requesterId' => $this->user, 'assetIds' => [$free]]);
        self::assertSame(['POR-0001'], array_column((array) $ticket['assets'], 'code'));

        $this->assertFieldError($this->request('POST', '/api/v1/tickets', ['assetIds' => [$retired]]), 'assetIds');
        $this->assertFieldError($this->request('POST', '/api/v1/tickets', ['assetIds' => range(1, 11)]), 'assetIds');
    }

    #[Test]
    public function la_ficha_del_activo_solo_muestra_los_tickets_que_el_lector_puede_ver(): void
    {
        $n2Category = $this->createCategory('Servidores', $this->groupN2);
        $assetId = $this->assetCreatedByAdmin(['code' => 'SRV-0001', 'type' => 'server']);
        $n1Ticket = $this->ticketOpenedBy($this->user, ['title' => 'Ticket visible para N1']);
        $n2Ticket = $this->ticketOpenedBy($this->otherUser, ['title' => 'Ticket confidencial de N2', 'categoryId' => $n2Category]);

        $this->as($this->supervisor);
        foreach ([$n1Ticket, $n2Ticket] as $ticketId) {
            self::assertSame(201, $this->request('POST', "/api/v1/tickets/{$ticketId}/assets", ['assetId' => $assetId])->getStatusCode());
        }
        self::assertEqualsCanonicalizing([$n1Ticket, $n2Ticket], array_column((array) $this->asset($assetId)['tickets'], 'id'));

        $this->as($this->technician);
        $response = $this->request('GET', "/api/v1/assets/{$assetId}");
        self::assertSame([$n1Ticket], array_column((array) $this->data($response)['tickets'], 'id'));
        self::assertStringNotContainsString('confidencial', (string) $response->getBody());

        $this->as($this->otherTechnician);
        self::assertSame([$n2Ticket], array_column((array) $this->asset($assetId)['tickets'], 'id'));
    }

    #[Test]
    public function no_se_vincula_en_tickets_ajenos_cerrados_ni_con_activos_retirados(): void
    {
        $assetId = $this->assetCreatedByAdmin();
        $retired = $this->newAsset()['id'];
        self::assertIsInt($retired);
        $this->assetStatus($retired, 'retired');
        $ticketId = $this->ticketOpenedBy($this->user);

        // Técnico de otro grupo: el ticket no existe para él.
        $this->as($this->otherTechnician);
        $this->assertError($this->request('POST', "/api/v1/tickets/{$ticketId}/assets", ['assetId' => $assetId]), 404, 'not_found');
        $this->assertError($this->request('DELETE', "/api/v1/tickets/{$ticketId}/assets/{$assetId}"), 404, 'not_found');

        $this->as($this->technician);
        $this->assertError($this->request('POST', "/api/v1/tickets/{$ticketId}/assets", ['assetId' => $retired]), 409, 'asset_retired');
        $this->assertFieldError($this->request('POST', "/api/v1/tickets/{$ticketId}/assets", ['assetId' => 999999]), 'assetId');
        $this->assertFieldError($this->request('POST', "/api/v1/tickets/{$ticketId}/assets", []), 'assetId');
        $this->assertError($this->request('POST', '/api/v1/tickets/999999/assets', ['assetId' => $assetId]), 404, 'not_found');

        // Cerrado: ya no admite cambios.
        $this->pdo->prepare("UPDATE tickets SET status = 'closed' WHERE id = ?")->execute([$ticketId]);
        $this->assertError($this->request('POST', "/api/v1/tickets/{$ticketId}/assets", ['assetId' => $assetId]), 409, 'ticket_closed');
        self::assertFalse($this->ticket($ticketId)['allowed']['linkAssets'] ?? null);
    }

    #[Test]
    public function un_ticket_admite_como_maximo_diez_activos(): void
    {
        $this->as($this->admin);
        $ids = [];
        for ($i = 0; $i < 11; ++$i) {
            $ids[] = $this->newAsset()['id'];
        }
        $ticketId = $this->ticketOpenedBy($this->user);

        $this->as($this->technician);
        foreach (array_slice($ids, 0, 10) as $assetId) {
            self::assertSame(201, $this->request('POST', "/api/v1/tickets/{$ticketId}/assets", ['assetId' => $assetId])->getStatusCode());
        }
        $this->assertError($this->request('POST', "/api/v1/tickets/{$ticketId}/assets", ['assetId' => $ids[10]]), 409, 'too_many_assets');
    }
}
