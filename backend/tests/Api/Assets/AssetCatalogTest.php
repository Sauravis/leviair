<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Assets;

use Leviair\Tests\Support\AssetApiTestCase;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Categorías de activos y ubicaciones: misma API y mismas reglas de integridad.
 */
final class AssetCatalogTest extends AssetApiTestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function catalogs(): iterable
    {
        yield 'categorías' => ['/api/v1/asset-categories', 'asset_categories', 'asset_category'];
        yield 'ubicaciones' => ['/api/v1/locations', 'locations', 'location'];
    }

    #[Test]
    #[DataProvider('catalogs')]
    public function la_administracion_crea_edita_y_borra_los_que_no_se_usan(string $path, string $table, string $entity): void
    {
        $this->as($this->admin);

        $response = $this->request('POST', $path, ['name' => 'Sede de Bilbao', 'description' => 'Gran Vía 1']);
        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $item = $this->data($response);
        self::assertSame(['name' => 'Sede de Bilbao', 'description' => 'Gran Vía 1', 'isActive' => true, 'assetCount' => 0], array_diff_key($item, ['id' => 0]));

        $this->assertFieldError($this->request('POST', $path, ['name' => 'Sede de Bilbao']), 'name');
        $this->assertFieldError($this->request('POST', $path, ['name' => '']), 'name');

        $updated = $this->data($this->request('PATCH', "{$path}/{$item['id']}", ['name' => 'Sede de Bilbao (Abando)', 'isActive' => false]));
        self::assertSame('Sede de Bilbao (Abando)', $updated['name']);
        self::assertFalse($updated['isActive']);
        self::assertSame('Gran Vía 1', $updated['description'], 'Lo que no se envía no cambia.');

        self::assertContains($item['id'], array_column($this->data($this->request('GET', $path)), 'id'), 'El listado incluye los inactivos.');

        self::assertSame(204, $this->request('DELETE', "{$path}/{$item['id']}")->getStatusCode());
        $this->assertError($this->request('DELETE', "{$path}/{$item['id']}"), 404, 'not_found');
        $this->assertError($this->request('PATCH', "{$path}/999999", ['name' => 'X']), 404, 'not_found');

        self::assertCount(1, $this->auditEntries("{$entity}.created"));
        self::assertCount(1, $this->auditEntries("{$entity}.updated"));
        self::assertCount(1, $this->auditEntries("{$entity}.deleted"));
    }

    #[Test]
    public function una_categoria_o_ubicacion_con_activos_no_se_borra_aunque_esten_retirados(): void
    {
        $id = $this->assetCreatedByAdmin();
        $this->assetStatus($id, 'retired');

        $this->assertError($this->request('DELETE', "/api/v1/locations/{$this->location}"), 409, 'catalog_in_use');
        $this->assertError($this->request('DELETE', "/api/v1/asset-categories/{$this->assetCategory}"), 409, 'catalog_in_use');

        $counts = array_column($this->data($this->request('GET', '/api/v1/locations')), 'assetCount', 'id');
        self::assertSame(1, $counts[$this->location] ?? null);
    }

    #[Test]
    public function la_base_de_datos_impide_borrar_lo_que_usa_un_activo(): void
    {
        $this->assetCreatedByAdmin();

        // Garantía final (clave foránea RESTRICT), aunque se salte la comprobación de la API.
        $this->expectException(PDOException::class);
        $this->expectExceptionMessageMatches('/foreign key constraint fails/');
        $this->pdo->prepare('DELETE FROM locations WHERE id = ?')->execute([$this->location]);
    }

    #[Test]
    public function un_catalogo_desactivado_deja_de_ofrecerse_pero_lo_conservan_sus_activos(): void
    {
        $id = $this->assetCreatedByAdmin();
        $this->request('PATCH', "/api/v1/locations/{$this->location}", ['isActive' => false]);

        self::assertNotContains($this->location, array_column((array) $this->data($this->request('GET', '/api/v1/assets/catalog'))['locations'], 'id'));
        $this->assertFieldError($this->request('POST', '/api/v1/assets', $this->assetPayload(['locationId' => $this->location])), 'locationId');

        $asset = $this->asset($id);
        self::assertIsArray($asset['location']);
        self::assertSame($this->location, $asset['location']['id']);
    }
}
