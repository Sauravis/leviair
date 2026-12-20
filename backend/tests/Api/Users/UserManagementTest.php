<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Users;

use Leviair\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class UserManagementTest extends ApiTestCase
{
    private const string NEW_PASSWORD = 'Clave.De.Alta.2026';

    #[Test]
    public function crea_un_usuario_con_departamento_y_grupos(): void
    {
        $adminId = $this->actingAs('admin');
        $department = $this->createDepartment('Sistemas');
        $group = $this->createGroup('Soporte N1');

        $response = $this->request('POST', '/api/v1/users', [
            'name' => '  Teresa Técnica  ',
            'email' => 'Teresa@Leviair.TEST',
            'role' => 'technician',
            'password' => self::NEW_PASSWORD,
            'departmentId' => $department,
            'groupIds' => [$group],
            'phone' => '600 000 000',
        ]);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $user = $this->data($response);
        self::assertSame('Teresa Técnica', $user['name']);
        self::assertSame('teresa@leviair.test', $user['email']);
        self::assertSame(['code' => 'technician', 'name' => 'Técnico'], $user['role']);
        self::assertSame(['id' => $department, 'name' => 'Sistemas'], $user['department']);
        self::assertSame([['id' => $group, 'name' => 'Soporte N1']], $user['groups']);
        self::assertTrue($user['isActive']);
        self::assertArrayNotHasKey('passwordHash', $user);
        self::assertStringNotContainsString('password', (string) $response->getBody());

        $audit = $this->auditEntries('user.created');
        self::assertCount(1, $audit);
        self::assertSame($adminId, $audit[0]['user_id']);
        self::assertStringNotContainsString(self::NEW_PASSWORD, (string) $audit[0]['new_values']);

        // El nuevo usuario puede iniciar sesión.
        $this->newBrowser();
        $this->loginAs('teresa@leviair.test', self::NEW_PASSWORD);
    }

    #[Test]
    public function valida_los_datos_del_alta(): void
    {
        $this->actingAs('admin');
        $existing = $this->emailOf($this->createUser());

        $response = $this->request('POST', '/api/v1/users', [
            'name' => '',
            'email' => $existing,
            'role' => 'superusuario',
            'password' => 'corta',
            'departmentId' => 999999,
        ]);

        foreach (['name', 'email', 'role', 'password', 'departmentId'] as $field) {
            $this->assertFieldError($response, $field);
        }
    }

    #[Test]
    public function un_usuario_final_no_puede_pertenecer_a_grupos_de_soporte(): void
    {
        $this->actingAs('admin');
        $group = $this->createGroup('Soporte N1');

        $response = $this->request('POST', '/api/v1/users', [
            'name' => 'Ulises', 'email' => 'ulises@leviair.test', 'role' => 'user', 'password' => self::NEW_PASSWORD, 'groupIds' => [$group],
        ]);

        $this->assertFieldError($response, 'groupIds');
    }

    #[Test]
    public function lista_con_busqueda_filtros_y_paginacion(): void
    {
        $this->actingAs('admin');
        $this->createUser('technician', ['name' => 'Alicia Técnica', 'email' => 'alicia@leviair.test']);
        $this->createUser('technician', ['name' => 'Bruno Técnico', 'email' => 'bruno@leviair.test', 'active' => false]);
        $this->createUser('user', ['name' => 'Carla Usuaria', 'email' => 'carla@leviair.test']);

        $byRole = $this->json($this->request('GET', '/api/v1/users?role=technician'));
        self::assertSame(['Alicia Técnica', 'Bruno Técnico'], array_column($this->listOf($byRole), 'name'));

        $active = $this->json($this->request('GET', '/api/v1/users?role=technician&active=true'));
        self::assertSame(['Alicia Técnica'], array_column($this->listOf($active), 'name'));

        $search = $this->json($this->request('GET', '/api/v1/users?search=carla'));
        self::assertSame(['Carla Usuaria'], array_column($this->listOf($search), 'name'));

        $wildcard = $this->json($this->request('GET', '/api/v1/users?search=%25'));
        self::assertSame([], $this->listOf($wildcard), 'Los comodines de LIKE se tratan como texto literal.');

        $page = $this->json($this->request('GET', '/api/v1/users?perPage=2&page=2'));
        self::assertSame(['page' => 2, 'perPage' => 2, 'total' => 4, 'totalPages' => 2], $page['meta']);
        self::assertCount(2, $this->listOf($page));
    }

    #[Test]
    public function muestra_un_usuario_o_404(): void
    {
        $this->actingAs('admin');
        $id = $this->createUser('user', ['name' => 'Carla']);

        self::assertSame('Carla', $this->data($this->request('GET', "/api/v1/users/{$id}"))['name']);
        $this->assertError($this->request('GET', '/api/v1/users/999999'), 404, 'not_found');
    }

    #[Test]
    public function actualiza_parcialmente_y_registra_la_auditoria(): void
    {
        $this->actingAs('admin');
        $department = $this->createDepartment('Finanzas');
        $id = $this->createUser('user', ['name' => 'Carla', 'email' => 'carla@leviair.test']);

        $response = $this->request('PATCH', "/api/v1/users/{$id}", ['name' => 'Carla Gómez', 'departmentId' => $department]);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $user = $this->data($response);
        self::assertSame('Carla Gómez', $user['name']);
        self::assertSame('carla@leviair.test', $user['email']);
        self::assertSame(['id' => $department, 'name' => 'Finanzas'], $user['department']);

        $quitarDepartamento = $this->data($this->request('PATCH', "/api/v1/users/{$id}", ['departmentId' => null]));
        self::assertNull($quitarDepartamento['department']);

        $audit = $this->auditEntries('user.updated');
        self::assertCount(2, $audit);
        self::assertSame('Carla', json_decode((string) $audit[0]['old_values'], true)['name'] ?? null);
        self::assertSame('Carla Gómez', json_decode((string) $audit[0]['new_values'], true)['name'] ?? null);
    }

    #[Test]
    public function cambiar_el_rol_revoca_las_sesiones_del_usuario(): void
    {
        $targetEmail = 'tecnico@leviair.test';
        $target = $this->createUser('technician', ['email' => $targetEmail]);
        $this->loginAs($targetEmail);
        $targetBrowser = $this->browser();

        $this->newBrowser();
        $this->actingAs('admin');
        $response = $this->request('PATCH', "/api/v1/users/{$target}", ['role' => 'supervisor']);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        $this->useBrowser($targetBrowser);
        $this->assertError($this->request('GET', '/api/v1/auth/me'), 401, 'session_expired');
    }

    #[Test]
    public function pasar_a_rol_usuario_quita_los_grupos(): void
    {
        $this->actingAs('admin');
        $target = $this->createUser('technician');
        $this->createGroup('Soporte N1', $target);

        $user = $this->data($this->request('PATCH', "/api/v1/users/{$target}", ['role' => 'user']));

        self::assertSame([], $user['groups']);
    }

    #[Test]
    public function desactivar_revoca_las_sesiones_del_usuario(): void
    {
        $target = $this->createUser('user', ['email' => 'carla@leviair.test']);
        $this->loginAs('carla@leviair.test');
        $targetBrowser = $this->browser();

        $this->newBrowser();
        $this->actingAs('admin');
        self::assertFalse($this->data($this->request('PATCH', "/api/v1/users/{$target}", ['isActive' => false]))['isActive']);

        $this->useBrowser($targetBrowser);
        $this->assertError($this->request('GET', '/api/v1/auth/me'), 401, 'session_expired');
    }

    #[Test]
    public function un_administrador_no_puede_desactivarse_ni_cambiarse_el_rol(): void
    {
        $self = $this->actingAs('admin');
        $this->createUser('admin');

        $this->assertFieldError($this->request('PATCH', "/api/v1/users/{$self}", ['isActive' => false]), 'isActive');
        $this->assertFieldError($this->request('PATCH', "/api/v1/users/{$self}", ['role' => 'user']), 'role');
    }

    #[Test]
    public function no_se_puede_dejar_la_plataforma_sin_administradores_activos(): void
    {
        // Defensa en profundidad: con las reglas actuales solo un admin gestiona usuarios y no
        // puede degradarse a sí mismo. Se simula un rol no administrador con users.manage.
        $this->pdo->exec("INSERT INTO role_permission (role_id, permission_id)
            SELECT r.id, p.id FROM roles r, permissions p WHERE r.code = 'supervisor' AND p.code = 'users.manage'");
        $this->pdo->exec("UPDATE users SET is_active = 0 WHERE role_id = (SELECT id FROM roles WHERE code = 'admin')");
        $onlyAdmin = $this->createUser('admin');
        $this->actingAs('supervisor');

        $this->assertError($this->request('PATCH', "/api/v1/users/{$onlyAdmin}", ['role' => 'user']), 409, 'last_admin');
        $this->assertError($this->request('PATCH', "/api/v1/users/{$onlyAdmin}", ['isActive' => false]), 409, 'last_admin');

        // Con un segundo administrador activo, sí se permite.
        $this->createUser('admin');
        self::assertSame(200, $this->request('PATCH', "/api/v1/users/{$onlyAdmin}", ['isActive' => false])->getStatusCode());
    }

    #[Test]
    public function el_administrador_fija_la_contrasena_de_otro_usuario(): void
    {
        $target = $this->createUser('user', ['email' => 'carla@leviair.test']);
        $this->loginAs('carla@leviair.test');
        $targetBrowser = $this->browser();

        $this->newBrowser();
        $admin = $this->actingAs('admin');

        $this->assertFieldError($this->request('PUT', "/api/v1/users/{$target}/password", ['password' => 'corta']), 'password');
        self::assertSame(204, $this->request('PUT', "/api/v1/users/{$target}/password", ['password' => self::NEW_PASSWORD])->getStatusCode());
        $this->assertError($this->request('PUT', "/api/v1/users/{$admin}/password", ['password' => self::NEW_PASSWORD]), 409, 'self_action_not_allowed');

        $this->useBrowser($targetBrowser);
        $this->assertError($this->request('GET', '/api/v1/auth/me'), 401, 'session_expired');
        $this->newBrowser();
        $this->loginAs('carla@leviair.test', self::NEW_PASSWORD);
    }

    #[Test]
    public function el_administrador_revoca_las_sesiones_de_otro_usuario(): void
    {
        $target = $this->createUser('user', ['email' => 'carla@leviair.test']);
        $this->loginAs('carla@leviair.test');
        $targetBrowser = $this->browser();

        $this->newBrowser();
        $admin = $this->actingAs('admin');
        self::assertSame(204, $this->request('POST', "/api/v1/users/{$target}/sessions/revoke", [])->getStatusCode());
        $this->assertError($this->request('POST', "/api/v1/users/{$admin}/sessions/revoke", []), 409, 'self_action_not_allowed');
        self::assertCount(1, $this->auditEntries('user.sessions_revoked'));

        $this->useBrowser($targetBrowser);
        $this->assertError($this->request('GET', '/api/v1/auth/me'), 401, 'session_expired');
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<array<string, mixed>>
     */
    private function listOf(array $body): array
    {
        self::assertIsArray($body['data']);

        /** @var list<array<string, mixed>> */
        return $body['data'];
    }
}
