<?php

declare(strict_types=1);

namespace Leviair\Tests\Api\Audit;

use Leviair\Auth\Service\LoginThrottle;
use Leviair\Tests\Support\AssetApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Qué deja cada acción en audit_logs: autor, tipo de autor, entidad y valores.
 * Cubre las acciones que no se comprobaban en otras pruebas.
 */
final class AuditTrailTest extends AssetApiTestCase
{
    #[Test]
    public function los_inicios_de_sesion_fallidos_se_auditan_sin_guardar_el_correo_tecleado(): void
    {
        $email = $this->emailOf($this->user);
        $inactive = $this->createUser('user', ['active' => false]);

        $this->assertError($this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => 'no-es-la-clave-1']), 401, 'invalid_credentials');
        $this->assertError($this->request('POST', '/api/v1/auth/login', ['email' => 'Clave.Pegada.2026@leviair.test', 'password' => 'x']), 401, 'invalid_credentials');
        $this->assertError($this->request('POST', '/api/v1/auth/login', ['email' => $this->emailOf($inactive), 'password' => self::PASSWORD]), 401, 'invalid_credentials');

        $entries = $this->auditEntries('auth.login_failed');
        self::assertSame(
            [[$this->user, 'wrong_password'], [null, 'unknown_account'], [$inactive, 'inactive_account']],
            array_map(static fn(array $row): array => [
                $row['entity_id'] === null ? null : (int) $row['entity_id'],
                json_decode((string) $row['new_values'], true)['reason'] ?? null,
            ], $entries),
        );
        foreach ($entries as $row) {
            self::assertNull($row['user_id']);
            self::assertSame('anonymous', $row['actor_type']);
            self::assertSame('user', $row['entity_type']);
        }

        // El correo que se teclea puede ser una contraseña pegada en el campo equivocado.
        self::assertStringNotContainsStringIgnoringCase('Clave.Pegada', $this->auditDump());
        self::assertStringNotContainsString($email, $this->auditDump());
    }

    #[Test]
    public function el_bloqueo_de_una_cuenta_se_audita_una_sola_vez(): void
    {
        $email = $this->emailOf($this->user);
        for ($i = 1; $i <= LoginThrottle::MAX_FAILURES_PER_EMAIL; ++$i) {
            $this->assertError($this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => "mala-{$i}"]), 401, 'invalid_credentials');
        }

        // Ya bloqueado: ni se comprueba la contraseña ni se añaden entradas.
        for ($i = 0; $i < 3; ++$i) {
            $this->assertError($this->request('POST', '/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD]), 429, 'too_many_attempts');
        }

        self::assertCount(LoginThrottle::MAX_FAILURES_PER_EMAIL, $this->auditEntries('auth.login_failed'));
        $locks = $this->auditEntries('auth.locked');
        self::assertCount(1, $locks);
        self::assertSame($this->user, (int) $locks[0]['entity_id']);
        self::assertSame('anonymous', $locks[0]['actor_type']);
        self::assertSame(['scope' => 'email', 'minutes' => 15], json_decode((string) $locks[0]['new_values'], true));
    }

    #[Test]
    public function el_bloqueo_de_una_ip_se_audita_sin_cuenta_asociada(): void
    {
        for ($i = 1; $i <= LoginThrottle::MAX_FAILURES_PER_IP; ++$i) {
            $this->request('POST', '/api/v1/auth/login', ['email' => "intruso{$i}@leviair.test", 'password' => 'x']);
        }
        $this->assertError($this->request('POST', '/api/v1/auth/login', ['email' => 'otro@leviair.test', 'password' => 'x']), 429, 'too_many_attempts');

        $locks = $this->auditEntries('auth.locked');
        self::assertCount(1, $locks);
        self::assertNull($locks[0]['entity_id']);
        self::assertSame(['scope' => 'ip', 'minutes' => 15], json_decode((string) $locks[0]['new_values'], true));
        self::assertNotNull($locks[0]['ip']);
        self::assertCount(LoginThrottle::MAX_FAILURES_PER_IP, $this->auditEntries('auth.login_failed'));
    }

    #[Test]
    public function cierre_de_sesion_y_recuperacion_de_contrasena(): void
    {
        $this->as($this->user);
        self::assertSame(204, $this->request('POST', '/api/v1/auth/logout', [])->getStatusCode());
        $logout = $this->auditEntries('auth.logout');
        self::assertCount(1, $logout);
        self::assertSame([$this->user, 'user'], [(int) $logout[0]['user_id'], $logout[0]['actor_type']]);

        $this->newBrowser();
        self::assertSame(202, $this->request('POST', '/api/v1/auth/password/forgot', ['email' => $this->emailOf($this->user)])->getStatusCode());
        // Cualquiera puede pedirlo: se registra como anónimo sobre la cuenta.
        $requested = $this->auditEntries('auth.password_reset_requested');
        self::assertCount(1, $requested);
        self::assertSame([null, 'anonymous', $this->user], [$requested[0]['user_id'], $requested[0]['actor_type'], (int) $requested[0]['entity_id']]);

        $this->runWorker();
        self::assertSame(1, preg_match('/token=([a-f0-9]+)/', $this->mailer->sent[0]['body'], $match));
        $token = $match[1] ?? '';
        self::assertSame(204, $this->request('POST', '/api/v1/auth/password/reset', ['token' => $token,'password' => 'Otra.Clave.Larga.2026'])->getStatusCode());
        $reset = $this->auditEntries('auth.password_reset');
        self::assertCount(1, $reset);
        self::assertSame($this->user, (int) $reset[0]['entity_id']);
        // Ni el token ni las contraseñas llegan nunca al registro.
        self::assertStringNotContainsString($token, $this->auditDump());
        self::assertStringNotContainsString('Otra.Clave', $this->auditDump());
    }

    #[Test]
    public function la_administracion_de_usuarios_grupos_y_departamentos(): void
    {
        $this->as($this->admin);

        self::assertSame(204, $this->request('PUT', "/api/v1/users/{$this->user}/password", ['password' => 'Nueva.Clave.Segura.2026'])->getStatusCode());
        $set = $this->auditEntries('user.password_set');
        self::assertCount(1, $set);
        self::assertSame([$this->admin, $this->user], [(int) $set[0]['user_id'], (int) $set[0]['entity_id']]);
        self::assertNull($set[0]['new_values']);

        $group = $this->data($this->request('POST', '/api/v1/support-groups', ['name' => 'Soporte N3']));
        self::assertSame(200, $this->request('PATCH', "/api/v1/support-groups/{$group['id']}", ['name' => 'Soporte N3 · Sistemas'])->getStatusCode());
        self::assertSame(204, $this->request('DELETE', "/api/v1/support-groups/{$group['id']}")->getStatusCode());
        foreach (['support_group.created', 'support_group.updated', 'support_group.deleted'] as $action) {
            $entries = $this->auditEntries($action);
            self::assertCount(1, $entries, $action);
            self::assertSame(['support_group', $group['id']], [$entries[0]['entity_type'], (int) $entries[0]['entity_id']]);
        }
        self::assertSame(['name' => 'Soporte N3 · Sistemas'], array_intersect_key((array) json_decode((string) $this->auditEntries('support_group.updated')[0]['new_values'], true), ['name' => true]));

        $department = $this->data($this->request('POST', '/api/v1/departments', ['name' => 'Compras']));
        self::assertSame(200, $this->request('PATCH', "/api/v1/departments/{$department['id']}", ['name' => 'Compras y Logística'])->getStatusCode());
        $updated = $this->auditEntries('department.updated');
        self::assertCount(1, $updated);
        self::assertSame([['name' => 'Compras'], ['name' => 'Compras y Logística']], [json_decode((string) $updated[0]['old_values'], true), json_decode((string) $updated[0]['new_values'], true)]);
    }

    #[Test]
    public function las_categorias_de_activos_y_las_ubicaciones(): void
    {
        $this->as($this->admin);

        foreach (['/api/v1/asset-categories' => 'asset_category', '/api/v1/locations' => 'location'] as $path => $entity) {
            $item = $this->data($this->request('POST', $path, ['name' => 'Auditoría ' . $entity]));
            self::assertSame(200, $this->request('PATCH', "{$path}/{$item['id']}", ['isActive' => false])->getStatusCode());
            self::assertSame(204, $this->request('DELETE', "{$path}/{$item['id']}")->getStatusCode());

            foreach (['created', 'updated', 'deleted'] as $verb) {
                $entries = $this->auditEntries("{$entity}.{$verb}");
                self::assertCount(1, $entries, "{$entity}.{$verb}");
                self::assertSame([$this->admin, 'user', $entity, $item['id']], [(int) $entries[0]['user_id'], $entries[0]['actor_type'], $entries[0]['entity_type'], (int) $entries[0]['entity_id']]);
            }
        }
    }

    #[Test]
    public function la_politica_sla_se_audita_sobre_su_prioridad(): void
    {
        $this->as($this->admin);
        self::assertSame(200, $this->request('PATCH', '/api/v1/sla/policies/P2', ['responseMinutes' => 45, 'resolutionMinutes' => 480])->getStatusCode());

        $entries = $this->auditEntries('sla_policy.updated');
        self::assertCount(1, $entries);
        $priority = $this->pdo->query("SELECT id FROM priorities WHERE code = 'P2'");
        self::assertNotFalse($priority);
        self::assertSame(['sla_policy', (int) $priority->fetchColumn()], [$entries[0]['entity_type'], (int) $entries[0]['entity_id']]);
        self::assertSame(['code' => 'P2', 'responseMinutes' => 45, 'resolutionMinutes' => 480], json_decode((string) $entries[0]['new_values'], true));
    }

    #[Test]
    public function las_tareas_del_worker_se_registran_como_sistema(): void
    {
        $id = $this->ticketOpenedBy($this->user);
        $this->as($this->technician);
        $this->patchTicket($id, ['assigneeId' => $this->technician]);
        self::assertSame(200, $this->changeStatus($id, 'resolved', 'Cambiado el cable.')->getStatusCode());

        $this->clock->advance(8 * 86400);
        $this->runWorker(tasks: true);

        $closed = $this->auditEntries('ticket.auto_closed');
        self::assertCount(1, $closed);
        self::assertSame([null, 'system', 'leviair-console'], [$closed[0]['user_id'], $closed[0]['actor_type'], $closed[0]['user_agent']]);
        // El worker no hace peticiones: su acción no se atribuye a ninguna IP.
        self::assertNull($closed[0]['ip']);
    }

    /** Todo el registro en un texto, para buscar datos que no deben aparecer. */
    private function auditDump(): string
    {
        $statement = $this->pdo->query('SELECT * FROM audit_logs');
        self::assertNotFalse($statement);

        return (string) json_encode($statement->fetchAll(), JSON_UNESCAPED_UNICODE);
    }
}
