<?php

declare(strict_types=1);

namespace Leviair\Tests\Integration\Audit;

use Leviair\Audit\AuditLogger;
use Leviair\Shared\Http\ClientContext;
use Leviair\Tests\Support\DatabaseTestCase;
use Leviair\Tests\Support\FrozenClock;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\Test;

final class AuditLoggerTest extends DatabaseTestCase
{
    #[Test]
    public function guarda_el_tipo_de_autor_explicito(): void
    {
        $logger = new AuditLogger($this->pdo, new FrozenClock('2026-12-20 10:00:00'));
        $user = $this->createUser();
        $client = new ClientContext('203.0.113.9', 'Navegador');

        $logger->record($user, 'auth.logout', 'user', $user, $client);
        $logger->system('ticket.auto_closed', 'ticket', 5);
        $logger->anonymous('auth.login_failed', 'user', null, $client, ['reason' => 'unknown_account']);

        $statement = $this->pdo->query("SELECT user_id, actor_type, ip, user_agent FROM audit_logs WHERE created_at = '2026-12-20 10:00:00' ORDER BY id");
        self::assertNotFalse($statement);
        self::assertSame([
            ['user_id' => $user, 'actor_type' => 'user', 'ip' => '203.0.113.9', 'user_agent' => 'Navegador'],
            ['user_id' => null, 'actor_type' => 'system', 'ip' => null, 'user_agent' => 'leviair-console'],
            ['user_id' => null, 'actor_type' => 'anonymous', 'ip' => '203.0.113.9', 'user_agent' => 'Navegador'],
        ], $statement->fetchAll());
    }

    #[Test]
    public function una_accion_de_usuario_lanzada_desde_la_consola_se_guarda_sin_ip(): void
    {
        $logger = new AuditLogger($this->pdo, new FrozenClock('2026-12-20 11:00:00'));
        $user = $this->createUser();

        $logger->record($user, 'auth.logout', 'user', $user, ClientContext::system());

        $statement = $this->pdo->query("SELECT ip, user_agent FROM audit_logs WHERE created_at = '2026-12-20 11:00:00'");
        self::assertNotFalse($statement);
        self::assertSame([['ip' => null, 'user_agent' => 'leviair-console']], $statement->fetchAll());
    }

    #[Test]
    public function rechaza_acciones_fuera_del_catalogo_o_con_otra_entidad(): void
    {
        $logger = new AuditLogger($this->pdo, new FrozenClock());

        try {
            $logger->system('ticket.deleted', 'ticket', 1);
            self::fail('Acción desconocida aceptada');
        } catch (LogicException $exception) {
            self::assertStringContainsString('ticket.deleted', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        $logger->system('ticket.auto_closed', 'asset', 1);
    }

    #[Test]
    public function un_usuario_con_entradas_de_auditoria_no_se_puede_borrar(): void
    {
        // Las acciones en cascada no activan triggers: SET NULL habría anonimizado su rastro.
        $user = $this->createUser();
        (new AuditLogger($this->pdo, new FrozenClock()))->record($user, 'auth.logout', 'user', $user, ClientContext::system());

        try {
            $this->pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$user]);
            self::fail('Se pudo borrar un usuario con auditoría');
        } catch (PDOException $exception) {
            self::assertSame(1451, $exception->errorInfo[1] ?? null);
        }
    }
}
