<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Auth;

use Leviair\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class SessionTest extends ApiTestCase
{
    #[Test]
    public function sin_sesion_las_rutas_protegidas_devuelven_401(): void
    {
        $this->assertError($this->request('GET', '/api/v1/auth/me'), 401, 'unauthenticated');
        $this->assertError($this->request('GET', '/api/v1/users'), 401, 'unauthenticated');
    }

    #[Test]
    public function me_devuelve_el_usuario_permisos_y_token_csrf(): void
    {
        $id = $this->createUser('admin');
        $login = $this->loginAs($this->emailOf($id));

        $data = $this->data($this->request('GET', '/api/v1/auth/me'));

        self::assertSame($login, $data['user']);
        self::assertIsArray($data['user']);
        self::assertSame(['asset_catalogs.manage', 'assets.manage', 'assets.repair', 'assets.view', 'audit.view', 'categories.manage', 'departments.manage', 'groups.manage', 'sla.manage', 'tickets.create', 'tickets.handle', 'tickets.view_all', 'users.manage', 'users.view'], $data['user']['permissions']);
        self::assertIsString($data['csrfToken']);
    }

    #[Test]
    public function cada_inicio_de_sesion_genera_un_identificador_nuevo(): void
    {
        $email = $this->emailOf($this->createUser());

        $this->loginAs($email);
        $first = $this->sessionCookie();
        $this->loginAs($email);
        $second = $this->sessionCookie();

        self::assertNotNull($first);
        self::assertNotSame($first, $second);
    }

    #[Test]
    public function un_identificador_de_sesion_inventado_no_se_acepta(): void
    {
        $this->useBrowser(['cookies' => ['leviair_test_sid' => 'identificadorinventadopor1atacante'], 'csrf' => null]);

        $response = $this->request('GET', '/api/v1/auth/me');

        $this->assertError($response, 401, 'unauthenticated');
        self::assertStringContainsString('Max-Age=0', $response->getHeaderLine('Set-Cookie'));
    }

    #[Test]
    public function cerrar_sesion_destruye_la_sesion_y_borra_la_cookie(): void
    {
        $this->actingAs('user');
        $stolen = $this->browser();

        $response = $this->request('POST', '/api/v1/auth/logout', []);

        self::assertSame(204, $response->getStatusCode());
        self::assertStringContainsString('Max-Age=0', $response->getHeaderLine('Set-Cookie'));
        $this->assertError($this->request('GET', '/api/v1/auth/me'), 401, 'unauthenticated');

        // Reutilizar la cookie antigua tampoco sirve: la sesión ya no existe en el servidor.
        $this->useBrowser($stolen);
        $this->assertError($this->request('GET', '/api/v1/auth/me'), 401, 'unauthenticated');
    }

    #[Test]
    public function la_sesion_caduca_por_inactividad(): void
    {
        $this->actingAs('user');

        $this->clock->advance(1700);
        self::assertSame(200, $this->request('GET', '/api/v1/auth/me')->getStatusCode());

        // La actividad anterior renovó el plazo: 1700 s más siguen dentro.
        $this->clock->advance(1700);
        self::assertSame(200, $this->request('GET', '/api/v1/auth/me')->getStatusCode());

        $this->clock->advance(1801);
        $response = $this->request('GET', '/api/v1/auth/me');
        $this->assertError($response, 401, 'session_expired');
        self::assertStringContainsString('Max-Age=0', $response->getHeaderLine('Set-Cookie'));
    }

    #[Test]
    public function la_sesion_caduca_a_las_diez_horas_aunque_haya_actividad(): void
    {
        $this->actingAs('user');

        for ($elapsed = 0; $elapsed < 36000; $elapsed += 1500) {
            $this->clock->advance(1500);
            $this->request('GET', '/api/v1/auth/me');
        }
        $this->clock->advance(1);

        $this->assertError($this->request('GET', '/api/v1/auth/me'), 401, 'session_expired');
    }

    #[Test]
    public function session_version_se_comprueba_en_cada_peticion(): void
    {
        $id = $this->actingAs('user');
        self::assertSame(200, $this->request('GET', '/api/v1/auth/me')->getStatusCode());

        // Cualquier cambio de session_version en la base de datos invalida la sesión al momento.
        $this->pdo->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = ?')->execute([$id]);

        $this->assertError($this->request('GET', '/api/v1/auth/me'), 401, 'session_expired');
    }

    #[Test]
    public function desactivar_al_usuario_invalida_su_sesion(): void
    {
        $id = $this->actingAs('user');

        $this->pdo->prepare('UPDATE users SET is_active = 0 WHERE id = ?')->execute([$id]);

        $this->assertError($this->request('GET', '/api/v1/auth/me'), 401, 'session_expired');
    }

    #[Test]
    public function las_peticiones_que_modifican_exigen_token_csrf(): void
    {
        $this->actingAs('admin');
        $token = $this->browser()['csrf'];
        $this->forgetCsrfToken();

        $this->assertError($this->request('POST', '/api/v1/departments', ['name' => 'Compras']), 403, 'csrf_token_invalid');
        $this->assertError($this->request('POST', '/api/v1/departments', ['name' => 'Compras'], ['X-CSRF-Token' => str_repeat('0', 64)]), 403, 'csrf_token_invalid');

        self::assertSame(201, $this->request('POST', '/api/v1/departments', ['name' => 'Compras'], ['X-CSRF-Token' => (string) $token])->getStatusCode());
    }

    #[Test]
    public function el_token_csrf_de_otra_sesion_no_sirve(): void
    {
        $this->actingAs('admin');
        $otherToken = $this->browser()['csrf'];

        $this->newBrowser();
        $this->actingAs('admin');

        $response = $this->request('POST', '/api/v1/departments', ['name' => 'Compras'], ['X-CSRF-Token' => (string) $otherToken]);

        $this->assertError($response, 403, 'csrf_token_invalid');
    }
}
