<?php

declare(strict_types=1);

namespace Leviair\Tests\Integration\Assets;

use Leviair\Assets\Service\AssetService;
use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Auth\Domain\Permission;
use Leviair\Auth\Domain\Role;
use Leviair\Kernel;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Config\Settings;
use Leviair\Shared\Database\ConnectionFactory;
use Leviair\Shared\Database\DatabaseAccount;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use Leviair\Tests\Support\FrozenClock;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Dos personas gestionan el mismo activo a la vez, cada una con su conexión (sin la
 * transacción envolvente de las demás pruebas: los datos se confirman y se borran al terminar).
 */
final class AssetConcurrencyTest extends TestCase
{
    private PDO $first;
    private PDO $second;
    /** @var list<int> */
    private array $users = [];
    private int $category = 0;

    protected function setUp(): void
    {
        $factory = new ConnectionFactory(Settings::fromEnv()->database);
        $this->first = $factory->create();
        $this->second = $factory->create();
        // La segunda conexión no espera más de 1 s por un bloqueo.
        $this->second->exec('SET SESSION innodb_lock_wait_timeout = 1');

        $suffix = bin2hex(random_bytes(4));
        foreach (['Sara', 'Ulises', 'Úrsula'] as $name) {
            $this->first->prepare(
                "INSERT INTO users (name, email, password_hash, role_id, is_active, created_at, updated_at)
                 SELECT ?, ?, 'x', id, 1, NOW(), NOW() FROM roles WHERE code = 'supervisor'",
            )->execute([$name, sprintf('%s.%s@leviair.test', mb_strtolower($name), $suffix)]);
            $this->users[] = (int) $this->first->lastInsertId();
        }
        $this->first->prepare('INSERT INTO asset_categories (name, is_active, created_at, updated_at) VALUES (?, 1, NOW(), NOW())')->execute(['Concurrencia ' . $suffix]);
        $this->category = (int) $this->first->lastInsertId();
    }

    protected function tearDown(): void
    {
        foreach ([$this->first, $this->second] as $pdo) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }

