<?php

declare(strict_types=1);

namespace Leviair\Tests\Support;

use Psr\Http\Message\ResponseInterface;

/**
 * Escenario común de las pruebas del inventario: el de los tickets (Ulises, Úrsula,
 * Teresa en N1, Nicolás en N2 y la supervisora Sara) más la administradora Ana,
 * la categoría «Movilidad» y las ubicaciones «Planta 2» y «Almacén».
 */
abstract class AssetApiTestCase extends TicketApiTestCase
{
    protected int $admin;
    protected int $assetCategory;
    protected int $location;
    protected int $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createUser('admin', ['name' => 'Ana']);
        $this->assetCategory = $this->createCatalogItem('asset_categories', 'Movilidad');
        $this->location = $this->createCatalogItem('locations', 'Planta 2');
        $this->store = $this->createCatalogItem('locations', 'Almacén');
    }

    protected function createCatalogItem(string $table, string $name, bool $active = true): int
    {
        assert(in_array($table, ['asset_categories', 'locations'], true));
        $this->pdo->prepare("INSERT INTO {$table} (name, is_active, created_at, updated_at) VALUES (?, ?, NOW(), NOW())")
            ->execute([$name . ' ' . bin2hex(random_bytes(3)), $active ? 1 : 0]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    protected function assetPayload(array $overrides = []): array
    {
        static $sequence = 0;
        ++$sequence;

        return $overrides + [
            'code' => sprintf('POR-%04d', $sequence),
            'serialNumber' => sprintf('SN-%04d-%s', $sequence, bin2hex(random_bytes(2))),
            'type' => 'laptop',
            'categoryId' => $this->assetCategory,
            'manufacturer' => 'Lenovo',
            'model' => 'ThinkPad T14',
            'locationId' => $this->location,
        ];
    }

    /**
     * Da de alta un activo con la sesión actual y devuelve su ficha.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<array-key, mixed>
     */
    protected function newAsset(array $overrides = []): array
    {
        $response = $this->request('POST', '/api/v1/assets', $this->assetPayload($overrides));
        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());

        return $this->data($response);
    }

    /**
     * Activo dado de alta por la administradora (cambia de sesión).
     *
     * @param array<string, mixed> $overrides
     */
    protected function assetCreatedByAdmin(array $overrides = []): int
    {
        $this->as($this->admin);
        $id = $this->newAsset($overrides)['id'];
        self::assertIsInt($id);

        return $id;
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function asset(int $id): array
    {
        $response = $this->request('GET', "/api/v1/assets/{$id}");
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return $this->data($response);
    }

    /**
     * @param array<string, mixed> $body
     */
    protected function assign(int $assetId, int $userId, array $body = []): ResponseInterface
    {
        return $this->request('POST', "/api/v1/assets/{$assetId}/assign", ['userId' => $userId] + $body);
    }

    /**
     * @param array<string, mixed> $body
     */
    protected function returnAsset(int $assetId, array $body = []): ResponseInterface
    {
        return $this->request('POST', "/api/v1/assets/{$assetId}/return", $body);
    }

    protected function assetStatus(int $assetId, string $status): ResponseInterface
    {
        return $this->request('POST', "/api/v1/assets/{$assetId}/status", ['status' => $status]);
    }

    /**
     * Línea de tiempo del activo en orden cronológico: «campo:antes→después».
     *
     * @return list<string>
     */
    protected function assetHistory(int $assetId): array
    {
        $statement = $this->pdo->prepare('SELECT field, old_value, new_value FROM asset_history WHERE asset_id = ? ORDER BY id');
        $statement->execute([$assetId]);

        return array_values(array_map(
            static fn(array $row): string => sprintf('%s:%s→%s', (string) $row['field'], (string) ($row['old_value'] ?? ''), (string) ($row['new_value'] ?? '')),
            $statement->fetchAll(),
        ));
    }
}
