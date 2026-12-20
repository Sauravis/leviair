<?php

declare(strict_types=1);

namespace Leviair\Assets\Domain;

/**
 * Catálogos del inventario que configura la administración. Comparten estructura
 * (nombre único, descripción y activo/inactivo) y reglas: en uso no se borran, se desactivan.
 */
enum Catalog: string
{
    case Categories = 'categories';
    case Locations = 'locations';

    public function table(): string
    {
        return match ($this) {
            self::Categories => 'asset_categories',
            self::Locations => 'locations',
        };
    }

    /** Columna de assets que lo referencia. */
    public function assetColumn(): string
    {
        return match ($this) {
            self::Categories => 'category_id',
            self::Locations => 'location_id',
        };
    }

    /** Prefijo de las acciones de auditoría y tipo de entidad. */
    public function entity(): string
    {
        return match ($this) {
            self::Categories => 'asset_category',
            self::Locations => 'location',
        };
    }

    public function notFound(): string
    {
        return match ($this) {
            self::Categories => 'Categoría no encontrada.',
            self::Locations => 'Ubicación no encontrada.',
        };
    }

    public function duplicateName(): string
    {
        return match ($this) {
            self::Categories => 'Ya existe una categoría con este nombre.',
            self::Locations => 'Ya existe una ubicación con este nombre.',
        };
    }

    public function inUse(): string
    {
        return match ($this) {
            self::Categories => 'La categoría tiene activos y no se puede eliminar. Desactívala para que no se use en activos nuevos.',
            self::Locations => 'La ubicación tiene activos y no se puede eliminar. Desactívala para que no se use en activos nuevos.',
        };
    }
}