        $ids = implode(', ', $this->users);
        $this->first->exec("DELETE FROM asset_history WHERE asset_id IN (SELECT id FROM assets WHERE category_id = {$this->category})");
        $this->first->exec("DELETE FROM asset_assignments WHERE asset_id IN (SELECT id FROM assets WHERE category_id = {$this->category})");
        $this->first->exec("DELETE FROM assets WHERE category_id = {$this->category}");
        $this->first->exec("DELETE FROM asset_categories WHERE id = {$this->category}");
        // Solo la cuenta de retención puede borrar auditoría (trigger de audit_logs).
        (new ConnectionFactory(Settings::fromEnv()->database))->create(DatabaseAccount::Retention)->exec("DELETE FROM audit_logs WHERE user_id IN ({$ids})");
        $this->first->exec("DELETE FROM users WHERE id IN ({$ids})");
    }

    #[Test]
    public function dos_entregas_simultaneas_del_mismo_equipo_se_aplican_una_detras_de_otra(): void
    {
        [$supervisor, $ulises, $ursula] = $this->users;
        $serviceA = $this->service($this->first);
        $serviceB = $this->service($this->second);
        $asset = $this->createAsset($serviceA);

        // A entrega el equipo a Ulises, pero aún no confirma (mantiene el bloqueo de la fila).
        $this->first->beginTransaction();
        $serviceA->assign($this->actor($supervisor), $asset, new Input(['userId' => $ulises]), ClientContext::system());

        // B intenta entregarlo a la vez a Úrsula: espera al bloqueo y no lo consigue.
        try {
            $serviceB->assign($this->actor($supervisor), $asset, new Input(['userId' => $ursula]), ClientContext::system());
            self::fail('B no debía poder asignar mientras A tiene la fila bloqueada.');
        } catch (PDOException $e) {
            self::assertSame(1205, $e->errorInfo[1] ?? null, 'Lock wait timeout');
        }
        $this->first->commit();

        // Ya confirmado, B ve la entrega de A: pedir lo mismo es un conflicto...
        try {
            $serviceB->assign($this->actor($supervisor), $asset, new Input(['userId' => $ulises]), ClientContext::system());
            self::fail('Debía detectar que ya está asignado.');
        } catch (ApiException $e) {
            self::assertSame('already_assigned', $e->errorCode);
        }

        // ...y entregarlo a otra persona es un cambio de responsable, no una segunda asignación abierta.
        $serviceB->assign($this->actor($supervisor), $asset, new Input(['userId' => $ursula]), ClientContext::system());
        $open = $this->first->prepare('SELECT user_id FROM asset_assignments WHERE asset_id = ? AND returned_at IS NULL');
        $open->execute([$asset]);
        self::assertSame([$ursula], array_map(intval(...), $open->fetchAll(PDO::FETCH_COLUMN)));
    }

    #[Test]
    public function no_se_retira_un_equipo_mientras_otra_persona_lo_entrega(): void
    {
        [$supervisor, $ulises] = $this->users;
        $serviceA = $this->service($this->first);
        $serviceB = $this->service($this->second);
        $asset = $this->createAsset($serviceA);

        $this->first->beginTransaction();
        $serviceA->assign($this->actor($supervisor), $asset, new Input(['userId' => $ulises]), ClientContext::system());
        $this->first->commit();

        // B decide sobre el estado confirmado (asignado): retirarlo exige la devolución antes.
        try {
            $serviceB->changeStatus($this->actor($supervisor), $asset, new Input(['status' => 'retired']), ClientContext::system());
            self::fail('No se puede retirar un equipo asignado.');
        } catch (ApiException $e) {
            self::assertSame('invalid_transition', $e->errorCode);
        }
    }

    #[Test]
    public function el_indice_unico_impide_dos_altas_con_el_mismo_codigo(): void
    {
        $serviceA = $this->service($this->first);
        $serviceB = $this->service($this->second);

        // A da de alta el código sin confirmar todavía: B no lo ve en su comprobación previa
        // y su inserción queda bloqueada por el índice único hasta agotar la espera.
        $this->first->beginTransaction();
        $this->createAsset($serviceA, 'CONC-0001');
        try {
            $this->createAsset($serviceB, 'CONC-0001');
            self::fail('B no debía poder insertar el mismo código.');
        } catch (PDOException $e) {
            self::assertSame(1205, $e->errorInfo[1] ?? null);
        }
        $this->first->commit();

        // Confirmado A, el alta de B se rechaza con un error de validación (no un 500).
        try {
            $this->createAsset($serviceB, 'CONC-0001');
            self::fail('Debía rechazar el código duplicado.');
        } catch (ApiException $e) {
            self::assertSame(422, $e->status);
            self::assertArrayHasKey('code', (array) ($e->details['fields'] ?? []));
        }
    }

    private function createAsset(AssetService $service, ?string $code = null): int
    {
        $asset = $service->create($this->actor($this->users[0]), new Input([
            'code' => $code ?? 'CONC-' . strtoupper(bin2hex(random_bytes(3))),
            'type' => 'laptop',
            'categoryId' => $this->category,
            'manufacturer' => 'Lenovo',
            'model' => 'ThinkPad',
        ]), ClientContext::system());
        self::assertIsInt($asset['id']);

        return $asset['id'];
    }

    private function service(PDO $pdo): AssetService
    {
        $service = Kernel::container([PDO::class => $pdo, Clock::class => new FrozenClock()])->get(AssetService::class);
        self::assertInstanceOf(AssetService::class, $service);

        return $service;
    }

    private function actor(int $id): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'Sara', 'sara@leviair.test', Role::Supervisor, 'Supervisor', true, 1, [
            Permission::ASSETS_VIEW,
            Permission::ASSETS_REPAIR,
            Permission::ASSETS_MANAGE,
        ]);
    }
}
