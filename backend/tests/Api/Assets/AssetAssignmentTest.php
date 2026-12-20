<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Assets;

use Leviair\Tests\Support\AssetApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class AssetAssignmentTest extends AssetApiTestCase
{
    #[Test]
    public function la_supervision_entrega_un_equipo_y_el_usuario_lo_ve_en_sus_equipos(): void
    {
        $id = $this->assetCreatedByAdmin(['code' => 'POR-0001', 'cost' => 1249, 'supplier' => 'Proveedor', 'notes' => 'Interno']);
        $this->as($this->supervisor);

        $response = $this->assign($id, $this->user, ['notes' => 'Con cargador y funda.', 'locationId' => $this->store]);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $asset = $this->data($response);

        self::assertSame('assigned', $asset['status']);
        self::assertSame(['id' => $this->user, 'name' => 'Ulises'], $asset['assignee']);
        self::assertSame('2026-12-20T10:00:00Z', $asset['assignedAt']);
        self::assertIsArray($asset['location']);
        self::assertSame($this->store, $asset['location']['id']);
        self::assertIsArray($asset['assignments']);
        self::assertCount(1, $asset['assignments']);
        self::assertIsArray($asset['assignments'][0]);
        self::assertSame(['id' => $this->supervisor, 'name' => 'Sara'], $asset['assignments'][0]['assignedBy']);
        self::assertSame('Con cargador y funda.', $asset['assignments'][0]['assignNotes']);
        self::assertNull($asset['assignments'][0]['returnedAt']);

        $history = $this->assetHistory($id);
        self::assertSame(['created:→available', 'assignee:→Ulises', 'status:available→assigned'], array_slice($history, 0, 3));
        self::assertStringStartsWith('location:Planta 2', $history[3]);
        self::assertCount(1, $this->auditEntries('asset.assigned'));

        // El usuario ve su equipo, sin coste, proveedor ni observaciones internas.
        $this->as($this->user);
        $mine = $this->data($this->request('GET', '/api/v1/assets/mine'));
        self::assertCount(1, $mine);
        self::assertIsArray($mine[0]);
        self::assertSame('POR-0001', $mine[0]['code']);
        self::assertSame('assigned', $mine[0]['status']);
        self::assertSame('2026-12-20T10:00:00Z', $mine[0]['assignedAt']);
        foreach (['cost', 'supplier', 'notes', 'assignee', 'purchaseDate'] as $internal) {
            self::assertArrayNotHasKey($internal, $mine[0]);
        }

        $this->as($this->otherUser);
        self::assertSame([], $this->data($this->request('GET', '/api/v1/assets/mine')));
    }

    #[Test]
    public function el_cambio_de_responsable_cierra_la_asignacion_anterior(): void
    {
        $id = $this->assetCreatedByAdmin();
        $this->as($this->supervisor);
        $this->assign($id, $this->user);
        $this->clock->advance(2 * 86400);
        $this->as($this->supervisor);

        $response = $this->assign($id, $this->otherUser, ['notes' => 'Cambio de puesto.']);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $asset = $this->data($response);

        self::assertSame('assigned', $asset['status']);
        self::assertSame(['id' => $this->otherUser, 'name' => 'Úrsula'], $asset['assignee']);
        self::assertIsArray($asset['assignments']);
        self::assertCount(2, $asset['assignments']);
        [$current, $previous] = $asset['assignments'];
        self::assertIsArray($current);
        self::assertIsArray($previous);
        self::assertSame($this->otherUser, $current['user']['id'] ?? null);
        self::assertNull($current['returnedAt']);
        self::assertSame($this->user, $previous['user']['id'] ?? null);
        self::assertSame('2026-12-22T10:00:00Z', $previous['returnedAt']);
        self::assertSame('Cambio de responsable.', $previous['returnNotes']);

        self::assertContains('assignee:Ulises→Úrsula', $this->assetHistory($id));
        self::assertNotContains('status:assigned→assigned', $this->assetHistory($id));
        self::assertCount(1, $this->auditEntries('asset.reassigned'));

        // Solo una asignación abierta.
        $open = $this->pdo->prepare('SELECT COUNT(*) FROM asset_assignments WHERE asset_id = ? AND returned_at IS NULL');
        $open->execute([$id]);
        self::assertSame(1, (int) $open->fetchColumn());

        $this->as($this->user);
        self::assertSame([], $this->data($this->request('GET', '/api/v1/assets/mine')));
    }

    #[Test]
    public function la_devolucion_libera_el_equipo(): void
    {
        $id = $this->assetCreatedByAdmin();
        $this->as($this->supervisor);
        $this->assign($id, $this->user);

        $response = $this->returnAsset($id, ['notes' => 'Devuelto en buen estado.', 'locationId' => $this->store]);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $asset = $this->data($response);

        self::assertSame('available', $asset['status']);
        self::assertNull($asset['assignee']);
        self::assertNull($asset['assignedAt']);
        self::assertIsArray($asset['assignments']);
        self::assertIsArray($asset['assignments'][0]);
        self::assertSame(['id' => $this->supervisor, 'name' => 'Sara'], $asset['assignments'][0]['returnedBy']);
        self::assertSame('Devuelto en buen estado.', $asset['assignments'][0]['returnNotes']);
        self::assertContains('assignee:Ulises→', $this->assetHistory($id));
        self::assertContains('status:assigned→available', $this->assetHistory($id));
        self::assertCount(1, $this->auditEntries('asset.returned'));

        $this->assertError($this->returnAsset($id), 409, 'asset_not_assigned');
    }

    #[Test]
    public function evita_asignaciones_incompatibles_con_el_estado_o_la_persona(): void
    {
        $inactive = $this->createUser('user', ['active' => false]);
        $id = $this->assetCreatedByAdmin();
        $this->as($this->supervisor);

        $this->assertFieldError($this->assign($id, $inactive), 'userId');
        $this->assertFieldError($this->assign($id, 999999), 'userId');
        $this->assertFieldError($this->request('POST', "/api/v1/assets/{$id}/assign", []), 'userId');
        $this->assertFieldError($this->assign($id, $this->user, ['locationId' => 999999]), 'locationId');

        $this->assign($id, $this->user);
        $this->assertError($this->assign($id, $this->user), 409, 'already_assigned');

        $this->assetStatus($id, 'in_repair');
        $this->assertError($this->assign($id, $this->otherUser), 409, 'asset_not_assignable');

        // Ningún intento fallido ha dejado rastro.
        self::assertSame(['created:→available', 'assignee:→Ulises', 'status:available→assigned', 'status:assigned→in_repair'], $this->assetHistory($id));
    }

    #[Test]
    public function la_reparacion_conserva_el_responsable_y_el_equipo_vuelve_a_el(): void
    {
        $assigned = $this->assetCreatedByAdmin();
        $free = $this->newAsset()['id'];
        self::assertIsInt($free);
        $this->as($this->supervisor);
        $this->assign($assigned, $this->user);

        // La técnica registra la reparación (assets.repair).
        $this->as($this->technician);
        $asset = $this->data($this->assetStatus($assigned, 'in_repair'));
        self::assertSame('in_repair', $asset['status']);
        self::assertSame(['id' => $this->user, 'name' => 'Ulises'], $asset['assignee']);
        self::assertSame(['edit' => false, 'assign' => false, 'return' => false, 'statuses' => ['available']], $asset['allowed']);

        $this->as($this->user);
        $mine = $this->data($this->request('GET', '/api/v1/assets/mine'));
        self::assertIsArray($mine[0]);
        self::assertSame('in_repair', $mine[0]['status']);

        $this->as($this->technician);
        self::assertSame('assigned', $this->data($this->assetStatus($assigned, 'available'))['status']);

        // Sin responsable, reparado vuelve a disponible.
        $this->assetStatus($free, 'in_repair');
        self::assertSame('available', $this->data($this->assetStatus($free, 'available'))['status']);

        self::assertSame(['status:assigned→in_repair', 'status:in_repair→assigned'], array_slice($this->assetHistory($assigned), -2));
        self::assertCount(4, $this->auditEntries('asset.status_changed'));
    }

    #[Test]
    public function devolver_un_equipo_en_reparacion_lo_mantiene_en_reparacion(): void
    {
        $id = $this->assetCreatedByAdmin();
        $this->as($this->supervisor);
        $this->assign($id, $this->user);
        $this->assetStatus($id, 'in_repair');

        $asset = $this->data($this->returnAsset($id));
        self::assertSame('in_repair', $asset['status']);
        self::assertNull($asset['assignee']);
        self::assertIsArray($asset['allowed']);
        self::assertSame(['available', 'retired'], $asset['allowed']['statuses']);

        // Ahora sí se puede retirar (sin responsable).
        self::assertSame('retired', $this->data($this->assetStatus($id, 'retired'))['status']);
    }

    #[Test]
    public function retirar_exige_la_devolucion_y_permiso_de_gestion(): void
    {
        $id = $this->assetCreatedByAdmin();
        $this->as($this->supervisor);
        $this->assign($id, $this->user);

        $response = $this->assetStatus($id, 'retired');
        $this->assertError($response, 409, 'invalid_transition');
        self::assertStringContainsString('devolución', (string) $response->getBody());

        $this->as($this->technician);
        $this->assertError($this->assetStatus($id, 'retired'), 403, 'forbidden');

        $this->as($this->supervisor);
        $this->returnAsset($id);
        self::assertSame('retired', $this->data($this->assetStatus($id, 'retired'))['status']);
    }

    #[Test]
    public function rechaza_transiciones_de_estado_no_validas(): void
    {
        $id = $this->assetCreatedByAdmin();

        $this->assertError($this->assetStatus($id, 'available'), 409, 'invalid_transition');
        // «Asignado» solo con la acción de asignar.
        $this->assertFieldError($this->assetStatus($id, 'assigned'), 'status');
        $this->assertFieldError($this->assetStatus($id, 'roto'), 'status');

        $this->assetStatus($id, 'in_repair');
        $this->assertError($this->assetStatus($id, 'in_repair'), 409, 'invalid_transition');

        self::assertSame(['created:→available', 'status:available→in_repair'], $this->assetHistory($id));
    }

    #[Test]
    public function la_ficha_ofrece_a_cada_rol_solo_sus_acciones(): void
    {
        $id = $this->assetCreatedByAdmin();

        $this->as($this->supervisor);
        self::assertSame(['edit' => true, 'assign' => true, 'return' => false, 'statuses' => ['in_repair', 'retired']], $this->asset($id)['allowed']);

        $this->as($this->technician);
        self::assertSame(['edit' => false, 'assign' => false, 'return' => false, 'statuses' => ['in_repair']], $this->asset($id)['allowed']);

        $this->as($this->supervisor);
        $this->assign($id, $this->user);
        self::assertSame(['edit' => true, 'assign' => true, 'return' => true, 'statuses' => ['in_repair']], $this->asset($id)['allowed']);
    }

    #[Test]
    public function busca_personas_activas_a_las_que_entregar_un_equipo(): void
    {
        $this->createUser('user', ['name' => 'Ulpiano Inactivo', 'active' => false]);
        $this->as($this->supervisor);

        $names = array_column($this->data($this->request('GET', '/api/v1/assets/assignable-users?search=Ul')), 'name');
        self::assertContains('Ulises', $names);
        self::assertNotContains('Ulpiano Inactivo', $names);

        $this->as($this->technician);
        $this->assertError($this->request('GET', '/api/v1/assets/assignable-users?search=Ul'), 403, 'forbidden');
    }
}
