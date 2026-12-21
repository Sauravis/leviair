<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Users;

use Leviair\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class OrganizationTest extends ApiTestCase
{
    #[Test]
    public function gestiona_departamentos(): void
    {
        $this->actingAs('admin');

        $created = $this->data($this->request('POST', '/api/v1/departments', ['name' => 'Compras']));
        self::assertSame(['id' => $created['id'], 'name' => 'Compras', 'userCount' => 0], $created);

        $this->assertFieldError($this->request('POST', '/api/v1/departments', ['name' => 'Compras']), 'name');
        $this->assertFieldError($this->request('POST', '/api/v1/departments', ['name' => '']), 'name');

        $renamed = $this->data($this->request('PATCH', "/api/v1/departments/{$created['id']}", ['name' => 'Compras y Logística']));
        self::assertSame('Compras y Logística', $renamed['name']);

        $list = $this->data($this->request('GET', '/api/v1/departments'));
        self::assertContains('Compras y Logística', array_column($list, 'name'));

        self::assertSame(204, $this->request('DELETE', "/api/v1/departments/{$created['id']}")->getStatusCode());
        $this->assertError($this->request('PATCH', "/api/v1/departments/{$created['id']}", ['name' => 'X']), 404, 'not_found');

        self::assertCount(1, $this->auditEntries('department.created'));
        self::assertCount(1, $this->auditEntries('department.deleted'));
    }

    #[Test]
    public function no_borra_departamentos_con_usuarios(): void
    {
        $this->actingAs('admin');
        $department = $this->createDepartment('Sistemas');
        $this->createUser('user', ['departmentId' => $department]);

        $this->assertError($this->request('DELETE', "/api/v1/departments/{$department}"), 409, 'department_in_use');
    }

    #[Test]
    public function gestiona_grupos_de_soporte(): void
    {
        $this->actingAs('admin');

        $created = $this->data($this->request('POST', '/api/v1/support-groups', ['name' => 'Soporte N1', 'description' => 'Primer nivel']));
        self::assertSame(['id' => $created['id'], 'name' => 'Soporte N1', 'description' => 'Primer nivel', 'autoAssign' => false, 'memberCount' => 0], $created);

        $this->assertFieldError($this->request('POST', '/api/v1/support-groups', ['name' => 'Soporte N1']), 'name');

        $updated = $this->data($this->request('PATCH', "/api/v1/support-groups/{$created['id']}", ['name' => 'Soporte Nivel 1', 'description' => null]));
        self::assertSame('Soporte Nivel 1', $updated['name']);
        self::assertNull($updated['description']);
        self::assertFalse($updated['autoAssign'], 'Editar otros datos no cambia la asignación automática.');

        $automatic = $this->data($this->request('PATCH', "/api/v1/support-groups/{$created['id']}", ['name' => 'Soporte Nivel 1', 'autoAssign' => true]));
        self::assertTrue($automatic['autoAssign']);

        self::assertSame(204, $this->request('DELETE', "/api/v1/support-groups/{$created['id']}")->getStatusCode());
    }

    #[Test]
    public function no_borra_grupos_con_miembros(): void
    {
        $this->actingAs('admin');
        $group = $this->createGroup('Soporte N1', $this->createUser('technician'));

        $this->assertError($this->request('DELETE', "/api/v1/support-groups/{$group}"), 409, 'group_in_use');
    }

    #[Test]
    public function lista_los_roles_con_sus_permisos(): void
    {
        $this->actingAs('admin');

        $roles = $this->data($this->request('GET', '/api/v1/roles'));

        self::assertSame(['user', 'technician', 'supervisor', 'admin'], array_column($roles, 'code'));
        self::assertSame(['Usuario', 'Técnico', 'Supervisor', 'Administrador'], array_column($roles, 'name'));
        self::assertSame([
            ['tickets.create'],
            ['assets.repair', 'assets.view', 'tickets.create', 'tickets.handle'],
            ['assets.manage', 'assets.repair', 'assets.view', 'tickets.create', 'tickets.handle', 'tickets.view_all', 'users.view'],
            ['asset_catalogs.manage', 'assets.manage', 'assets.repair', 'assets.view', 'audit.view', 'categories.manage', 'departments.manage', 'groups.manage', 'sla.manage', 'tickets.create', 'tickets.handle', 'tickets.view_all', 'users.manage', 'users.view'],
        ], array_column($roles, 'permissions'));
    }
}
