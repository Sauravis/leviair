<?php

declare(strict_types=1);

namespace Leviair\Assets\Domain;

/**
 * Datos de un activo necesarios para las reglas de negocio (leídos, a menudo, con la fila bloqueada).
 */
final readonly class Asset
{
    public function __construct(
        public int $id,
        public string $code,
        public ?string $serialNumber,
        public AssetType $type,
        public int $categoryId,
        public string $manufacturer,
        public string $model,
        public ?string $description,
        public AssetStatus $status,
        public ?int $locationId,
        public ?int $assigneeId,
        public ?string $purchaseDate,
        public ?string $supplier,
        public ?string $cost,
        public ?string $warrantyEnd,
        public ?string $notes,
    ) {}

    public function isRetired(): bool
    {
        return $this->status === AssetStatus::Retired;
    }
}
