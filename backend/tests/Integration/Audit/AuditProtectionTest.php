<?php

declare(strict_types=1);

namespace Leviair\Tests\Integration\Audit;

use DateTimeImmutable;
use Leviair\Audit\AuditRetention;
use Leviair\Shared\Config\AuditSettings;
use Leviair\Shared\Config\DatabaseCredentials;
use Leviair\Shared\Config\DatabaseSettings;
use Leviair\Shared\Config\Settings;
use Leviair\Shared\Database\ConnectionFactory;
use Leviair\Shared\Database\DatabaseAccount;
use Leviair\Tests\Support\TemporaryEnvironment;
use LogicException;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Protección del registro de auditoría en MySQL, con conexiones reales de cada
 * cuenta y datos confirmados (no dentro de una transacción de prueba).
 *
 * Requiere el aprovisionamiento (docker/mysql/provision-accounts.sh): sin él,
 * estas pruebas fallan a propósito.
 */
final class AuditProtectionTest extends TestCase
{
    use TemporaryEnvironment;

    private ConnectionFactory $factory;
    private PDO $application;
    private PDO $retention;
    /** @var list<int> */
    private array $rows = [];

    protected function setUp(): void
    {
        $this->factory = new ConnectionFactory(Settings::fromEnv()->database);
        $this->application = $this->factory->create();
        $this->retention = $this->factory->create(DatabaseAccount::Retention);
    }

    protected function tearDown(): void
    {
        $this->restoreEnv();
        if ($this->rows !== []) {
            $this->retention->exec(sprintf('DELETE FROM audit_logs WHERE id IN (%s)', implode(', ', $this->rows)));
        }
    }

    #[Test]
    public function la_aplicacion_no_puede_modificar_ni_borrar_entradas(): void
    {
        $id = $this->entry('2026-12-20 10:00:00');

        $this->assertRejected(1644, fn() => $this->application->exec("UPDATE audit_logs SET action = 'auth.logout' WHERE id = {$id}"));
        $this->assertRejected(1644, fn() => $this->application->exec("DELETE FROM audit_logs WHERE id = {$id}"));
        $this->assertSame(1, $this->rowsWithId($id), 'La entrada sigue intacta');
    }

    #[Test]
    public function la_aplicacion_no_puede_vaciar_la_tabla_ni_quitar_la_proteccion(): void
    {
        $this->entry('2026-12-20 10:00:00');

        // TRUNCATE no activa triggers: por eso la cuenta no tiene DROP.
        $this->assertRejected(1142, fn() => $this->application->exec('TRUNCATE TABLE audit_logs'));
        $this->assertRejected(1142, fn() => $this->application->exec('DROP TRIGGER audit_logs_retention_only'));
        $this->assertRejected(1142, fn() => $this->application->exec('ALTER TABLE audit_logs DROP COLUMN ip'));
        $this->assertRejected(1142, fn() => $this->application->exec('DROP TABLE audit_logs'));
        $this->assertRejected(1142, fn() => $this->application->exec('CREATE TABLE audit_copy (id INT)'));
    }

    #[Test]
    public function la_cuenta_de_retencion_tampoco_puede_vaciar_la_tabla_ni_quitar_la_proteccion(): void
    {
        $this->entry('2026-12-20 10:00:00');

        $this->assertRejected(1142, fn() => $this->retention->exec('TRUNCATE TABLE audit_logs'));
        $this->assertRejected(1142, fn() => $this->retention->exec('DROP TRIGGER audit_logs_retention_only'));
        $this->assertRejected(1142, fn() => $this->retention->exec('DROP TRIGGER audit_logs_no_update'));
        $this->assertRejected(1142, fn() => $this->retention->exec('ALTER TABLE audit_logs DROP COLUMN ip'));
        $this->assertRejected(1142, fn() => $this->retention->exec('DROP TABLE audit_logs'));
    }

    #[Test]
    public function user_identifica_la_cuenta_real_de_cada_conexion(): void
    {
        // Sin cuentas anónimas ni PROXY (lo exige el aprovisionamiento), el usuario de USER()
        // es siempre el de la cuenta autenticada (CURRENT_USER() fuera de un trigger).
        $settings = Settings::fromEnv()->database;
        $accounts = [DatabaseAccount::Application, DatabaseAccount::Owner, DatabaseAccount::Retention];

        foreach ($accounts as $account) {
            $statement = $this->factory->create($account)->query('SELECT USER() AS user_fn, CURRENT_USER() AS current_fn');
            self::assertNotFalse($statement);
            $row = $statement->fetch();
            self::assertIsArray($row);
            $expected = $settings->credentials($account)?->username;
            self::assertSame($expected, explode('@', (string) $row['user_fn'])[0], $account->name);
            self::assertSame($expected, explode('@', (string) $row['current_fn'])[0], $account->name);
        }
    }

