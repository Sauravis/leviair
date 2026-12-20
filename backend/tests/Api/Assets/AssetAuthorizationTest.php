<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Assets;

use Leviair\Tests\Support\AssetApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Permisos del inventario aplicados en la API (no solo en la interfaz).
 */
final class AssetAuthorizationTest extends AssetApiTestCase
{
    #[Test]
    public function un_usuario_solo_consulta_sus_equipos(): void
    {
        $id = $this->assetCreatedByAdmin();
        $this->as($this->user);

        self::assertSame(200, $this->request('GET', '/api/v1/assets/mine')->getStatusCode());
        foreach ([
            ['GET', '/api/v1/assets'],
            ['GET', '/api/v1/assets/catalog'],
            ['GET', "/api/v1/assets/{$id}"],
            ['GET', '/api/v1/assets/assignable-users'],
            ['POST', '/api/v1/assets'],
            ['PATCH', "/api/v1/assets/{$id}"],
            ['POST', "/api/v1/assets/{$id}/assign"],
            ['POST', "/api/v1/assets/{$id}/return"],
            ['POST', "/api/v1/assets/{$id}/status"],
            ['GET', '/api/v1/asset-categories'],
            ['POST', '/api/v1/locations'],
            ['DELETE', "/api/v1/locations/{$this->location}"],
        ] as [$method, $path]) {
            $this->assertError($this->request($method, $path, $method === 'GET' ? null : ['status' => 'in_repair', 'userId' => $this->user]), 403, 'forbidden');
        }
    }

    #[Test]
    public function el_tecnico_consulta_y_registra_reparaciones_pero_no_gestiona_el_inventario(): void
    {
        $id = $this->assetCreatedByAdmin();
        $this->as($this->technician);

        self::assertSame(200, $this->request('GET', '/api/v1/assets')->getStatusCode());
        self::assertSame(200, $this->request('GET', "/api/v1/assets/{$id}")->getStatusCode());
        self::assertSame(200, $this->assetStatus($id, 'in_repair')->getStatusCode());

        $this->assertError($this->request('POST', '/api/v1/assets', $this->assetPayload()), 403, 'forbidden');
        $this->assertError($this->request('PATCH', "/api/v1/assets/{$id}", ['model' => 'Otro']), 403, 'forbidden');
        $this->assertError($this->assign($id, $this->user), 403, 'forbidden');
        $this->assertError($this->returnAsset($id), 403, 'forbidden');
        $this->assertError($this->assetStatus($id, 'retired'), 403, 'forbidden');
        $this->assertError($this->request('GET', '/api/v1/locations'), 403, 'forbidden');

        self::assertSame('in_repair', $this->asset($id)['status']);
        self::assertSame(['id' => $this->technician, 'name' => 'Teresa'], $this->asset($id)['history'][0]['author'] ?? null);
    }

    #[Test]
    public function la_supervision_gestiona_el_inventario_pero_no_sus_catalogos(): void
    {
        $this->as($this->supervisor);

        $asset = $this->newAsset();
        self::assertSame(200, $this->assign((int) $asset['id'], $this->user)->getStatusCode());
        self::assertSame(200, $this->request('PATCH', "/api/v1/assets/{$asset['id']}", ['model' => 'Otro'])->getStatusCode());

        $this->assertError($this->request('GET', '/api/v1/asset-categories'), 403, 'forbidden');
        $this->assertError($this->request('POST', '/api/v1/locations', ['name' => 'Nueva']), 403, 'forbidden');
    }

    #[Test]
    public function sin_sesion_o_sin_token_csrf_no_se_accede(): void
    {
        $this->assertError($this->request('GET', '/api/v1/assets/mine'), 401, 'unauthenticated');
        $this->assertError($this->request('GET', '/api/v1/assets'), 401, 'unauthenticated');

        $this->as($this->admin);
        $this->forgetCsrfToken();
        $this->assertError($this->request('POST', '/api/v1/assets', $this->assetPayload()), 403, 'csrf_token_invalid');
        $this->assertError($this->request('POST', '/api/v1/locations', ['name' => 'Nueva']), 403, 'csrf_token_invalid');
    }

    #[Test]
    public function un_permiso_retirado_del_rol_deja_de_valer_al_momento(): void
    {
        $id = $this->assetCreatedByAdmin();
        $this->as($this->supervisor);
        $this->asset($id);

        // Los permisos se leen de la base de datos en cada petición: no dependen del nombre del rol.
        $this->pdo->exec(
            "DELETE rp FROM role_permission rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
             WHERE r.code = 'supervisor' AND p.code IN ('assets.view', 'assets.manage')",
        );

        $this->assertError($this->request('GET', "/api/v1/assets/{$id}"), 403, 'forbidden');
        $this->assertError($this->assign($id, $this->user), 403, 'forbidden');
    }
}
