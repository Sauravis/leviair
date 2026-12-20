<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Audit;

use Leviair\Tests\Support\AssetApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class AuditViewerTest extends AssetApiTestCase
{
    /** @return iterable<string, array{string}> */
    public static function endpoints(): iterable
    {
        yield 'listado' => ['/api/v1/audit'];
        yield 'catálogo' => ['/api/v1/audit/catalog'];
        yield 'detalle' => ['/api/v1/audit/1'];
    }

    #[Test]
    #[DataProvider('endpoints')]
    public function solo_la_administracion_consulta_la_auditoria(string $path): void
    {
        $this->assertError($this->request('GET', $path), 401, 'unauthenticated');

        foreach ([$this->user, $this->technician, $this->supervisor] as $userId) {
            $this->as($userId);
            $this->assertError($this->request('GET', $path), 403, 'forbidden');
        }
    }

    #[Test]
    public function lista_lo_mas_reciente_primero_con_autor_entidad_y_paginacion(): void
    {
        $this->as($this->admin);
        $ticket = $this->ticketOpenedBy($this->user);
        $this->as($this->admin);

        $response = $this->request('GET', '/api/v1/audit?perPage=2');
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $body = $this->json($response);
        self::assertIsArray($body['data']);
        self::assertCount(2, $body['data']);
        self::assertIsArray($body['meta']);
        self::assertSame(2, $body['meta']['perPage']);
        self::assertGreaterThanOrEqual(3, $body['meta']['total']);

        $created = $this->onlyEntry('/api/v1/audit?action=ticket.created');
        self::assertSame('ticket', $created['module']);
        self::assertSame('user', $created['actorType']);
        self::assertSame(['id' => $this->user, 'name' => 'Ulises'], $created['actor']);
        self::assertSame(['type' => 'ticket', 'id' => $ticket, 'label' => sprintf('INC-%06d', $ticket)], $created['entity']);
        self::assertArrayNotHasKey('newValues', $created, 'El listado no incluye los valores; solo el detalle.');

        // El más reciente, primero.
        $ids = array_column($this->entries('/api/v1/audit'), 'id');
        $sorted = $ids;
        rsort($sorted);
        self::assertSame($sorted, $ids);
    }

    #[Test]
    public function filtra_por_modulo_accion_entidad_autor_origen_ip_y_fechas(): void
    {
        $this->as($this->admin);
        $ticket = $this->ticketOpenedBy($this->user);
        $this->as($this->admin);
        $this->request('POST', '/api/v1/auth/login', ['email' => 'nadie@leviair.test', 'password' => 'x']);

        self::assertSame(['auth'], array_values(array_unique(array_column($this->entries('/api/v1/audit?module=auth'), 'module'))));
        self::assertCount(1, $this->entries("/api/v1/audit?entityType=ticket&entityId={$ticket}"));
        self::assertSame([$this->user], array_values(array_unique(array_map(static fn(array $row): mixed => $row['actor']['id'] ?? null, $this->entries("/api/v1/audit?actorId={$this->user}")))));
        self::assertSame(['auth.login_failed'], array_column($this->entries('/api/v1/audit?actorType=anonymous'), 'action'));

        $ip = $this->entries('/api/v1/audit?actorType=anonymous')[0]['ip'];
        self::assertIsString($ip);
        self::assertNotEmpty($this->entries('/api/v1/audit?ip=' . urlencode($ip)));
        self::assertSame([], $this->entries('/api/v1/audit?ip=203.0.113.250'));

        $today = $this->clock->now()->format('Y-m-d');
        self::assertNotEmpty($this->entries("/api/v1/audit?from={$today}&to={$today}"));
        $yesterday = $this->clock->now()->modify('-1 day')->format('Y-m-d');
        self::assertSame([], $this->entries("/api/v1/audit?from={$yesterday}&to={$yesterday}"));
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidFilters(): iterable
    {
        yield 'módulo desconocido' => ['module=nomina', 'module'];
        yield 'acción desconocida' => ['action=ticket.deleted', 'action'];
        yield 'entidad desconocida' => ['entityType=salary', 'entityType'];
        yield 'identificador no numérico' => ['entityType=user&entityId=1%20OR%201=1', 'entityId'];
        yield 'entidad sin tipo' => ['entityId=3', 'entityId'];
        yield 'autor no numérico' => ['actorId=abc', 'actorId'];
        yield 'origen desconocido' => ['actorType=root', 'actorType'];
        yield 'IP no válida' => ['ip=localhost', 'ip'];
        yield 'fecha mal formada' => ['from=20-12-2026', 'from'];
        yield 'fecha imposible' => ['to=2026-02-30', 'to'];
        yield 'intervalo invertido' => ['from=2026-12-20&to=2026-12-01', 'to'];
        yield 'más de un año' => ['from=2024-01-01&to=2026-12-20', 'to'];
    }

    #[Test]
    #[DataProvider('invalidFilters')]
    public function rechaza_filtros_que_no_estan_en_el_catalogo(string $query, string $field): void
    {
        $this->as($this->admin);
        $this->assertFieldError($this->request('GET', "/api/v1/audit?{$query}"), $field);
    }

    #[Test]
    public function el_detalle_oculta_claves_sensibles_aunque_esten_guardadas(): void
    {
        $this->pdo->prepare(
            "INSERT INTO audit_logs (user_id, actor_type, action, entity_type, entity_id, old_values, new_values, ip, user_agent, created_at)
             VALUES (?, 'user', 'user.updated', 'user', ?, ?, ?, '198.51.100.7', 'Navegador de prueba', ?)",
        )->execute([
            $this->admin,
            $this->user,
            json_encode(['name' => 'Ulises', 'password_hash' => '$argon2id$v=19$...']),
            json_encode(['name' => 'Ulises U.', 'settings' => ['apiKey' => 'k-123', 'resetToken' => 'abc', 'theme' => 'oscuro'], 'Password' => 'Clave.2026']),
            $this->clock->now()->format('Y-m-d H:i:s'),
        ]);
        $id = (int) $this->pdo->lastInsertId();

        $this->as($this->admin);
        $detail = $this->data($this->request('GET', "/api/v1/audit/{$id}"));

        self::assertEquals(['name' => 'Ulises', 'password_hash' => '[oculto]'], $detail['oldValues']);
        self::assertEquals(['name' => 'Ulises U.', 'settings' => ['apiKey' => '[oculto]', 'resetToken' => '[oculto]', 'theme' => 'oscuro'], 'Password' => '[oculto]'], $detail['newValues']);
        self::assertSame(['198.51.100.7', 'Navegador de prueba'], [$detail['ip'], $detail['userAgent']]);
        self::assertSame(['type' => 'user', 'id' => $this->user, 'label' => 'Ulises'], $detail['entity']);

        $this->assertError($this->request('GET', '/api/v1/audit/999999999'), 404, 'not_found');
    }

    #[Test]
    public function las_entradas_de_versiones_anteriores_se_leen_con_los_nombres_actuales(): void
    {
        $insert = $this->pdo->prepare(
            'INSERT INTO audit_logs (user_id, actor_type, action, entity_type, entity_id, old_values, new_values, ip, created_at)
             VALUES (?, NULL, ?, ?, ?, NULL, ?, \'127.0.0.1\', ?)',
        );
        $at = $this->clock->now()->format('Y-m-d H:i:s');
        $insert->execute([$this->admin, 'category.created', 'ticket_category', $this->category, '{"name":"Hardware"}', $at]);
        $insert->execute([$this->admin, 'sla.updated', 'priority', null, '{"code":"P1"}', $at]);
        $insert->execute([null, 'ticket.auto_closed', 'ticket', 1, null, $at]);

        $this->as($this->admin);

        $category = $this->onlyEntry('/api/v1/audit?action=ticket_category.created');
        self::assertSame(['ticket_category', 'ticket_category', 'user'], [$category['module'], $category['entity']['type'], $category['actorType']]);
        $detail = $this->data($this->request('GET', "/api/v1/audit/{$category['id']}"));
        self::assertSame('category.created', $detail['legacyAction']);

        $sla = $this->onlyEntry('/api/v1/audit?module=sla_policy');
        self::assertSame(['sla_policy.updated', 'sla_policy'], [$sla['action'], $sla['entity']['type']]);
        self::assertCount(1, $this->entries('/api/v1/audit?entityType=sla_policy'));

        // Sin tipo guardado y sin autor: lo hizo el sistema.
        $system = $this->entries('/api/v1/audit?actorType=system&action=ticket.auto_closed');
        self::assertCount(1, $system);
        self::assertNull($system[0]['actor']);
    }

    #[Test]
    public function el_catalogo_describe_modulos_acciones_y_origenes(): void
    {
        $this->as($this->admin);
        $catalog = $this->data($this->request('GET', '/api/v1/audit/catalog'));

        self::assertContains('auth', $catalog['modules']);
        self::assertContains(['code' => 'auth.locked', 'module' => 'auth', 'entityType' => 'user'], $catalog['actions']);
        self::assertContains(['code' => 'sla_policy.updated', 'module' => 'sla_policy', 'entityType' => 'sla_policy'], $catalog['actions']);
        self::assertSame(['user', 'system', 'anonymous'], $catalog['actorTypes']);
        self::assertNotContains('category.created', array_column($catalog['actions'], 'code'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function entries(string $path): array
    {
        $response = $this->request('GET', $path);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        /** @var list<array<string, mixed>> */
        return $this->data($response);
    }

    /**
     * @return array<string, mixed>
     */
    private function onlyEntry(string $path): array
    {
        $entries = $this->entries($path);
        self::assertCount(1, $entries, $path);

        return $entries[0];
    }
}
