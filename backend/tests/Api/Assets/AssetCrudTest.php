<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Assets;

use Leviair\Tests\Support\AssetApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class AssetCrudTest extends AssetApiTestCase
{
    #[Test]
    public function la_administracion_da_de_alta_un_activo_disponible_con_su_historial(): void
    {
        $this->as($this->admin);

        $asset = $this->newAsset([
            'code' => ' por-9001 ',
            'serialNumber' => 'PF4XK2L9',
            'description' => 'Portátil de la persona responsable de nóminas.',
            'purchaseDate' => '2026-03-12',
            'supplier' => 'Distribuciones del Norte',
            'cost' => 1249.5,
            'warrantyEnd' => '2029-03-12',
            'notes' => 'Con base de conexión USB-C.',
        ]);

        self::assertSame('POR-9001', $asset['code']);
        self::assertSame('available', $asset['status']);
        self::assertNull($asset['assignee']);
        self::assertSame(1249.5, $asset['cost']);
        self::assertSame('2026-03-12', $asset['purchaseDate']);
        self::assertSame('2029-03-12', $asset['warrantyEnd']);
        self::assertSame(['id' => $this->admin, 'name' => 'Ana'], $asset['createdBy']);
        self::assertIsArray($asset['location']);
        self::assertSame($this->location, $asset['location']['id']);
        self::assertSame([], $asset['assignments']);
        self::assertSame([], $asset['tickets']);
        self::assertSame(['edit' => true, 'assign' => true, 'return' => false, 'statuses' => ['in_repair', 'retired']], $asset['allowed']);

        self::assertIsInt($asset['id']);
        self::assertSame(['created:→available'], $this->assetHistory($asset['id']));
        $audit = $this->auditEntries('asset.created');
        self::assertCount(1, $audit);
        self::assertSame($this->admin, (int) $audit[0]['user_id']);
        self::assertStringNotContainsString('base de conexión', (string) $audit[0]['new_values'], 'Los textos largos no van a la auditoría.');
    }

    #[Test]
    public function valida_los_datos_obligatorios_y_su_formato(): void
    {
        $this->as($this->admin);

        $response = $this->request('POST', '/api/v1/assets', []);
        foreach (['code', 'type', 'categoryId', 'manufacturer', 'model'] as $field) {
            $this->assertFieldError($response, $field);
        }

        $invalid = [
            'code' => 'POR 01',
            'type' => 'tablet',
            'purchaseDate' => '2026-02-30',
            'warrantyEnd' => '31/12/2028',
            'cost' => -10,
        ];
        foreach ($invalid as $field => $value) {
            $this->assertFieldError($this->request('POST', '/api/v1/assets', $this->assetPayload([$field => $value])), $field);
        }

        $this->assertFieldError($this->request('POST', '/api/v1/assets', $this->assetPayload(['cost' => 10.005])), 'cost');
        $this->assertFieldError($this->request('POST', '/api/v1/assets', $this->assetPayload(['code' => str_repeat('A', 41)])), 'code');
        // El reloj de las pruebas está en 2026-12-20: no se puede haber comprado en el futuro.
        $this->assertFieldError($this->request('POST', '/api/v1/assets', $this->assetPayload(['purchaseDate' => '2027-01-15'])), 'purchaseDate');
        $this->assertFieldError(
            $this->request('POST', '/api/v1/assets', $this->assetPayload(['purchaseDate' => '2026-05-01', 'warrantyEnd' => '2026-04-30'])),
            'warrantyEnd',
        );

        $count = $this->pdo->query('SELECT COUNT(*) FROM assets');
        self::assertNotFalse($count);
        self::assertSame(0, (int) $count->fetchColumn());
    }

    #[Test]
    public function rechaza_codigos_de_inventario_y_numeros_de_serie_duplicados(): void
    {
        $this->as($this->admin);
        $this->newAsset(['code' => 'POR-0001', 'serialNumber' => 'ABC123']);
        $other = $this->newAsset(['code' => 'POR-0002', 'serialNumber' => 'XYZ789']);

        // Sin distinguir mayúsculas.
        $this->assertFieldError($this->request('POST', '/api/v1/assets', $this->assetPayload(['code' => 'por-0001'])), 'code');
        $this->assertFieldError($this->request('POST', '/api/v1/assets', $this->assetPayload(['serialNumber' => 'abc123'])), 'serialNumber');

        // También al editar; conservar el propio no es un duplicado.
        $this->assertFieldError($this->request('PATCH', "/api/v1/assets/{$other['id']}", ['code' => 'POR-0001']), 'code');
        $this->assertFieldError($this->request('PATCH', "/api/v1/assets/{$other['id']}", ['serialNumber' => 'ABC123']), 'serialNumber');
        self::assertSame(200, $this->request('PATCH', "/api/v1/assets/{$other['id']}", ['code' => 'POR-0002', 'serialNumber' => 'XYZ789'])->getStatusCode());

        // Sin número de serie no hay conflicto (es opcional).
        $this->newAsset(['serialNumber' => null]);
        $this->newAsset(['serialNumber' => null]);
    }

    #[Test]
    public function edita_parcialmente_y_registra_cada_cambio(): void
    {
        $id = $this->assetCreatedByAdmin(['model' => 'ThinkPad T14', 'cost' => 1000]);

        $response = $this->request('PATCH', "/api/v1/assets/{$id}", [
            'model' => 'ThinkPad T14 Gen 5',
            'locationId' => $this->store,
            'cost' => 999.5,
            'notes' => 'Teclado sustituido.',
        ]);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $asset = $this->data($response);

        self::assertSame('ThinkPad T14 Gen 5', $asset['model']);
        self::assertSame(999.5, $asset['cost']);
        self::assertSame('Teclado sustituido.', $asset['notes']);
        self::assertSame('Lenovo', $asset['manufacturer'], 'Lo que no se envía no cambia.');

        $history = $this->assetHistory($id);
        self::assertSame('model:ThinkPad T14→ThinkPad T14 Gen 5', $history[1]);
        self::assertStringStartsWith('location:Planta 2', $history[2]);
        self::assertStringContainsString('→Almacén', $history[2]);
        self::assertSame(['cost:1000.00→999.50', 'notes:→'], array_slice($history, 3));
        self::assertCount(1, $this->auditEntries('asset.updated'));

        // Sin cambios reales no hay historial nuevo.
        $this->request('PATCH', "/api/v1/assets/{$id}", ['model' => 'ThinkPad T14 Gen 5', 'cost' => 999.50]);
        self::assertCount(5, $this->assetHistory($id));
        self::assertCount(1, $this->auditEntries('asset.updated'));
    }

    #[Test]
    public function el_estado_y_el_responsable_no_se_cambian_editando(): void
    {
        $id = $this->assetCreatedByAdmin();

        $this->assertFieldError($this->request('PATCH', "/api/v1/assets/{$id}", ['status' => 'retired']), 'status');
        $this->assertFieldError($this->request('PATCH', "/api/v1/assets/{$id}", ['assigneeId' => $this->user]), 'assigneeId');
        $this->assertFieldError($this->request('PATCH', "/api/v1/assets/{$id}", ['manufacturer' => '']), 'manufacturer');

        self::assertSame('available', $this->asset($id)['status']);
    }

    #[Test]
    public function un_activo_retirado_ya_no_admite_cambios(): void
    {
        $id = $this->assetCreatedByAdmin();
        self::assertSame(200, $this->assetStatus($id, 'retired')->getStatusCode());

        $asset = $this->asset($id);
        self::assertSame('retired', $asset['status']);
        self::assertIsString($asset['retiredAt']);
        self::assertSame(['edit' => false, 'assign' => false, 'return' => false, 'statuses' => []], $asset['allowed']);

        $this->assertError($this->request('PATCH', "/api/v1/assets/{$id}", ['model' => 'Otro']), 409, 'asset_retired');
        $this->assertError($this->assign($id, $this->user), 409, 'asset_retired');
        $this->assertError($this->assetStatus($id, 'in_repair'), 409, 'asset_retired');
        $this->assertError($this->assetStatus($id, 'retired'), 409, 'asset_retired');
    }

    #[Test]
    public function solo_admite_categorias_y_ubicaciones_activas_y_existentes(): void
    {
        $inactiveCategory = $this->createCatalogItem('asset_categories', 'Antigua', active: false);
        $inactiveLocation = $this->createCatalogItem('locations', 'Sede cerrada', active: false);
        $this->as($this->admin);

        $this->assertFieldError($this->request('POST', '/api/v1/assets', $this->assetPayload(['categoryId' => $inactiveCategory])), 'categoryId');
        $this->assertFieldError($this->request('POST', '/api/v1/assets', $this->assetPayload(['categoryId' => 999999])), 'categoryId');
        $this->assertFieldError($this->request('POST', '/api/v1/assets', $this->assetPayload(['locationId' => $inactiveLocation])), 'locationId');
        $this->assertFieldError($this->request('POST', '/api/v1/assets', $this->assetPayload(['locationId' => 999999])), 'locationId');

        // Si la ubicación se desactiva después, el activo la conserva y se sigue pudiendo editar.
        $asset = $this->newAsset(['locationId' => $this->location]);
        $this->pdo->prepare('UPDATE locations SET is_active = 0 WHERE id = ?')->execute([$this->location]);
        $response = $this->request('PATCH', "/api/v1/assets/{$asset['id']}", ['model' => 'Otro modelo', 'locationId' => $this->location]);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        // Sin ubicación también es válido.
        self::assertNull($this->data($this->request('PATCH', "/api/v1/assets/{$asset['id']}", ['locationId' => null]))['location']);
    }

    #[Test]
    public function lista_con_busqueda_filtros_orden_y_paginacion(): void
    {
        $this->as($this->admin);
        $laptop = $this->newAsset(['code' => 'POR-0100', 'serialNumber' => 'BUSCAME-1', 'warrantyEnd' => '2028-01-01']);
        $monitor = $this->newAsset(['code' => 'MON-0100', 'type' => 'monitor', 'manufacturer' => 'Dell', 'model' => 'P2423D', 'locationId' => $this->store, 'warrantyEnd' => '2027-01-01']);
        $retired = $this->newAsset(['code' => 'POR-0099', 'warrantyEnd' => null]);
        $this->assetStatus((int) $retired['id'], 'retired');
        $this->assign((int) $laptop['id'], $this->user);

        $codes = function (string $query): array {
            $response = $this->request('GET', '/api/v1/assets' . $query);
            self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

            return array_column($this->data($response), 'code');
        };

        self::assertSame(['MON-0100', 'POR-0099', 'POR-0100'], $codes(''));
        self::assertSame(['POR-0100'], $codes('?search=buscame'));
        self::assertSame(['MON-0100'], $codes('?search=P2423'));
        self::assertSame(['MON-0100'], $codes('?type=monitor'));
        self::assertSame(['POR-0099'], $codes('?status=retired'));
        self::assertSame(['MON-0100', 'POR-0100'], $codes('?status=in_service'));
        self::assertSame(['MON-0100'], $codes("?locationId={$this->store}"));
        self::assertSame(['POR-0100'], $codes("?assigneeId={$this->user}"));
        self::assertSame(['MON-0100', 'POR-0099', 'POR-0100'], $codes("?categoryId={$this->assetCategory}"));
        self::assertSame(['MON-0100', 'POR-0100', 'POR-0099'], $codes('?sort=warranty'));
        // Valores no válidos se ignoran.
        self::assertCount(3, $codes('?status=roto&type=nave&sort=DROP'));

        $page = $this->request('GET', '/api/v1/assets?perPage=2&page=2');
        self::assertSame(['page' => 2, 'perPage' => 2, 'total' => 3, 'totalPages' => 2], $this->json($page)['meta']);
        self::assertSame(['POR-0100'], array_column($this->data($page), 'code'));

        $first = $this->data($this->request('GET', '/api/v1/assets?search=POR-0100'))[0];
        self::assertIsArray($first);
        self::assertSame(['id' => $this->user, 'name' => 'Ulises'], $first['assignee']);
        self::assertArrayNotHasKey('cost', $first, 'El listado no incluye datos económicos.');
    }

    #[Test]
    public function el_catalogo_ofrece_tipos_estados_y_solo_lo_activo(): void
    {
        $inactive = $this->createCatalogItem('locations', 'Cerrada', active: false);
        $this->as($this->technician);

        $catalog = $this->data($this->request('GET', '/api/v1/assets/catalog'));

        self::assertSame(['laptop', 'desktop', 'monitor', 'printer', 'phone', 'server', 'peripheral', 'other'], $catalog['types']);
        self::assertSame(['available', 'assigned', 'in_repair', 'retired'], $catalog['statuses']);
        self::assertIsArray($catalog['locations']);
        $locationIds = array_column($catalog['locations'], 'id');
        self::assertContains($this->location, $locationIds);
        self::assertNotContains($inactive, $locationIds);
        self::assertIsArray($catalog['categories']);
        self::assertContains($this->assetCategory, array_column($catalog['categories'], 'id'));
    }

    #[Test]
    public function un_activo_inexistente_responde_404(): void
    {
        $this->as($this->admin);

        $this->assertError($this->request('GET', '/api/v1/assets/999999'), 404, 'not_found');
        $this->assertError($this->request('PATCH', '/api/v1/assets/999999', ['model' => 'X']), 404, 'not_found');
        $this->assertError($this->assign(999999, $this->user), 404, 'not_found');
        $this->assertError($this->returnAsset(999999), 404, 'not_found');
        $this->assertError($this->assetStatus(999999, 'retired'), 404, 'not_found');
    }
}
