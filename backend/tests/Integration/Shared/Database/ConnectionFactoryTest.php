<?php

declare(strict_types=1);

namespace Leviair\Tests\Integration\Shared\Database;

use Leviair\Shared\Config\DatabaseCredentials;
use Leviair\Shared\Config\DatabaseSettings;
use Leviair\Shared\Config\Settings;
use Leviair\Shared\Database\ConnectionFactory;
use Leviair\Shared\Database\DatabaseProbe;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Requiere MySQL disponible (contenedor "mysql" o servicio de CI).
 */
final class ConnectionFactoryTest extends TestCase
{
    #[Test]
    public function conecta_a_la_base_de_datos_de_pruebas(): void
    {
        $pdo = $this->factory()->create();

        $database = $this->scalar($pdo, 'SELECT DATABASE()');

        self::assertSame(Settings::fromEnv()->database->database, $database);
        self::assertStringEndsWith('_test', (string) $database);
    }

    #[Test]
    public function usa_consultas_preparadas_reales_y_utc(): void
    {
        $pdo = $this->factory()->create();

        self::assertFalse($pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES));
        self::assertSame(PDO::ERRMODE_EXCEPTION, $pdo->getAttribute(PDO::ATTR_ERRMODE));
        self::assertSame('+00:00', $this->scalar($pdo, 'SELECT @@session.time_zone'));
        self::assertSame('utf8mb4', $this->scalar($pdo, 'SELECT @@character_set_connection'));
    }

    #[Test]
    public function la_sonda_detecta_la_base_de_datos_disponible(): void
    {
        self::assertTrue((new DatabaseProbe($this->factory(), new NullLogger()))->isAvailable());
    }

    #[Test]
    public function la_sonda_detecta_la_base_de_datos_caida(): void
    {
        $unreachable = new ConnectionFactory(new DatabaseSettings('127.0.0.1', 1, 'nada', new DatabaseCredentials('nadie', 'x'), new DatabaseCredentials('nadie', 'x'), null));

        self::assertFalse((new DatabaseProbe($unreachable, new NullLogger()))->isAvailable());
    }

    private function scalar(PDO $pdo, string $sql): mixed
    {
        $statement = $pdo->query($sql);
        self::assertNotFalse($statement);

        return $statement->fetchColumn();
    }

    private function factory(): ConnectionFactory
    {
        return new ConnectionFactory(Settings::fromEnv()->database);
    }
}
