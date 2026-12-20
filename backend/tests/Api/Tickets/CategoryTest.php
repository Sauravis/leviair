<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Tickets;

use Leviair\Tests\Support\TicketApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class CategoryTest extends TicketApiTestCase
{
    #[Test]
    public function el_administrador_gestiona_las_categorias(): void
    {
        $this->actingAs('admin');

        $created = $this->request('POST', '/api/v1/ticket-categories', ['name' => 'Telefonía', 'description' => 'Móviles y fijos', 'defaultGroupId' => $this->groupN2]);
        self::assertSame(201, $created->getStatusCode(), (string) $created->getBody());
        $category = $this->data($created);
        self::assertSame(['id' => $this->groupN2, 'name' => 'Soporte N2'], $category['defaultGroup']);
        self::assertTrue($category['isActive']);
        self::assertSame(0, $category['ticketCount']);

        $updated = $this->data($this->request('PATCH', "/api/v1/ticket-categories/{$category['id']}", ['isActive' => false, 'defaultGroupId' => null]));
        self::assertFalse($updated['isActive']);
        self::assertNull($updated['defaultGroup']);
        self::assertSame('Telefonía', $updated['name']);

        self::assertSame(204, $this->request('DELETE', "/api/v1/ticket-categories/{$category['id']}")->getStatusCode());
        self::assertCount(1, $this->auditEntries('ticket_category.created'));
        self::assertCount(1, $this->auditEntries('ticket_category.updated'));
        self::assertCount(1, $this->auditEntries('ticket_category.deleted'));
    }

    #[Test]
    public function valida_los_datos(): void
    {
        $this->actingAs('admin');

        $this->assertFieldError($this->request('POST', '/api/v1/ticket-categories', ['name' => '']), 'name');
        $this->assertFieldError($this->request('POST', '/api/v1/ticket-categories', ['name' => 'Nueva', 'defaultGroupId' => 999999]), 'defaultGroupId');
        $this->request('POST', '/api/v1/ticket-categories', ['name' => 'Repetida']);
        $this->assertFieldError($this->request('POST', '/api/v1/ticket-categories', ['name' => 'Repetida']), 'name');
        $this->assertFieldError($this->request('PATCH', "/api/v1/ticket-categories/{$this->category}", ['name' => '']), 'name');
    }

    #[Test]
    public function una_categoria_con_tickets_no_se_borra_pero_se_puede_desactivar(): void
    {
        $this->ticketOpenedBy($this->user);
        $this->as($this->createUser('admin'));

        $this->assertError($this->request('DELETE', "/api/v1/ticket-categories/{$this->category}"), 409, 'category_in_use');
        self::assertSame(200, $this->request('PATCH', "/api/v1/ticket-categories/{$this->category}", ['isActive' => false])->getStatusCode());

        // Ya no se ofrece ni se acepta en tickets nuevos.
        $this->as($this->user);
        $catalog = $this->data($this->request('GET', '/api/v1/tickets/catalog'));
        self::assertIsArray($catalog['categories']);
        self::assertNotContains($this->category, array_column($catalog['categories'], 'id'));
        $response = $this->request('POST', '/api/v1/tickets', ['type' => 'incident', 'title' => 'x', 'description' => 'y', 'categoryId' => $this->category]);
        $this->assertFieldError($response, 'categoryId');
    }

    #[Test]
    public function solo_el_administrador_gestiona_categorias(): void
    {
        foreach ([$this->user, $this->technician, $this->supervisor] as $userId) {
            $this->as($userId);
            $this->assertError($this->request('GET', '/api/v1/ticket-categories'), 403, 'forbidden');
            $this->assertError($this->request('POST', '/api/v1/ticket-categories', ['name' => 'Intrusa']), 403, 'forbidden');
        }
    }
}