    #[Test]
    public function con_la_configuracion_de_la_api_no_se_borra_y_con_la_del_worker_se_purga(): void
    {
        $id = $this->entry('2020-01-01 00:00:00');
        $now = new DateTimeImmutable('2026-12-20 10:00:00');

        // El contenedor de la API no recibe la contraseña de retención ni la propietaria.
        $this->setEnv('DB_RETENTION_PASSWORD', '');
        $this->setEnv('DB_PASSWORD', '');
        $api = new ConnectionFactory(Settings::fromEnv()->database);
        self::assertFalse($api->isConfigured(DatabaseAccount::Retention));
        self::assertFalse($api->isConfigured(DatabaseAccount::Owner));
        try {
            $api->create(DatabaseAccount::Retention);
            self::fail('La API ha obtenido una conexión de retención');
        } catch (LogicException) {
        }
        $this->assertRejected(1644, fn() => $api->create()->exec("DELETE FROM audit_logs WHERE id = {$id}"));
        self::assertSame(0, (new AuditRetention($api, new AuditSettings(365), new NullLogger()))->purge($now));
        self::assertSame(1, $this->rowsWithId($id));

        // El worker sí la recibe: la purga funciona.
        $this->restoreEnv();
        $worker = new ConnectionFactory(Settings::fromEnv()->database);
        self::assertSame(1, (new AuditRetention($worker, new AuditSettings(365), new NullLogger()))->purge($now));
        self::assertSame(0, $this->rowsWithId($id));
    }

    #[Test]
    public function ni_siquiera_la_cuenta_propietaria_borra_entradas(): void
    {
        $id = $this->entry('2026-12-20 10:00:00');
        $owner = $this->factory->create(DatabaseAccount::Owner);

        $this->assertRejected(1644, fn() => $owner->exec("DELETE FROM audit_logs WHERE id = {$id}"));
        $this->assertRejected(1644, fn() => $owner->exec("UPDATE audit_logs SET ip = NULL WHERE id = {$id}"));
    }

    #[Test]
    public function la_cuenta_de_retencion_solo_borra_entradas_de_auditoria(): void
    {
        $id = $this->entry('2026-12-20 10:00:00');

        $this->assertRejected(1142, fn() => $this->retention->exec("UPDATE audit_logs SET action = 'auth.logout' WHERE id = {$id}"));
        $this->assertRejected(1142, fn() => $this->retention->exec('DELETE FROM users WHERE id = 0'));
        $this->assertRejected(1142, fn() => $this->retention->exec('SELECT * FROM users LIMIT 1'));
        $this->assertRejected(1142, fn() => $this->retention->exec("INSERT INTO audit_logs (action, created_at) VALUES ('auth.login', NOW())"));

        self::assertSame(1, $this->retention->exec("DELETE FROM audit_logs WHERE id = {$id}"));
        $this->rows = [];
    }

    #[Test]
    public function la_retencion_borra_solo_lo_vencido(): void
    {
        $now = new DateTimeImmutable('2026-12-20 10:00:00');
        $old = $this->entry('2025-12-19 09:59:59'); // 366 días: se borra
        $limit = $this->entry('2025-12-20 10:00:00'); // justo 365 días: se queda
        $recent = $this->entry('2026-12-19 10:00:00');

        $retention = new AuditRetention($this->factory, new AuditSettings(365), new NullLogger());

        self::assertSame(1, $retention->purge($now));
        self::assertSame([0, 1, 1], [$this->rowsWithId($old), $this->rowsWithId($limit), $this->rowsWithId($recent)]);
        self::assertSame(0, $retention->purge($now), 'Una segunda pasada no encuentra nada');
    }

    #[Test]
    public function sin_cuenta_de_retencion_no_se_borra_nada(): void
    {
        $settings = Settings::fromEnv()->database;
        $id = $this->entry('2020-01-01 00:00:00');
        $unconfigured = new DatabaseSettings($settings->host, $settings->port, $settings->database, $settings->application, $settings->owner, null);

        $retention = new AuditRetention(new ConnectionFactory($unconfigured), new AuditSettings(365), new NullLogger());

        self::assertSame(0, $retention->purge(new DateTimeImmutable('2026-12-20')));
        self::assertSame(1, $this->rowsWithId($id));
    }

    #[Test]
    public function la_retencion_no_puede_usar_otra_cuenta(): void
    {
        $settings = Settings::fromEnv()->database;
        $id = $this->entry('2020-01-01 00:00:00');
        // Configurada por error con la cuenta de la aplicación: el trigger lo impide.
        $wrong = new DatabaseSettings($settings->host, $settings->port, $settings->database, $settings->application, $settings->owner, new DatabaseCredentials($settings->application->username, $settings->application->password));

        $retention = new AuditRetention(new ConnectionFactory($wrong), new AuditSettings(365), new NullLogger());

        $this->assertRejected(1644, fn() => $retention->purge(new DateTimeImmutable('2026-12-20')));
        self::assertSame(1, $this->rowsWithId($id));
    }

    private function entry(string $createdAt): int
    {
        $this->application->prepare(
            "INSERT INTO audit_logs (actor_type, action, entity_type, ip, user_agent, created_at) VALUES ('system', 'ticket.auto_closed', 'ticket', '127.0.0.1', 'prueba-proteccion', ?)",
        )->execute([$createdAt]);
        $id = (int) $this->application->lastInsertId();
        $this->rows[] = $id;

        return $id;
    }

    private function rowsWithId(int $id): int
    {
        $statement = $this->application->prepare('SELECT COUNT(*) FROM audit_logs WHERE id = ?');
        $statement->execute([$id]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param callable(): mixed $operation
     */
    private function assertRejected(int $mysqlError, callable $operation): void
    {
        try {
            $operation();
        } catch (PDOException $exception) {
            self::assertSame($mysqlError, $exception->errorInfo[1] ?? null, $exception->getMessage());

            return;
        }

        self::fail(sprintf('Se esperaba el error MySQL %d.', $mysqlError));
    }
}
