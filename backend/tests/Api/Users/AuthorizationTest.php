<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Users;

use Leviair\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Matriz de permisos por rol en los endpoints de la fase 1.
 */
final class AuthorizationTest extends ApiTestCase
{
    /**
     * @return iterable<string, array{string, string, string, array<string, mixed>|null, array<string, int>}>
     */
    public static function matriz(): iterable
    {
        // [método, ruta, descripción, cuerpo, código esperado por rol]
        $readUsers = ['user' => 403, 'technician' => 403, 'supervisor' => 200, 'admin' => 200];
        $manage = ['user' => 403, 'technician' => 403, 'supervisor' => 403, 'admin' => 201];

        yield 'listar usuarios' => ['GET', '/api/v1/users', '', null, $readUsers];
        yield 'listar roles' => ['GET', '/api/v1/roles', '', null, $readUsers];
        yield 'listar departamentos' => ['GET', '/api/v1/departments', '', null, $readUsers];
        yield 'listar grupos' => ['GET', '/api/v1/support-groups', '', null, $readUsers];
        yield 'crear departamento' => ['POST', '/api/v1/departments', '', ['name' => 'Compras'], $manage];
        yield 'crear grupo' => ['POST', '/api/v1/support-groups', '', ['name' => 'Soporte N3'], $manage];
        yield 'crear usuario' => ['POST', '/api/v1/users', '', ['name' => 'Nuevo', 'email' => 'nuevo@leviair.test', 'role' => 'user', 'password' => 'Una.Clave.Larga.2026'], $manage];
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, int>        $expected
     */
    #[Test]
    #[DataProvider('matriz')]
    public function cada_rol_solo_accede_a_lo_que_le_corresponde(string $method, string $path, string $unused, ?array $body, array $expected): void
    {
        foreach ($expected as $role => $status) {
            $this->newBrowser();
            $this->actingAs($role);

            $response = $this->request($method, $path, $body);

            self::assertSame($status, $response->getStatusCode(), sprintf('%s %s como %s: %s', $method, $path, $role, (string) $response->getBody()));
            if ($status === 403) {
                $this->assertError($response, 403, 'forbidden');
            }
        }
    }

    #[Test]
    public function el_supervisor_ve_usuarios_pero_no_puede_modificarlos(): void
    {
        $target = $this->createUser('user');
        $this->actingAs('supervisor');

        self::assertSame(200, $this->request('GET', "/api/v1/users/{$target}")->getStatusCode());
        $this->assertError($this->request('PATCH', "/api/v1/users/{$target}", ['name' => 'Otro']), 403, 'forbidden');
        $this->assertError($this->request('PUT', "/api/v1/users/{$target}/password", ['password' => 'Una.Clave.Larga.2026']), 403, 'forbidden');
        $this->assertError($this->request('POST', "/api/v1/users/{$target}/sessions/revoke", []), 403, 'forbidden');
    }

    #[Test]
    public function el_rol_se_comprueba_en_cada_peticion_no_al_iniciar_sesion(): void
    {
        $id = $this->actingAs('admin');
        self::assertSame(200, $this->request('GET', '/api/v1/users')->getStatusCode());

        // Cambio de rol directo en BD sin tocar session_version: el permiso se recalcula igualmente.
        $this->pdo->prepare("UPDATE users SET role_id = (SELECT id FROM roles WHERE code = 'user') WHERE id = ?")->execute([$id]);

        $this->assertError($this->request('GET', '/api/v1/users'), 403, 'forbidden');
    }
}
