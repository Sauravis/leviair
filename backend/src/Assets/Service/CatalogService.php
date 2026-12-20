<?php

declare(strict_types=1);

namespace Leviair\Assets\Service;

use Leviair\Assets\Domain\Catalog;
use Leviair\Assets\Repository\CatalogRepository;
use Leviair\Audit\AuditLogger;
use Leviair\Auth\Domain\AuthenticatedUser;
use Leviair\Shared\Clock\Clock;
use Leviair\Shared\Database\TransactionRunner;
use Leviair\Shared\Http\ApiException;
use Leviair\Shared\Http\ClientContext;
use Leviair\Shared\Http\Input;
use PDOException;

/**
 * Categorías de activos y ubicaciones (administración). Con activos no se borran:
 * se desactivan y dejan de ofrecerse en altas y ediciones, pero los activos que ya
 * las tienen las conservan.
 *
 * @phpstan-import-type CatalogItem from CatalogRepository
 */
final readonly class CatalogService
{
    public function __construct(
        private CatalogRepository $catalogs,
        private AuditLogger $audit,
        private TransactionRunner $transactions,
        private Clock $clock,
    ) {}

    /**
     * @return CatalogItem
     */
    public function create(Catalog $catalog, AuthenticatedUser $actor, Input $input, ClientContext $client): array
    {
        $fields = $this->fields($catalog, $input, null);

        $id = $this->transactions->run(function () use ($catalog, $actor, $client, $fields): int {
            $id = $this->catalogs->insert($catalog, $fields['name'], $fields['description'], $fields['isActive'], $this->now());
            $this->audit->record($actor->id, $catalog->entity() . '.created', $catalog->entity(), $id, $client, null, $fields);

            return $id;
        });

        return $this->item($catalog, $id);
    }

    /**
     * @return CatalogItem
     */
    public function update(Catalog $catalog, AuthenticatedUser $actor, int $id, Input $input, ClientContext $client): array
    {
        $current = $this->item($catalog, $id);
        $fields = $this->fields($catalog, $input, $current);

        $this->transactions->run(function () use ($catalog, $actor, $client, $id, $fields, $current): void {
            $this->catalogs->update($catalog, $id, $fields['name'], $fields['description'], $fields['isActive'], $this->now());
            $this->audit->record($actor->id, $catalog->entity() . '.updated', $catalog->entity(), $id, $client, self::auditView($current), $fields);
        });

        return $this->item($catalog, $id);
    }

    public function delete(Catalog $catalog, AuthenticatedUser $actor, int $id, ClientContext $client): void
    {
        $current = $this->item($catalog, $id);
        if ($current['assetCount'] > 0) {
            throw ApiException::conflict('catalog_in_use', $catalog->inUse());
        }

        try {
            $this->transactions->run(function () use ($catalog, $actor, $client, $id, $current): void {
                $this->catalogs->delete($catalog, $id);
                $this->audit->record($actor->id, $catalog->entity() . '.deleted', $catalog->entity(), $id, $client, self::auditView($current));
            });
        } catch (PDOException $e) {
            // Un activo la ha empezado a usar justo ahora: la clave foránea (RESTRICT) impide el borrado.
            if (($e->errorInfo[1] ?? null) === 1451) {
                throw ApiException::conflict('catalog_in_use', $catalog->inUse());
            }

            throw $e;
        }
    }

    /**
     * @param CatalogItem|null $current
     *
     * @return array{name: string, description: string|null, isActive: bool}
     */
    private function fields(Catalog $catalog, Input $input, ?array $current): array
    {
        $name = $current === null || $input->has('name') ? $input->string('name', 120) : $current['name'];
        $description = $input->has('description') ? $input->string('description', 255, required: false) : ($current['description'] ?? null);
        $isActive = $input->bool('isActive', required: false) ?? $current['isActive'] ?? true;

        if ($name !== null && $this->catalogs->nameExists($catalog, $name, $current['id'] ?? null)) {
            $input->addError('name', $catalog->duplicateName());
        }
        $input->validate();
        assert($name !== null);

        return ['name' => $name, 'description' => $description, 'isActive' => $isActive];
    }

    /**
     * @return CatalogItem
     */
    private function item(Catalog $catalog, int $id): array
    {
        return $this->catalogs->find($catalog, $id) ?? throw ApiException::notFound($catalog->notFound());
    }

    /**
     * @param CatalogItem $item
     *
     * @return array{name: string, description: string|null, isActive: bool}
     */
    private static function auditView(array $item): array
    {
        return ['name' => $item['name'], 'description' => $item['description'], 'isActive' => $item['isActive']];
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }
}
