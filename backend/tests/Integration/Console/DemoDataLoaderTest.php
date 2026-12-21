<?php

declare(strict_types=1);

namespace Leviair\Tests\Integration\Console;

use DateTimeImmutable;
use Leviair\Console\Demo\DemoClock;
use Leviair\Console\Demo\DemoDataLoader;
use Leviair\Kernel;
use Leviair\Shared\Clock\Clock;
use Leviair\Tests\Support\DatabaseTestCase;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Los datos de demostración se cargan con los casos de uso reales sobre un reloj simulado.
 * Se comprueba que son coherentes y que conservan lo que usan las pruebas end-to-end.
 */
final class DemoDataLoaderTest extends DatabaseTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function moments(): iterable
    {
        yield 'miércoles por la tarde' => ['2026-12-16 15:00:00'];
        // Lunes de madrugada: «hace 9 horas» cae en domingo y el día laborable anterior es el viernes.
        yield 'lunes de madrugada' => ['2026-12-14 05:30:00'];
    }

    #[Test]
    #[DataProvider('moments')]
    public function carga_seis_semanas_de_actividad_coherente(string $now): void
    {
        // Las migraciones siembran catálogos que `app:demo-reset` vacía antes de cargar (aquí, dentro de la transacción de la prueba).
        $this->pdo->exec('DELETE FROM ticket_categories');
        $this->pdo->exec('DELETE FROM asset_categories');

        $end = new DateTimeImmutable($now . ' UTC');
        $clock = new DemoClock($end);
        $loader = Kernel::container([PDO::class => $this->pdo, Clock::class => $clock, DemoClock::class => $clock])->get(DemoDataLoader::class);
        self::assertInstanceOf(DemoDataLoader::class, $loader);

        $accounts = $loader->load();
        $at = $end->format('Y-m-d H:i:s');

        self::assertCount(13, $accounts);
        self::assertContains(['tecnico@leviair.local', 'technician'], $accounts);
        self::assertSame(13, $this->number('SELECT COUNT(*) FROM users'));
        self::assertSame(0, $this->number("SELECT COUNT(*) FROM users WHERE is_active = 0 AND email <> 'isabel.prieto@leviair.local'"));
        // El reparto automático de Redes es solo entre Sergio y Teresa.
        self::assertSame(['Sergio Supervisor', 'Teresa Técnica'], $this->column(
            "SELECT u.name FROM support_group_user m JOIN support_groups g ON g.id = m.support_group_id JOIN users u ON u.id = m.user_id
             WHERE g.name = 'Redes y Comunicaciones' ORDER BY u.name",
        ));

        // Volumen y reparto en el tiempo.
        self::assertSame(39, $this->number('SELECT COUNT(*) FROM tickets'));
        self::assertSame(25, $this->number('SELECT COUNT(*) FROM assets'));
        self::assertGreaterThanOrEqual(25, $this->number('SELECT COUNT(DISTINCT DATE(created_at)) FROM tickets'));
        self::assertGreaterThanOrEqual(40, $this->number('SELECT TIMESTAMPDIFF(DAY, MIN(created_at), MAX(created_at)) FROM tickets'));

        // Nada en el futuro ni fuera de orden.
        foreach (['tickets', 'ticket_history', 'ticket_comments', 'notifications', 'audit_logs', 'asset_history', 'users', 'jobs'] as $table) {
            self::assertSame(0, $this->number("SELECT COUNT(*) FROM {$table} WHERE created_at > ?", [$at]), $table);
        }
        foreach (['ticket_history', 'ticket_comments'] as $table) {
            self::assertSame(0, $this->number("SELECT COUNT(*) FROM {$table} x JOIN tickets t ON t.id = x.ticket_id WHERE x.created_at < t.created_at"), $table);
        }
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM tickets WHERE resolved_at < created_at OR closed_at < resolved_at OR first_response_at < created_at'));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM tickets t JOIN users u ON u.id = t.requester_id WHERE t.created_at < u.created_at'));

        // Estados de la foto actual.
        $statuses = $this->pairs('SELECT status, COUNT(*) FROM tickets GROUP BY status');
        foreach (['new', 'assigned', 'in_progress', 'pending', 'resolved', 'closed'] as $status) {
            self::assertArrayHasKey($status, $statuses, $status);
        }
        // Unos los cierra el solicitante y otros el sistema, pasados siete días.
        self::assertGreaterThan(0, $this->number("SELECT COUNT(*) FROM ticket_history WHERE field = 'status' AND new_value = 'closed' AND user_id IS NULL"));
        self::assertGreaterThan(0, $this->number("SELECT COUNT(*) FROM ticket_history WHERE field = 'status' AND new_value = 'closed' AND user_id IS NOT NULL"));
        self::assertSame(0, $this->number("SELECT COUNT(*) FROM tickets WHERE status = 'resolved' AND resolved_at < ? - INTERVAL 7 DAY", [$at]));
        self::assertGreaterThan(0, $this->number("SELECT COUNT(*) FROM ticket_history WHERE field = 'status' AND new_value = 'reopened'"));
        self::assertGreaterThan(0, $this->number("SELECT COUNT(*) FROM ticket_history WHERE field = 'group' AND new_value = 'Soporte N2'"));

        // Lo que usan las pruebas end-to-end y la documentación.
        $access = $this->row("SELECT t.status, t.resolution_breached_at, u.name AS assignee FROM tickets t JOIN users u ON u.id = t.assignee_id
                              WHERE t.title = 'Acceso a la carpeta compartida de Cierre contable'");
        self::assertSame('in_progress', $access['status']);
        self::assertNotNull($access['resolution_breached_at']);
        self::assertSame('Teresa Técnica', $access['assignee']);

        $printer = $this->row("SELECT status, assignee_id, first_response_at, response_due_at FROM tickets WHERE title = 'La impresora de la segunda planta no imprime'");
        self::assertSame('new', $printer['status']);
        self::assertNull($printer['assignee_id']);
        self::assertNull($printer['first_response_at']);
        self::assertGreaterThan($at, $printer['response_due_at']);

        self::assertSame('resolved', $this->value("SELECT status FROM tickets WHERE title = 'El portátil tarda mucho en arrancar'"));
        self::assertSame(1, $this->number("SELECT COUNT(*) FROM ticket_assets ta JOIN assets a ON a.id = ta.asset_id JOIN tickets t ON t.id = ta.ticket_id
                                          WHERE a.code = 'POR-0001' AND t.title = 'El portátil tarda mucho en arrancar'"));

        $assets = $this->pairs('SELECT a.code, CONCAT(a.status, \':\', COALESCE(u.name, \'-\')) FROM assets a LEFT JOIN users u ON u.id = a.assignee_id');
        self::assertSame('assigned:Ulises Usuario', $assets['POR-0001']);
        self::assertSame('assigned:Ulises Usuario', $assets['MON-0001']);
        self::assertSame('assigned:Teresa Técnica', $assets['POR-0002']);
        self::assertSame('in_repair:-', $assets['IMP-0001']);
        self::assertSame('retired:-', $assets['POR-0003']);
        self::assertSame('available:-', $assets['POR-0008']);
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM assets WHERE cost = 1099'));
        self::assertGreaterThan(0, $this->number("SELECT COUNT(*) FROM assets a JOIN locations l ON l.id = a.location_id WHERE l.name = 'Almacén de Sistemas'"));

        // Auditoría sin IP inventada; notificaciones antiguas leídas y sin correos atrasados.
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM audit_logs WHERE ip IS NOT NULL'));
        self::assertGreaterThan(0, $this->number("SELECT COUNT(*) FROM audit_logs WHERE action = 'ticket.sla_breached'"));
        self::assertGreaterThan(0, $this->number("SELECT COUNT(*) FROM audit_logs WHERE action = 'ticket.auto_closed'"));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM notifications WHERE read_at IS NULL AND created_at < ? - INTERVAL 2 DAY', [$at]));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM jobs WHERE created_at < ? - INTERVAL 12 HOUR', [$at]));
    }

    /**
     * @param list<string> $params
     */
    private function number(string $sql, array $params = []): int
    {
        return (int) $this->value($sql, $params);
    }

    /**
     * @param list<string> $params
     */
    private function value(string $sql, array $params = []): mixed
    {
        return $this->statement($sql, $params)->fetchColumn();
    }

    /**
     * @return list<mixed>
     */
    private function column(string $sql): array
    {
        return array_values($this->statement($sql)->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @return array<string, mixed>
     */
    private function pairs(string $sql): array
    {
        /** @var array<string, mixed> */
        return $this->statement($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $sql): array
    {
        $row = $this->statement($sql)->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($row);

        /** @var array<string, mixed> $row */
        return $row;
    }

    /**
     * @param list<string> $params
     */
    private function statement(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement;
    }
}
