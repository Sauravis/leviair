<?php

declare(strict_types=1);

namespace Leviair\Audit;

/**
 * Catálogo único de acciones auditables: código «módulo.acción» => tipo de entidad.
 *
 * El registro rechaza acciones que no estén aquí (y con otro tipo de entidad),
 * así los nombres no se desvían con el tiempo. Los códigos de versiones
 * anteriores se conservan tal cual en la base de datos (el registro no se
 * reescribe nunca) y se traducen al leer.
 */
final class AuditCatalog
{
    /** @var array<string, string> */
    public const array ACTIONS = [
        'auth.login' => 'user',
        'auth.login_failed' => 'user',
        'auth.locked' => 'user',
        'auth.logout' => 'user',
        'auth.password_changed' => 'user',
        'auth.password_reset_requested' => 'user',
        'auth.password_reset' => 'user',

        'user.created' => 'user',
        'user.updated' => 'user',
        'user.password_set' => 'user',
        'user.sessions_revoked' => 'user',

        'department.created' => 'department',
        'department.updated' => 'department',
        'department.deleted' => 'department',

        'support_group.created' => 'support_group',
        'support_group.updated' => 'support_group',
        'support_group.deleted' => 'support_group',

        'ticket.created' => 'ticket',
        'ticket.updated' => 'ticket',
        'ticket.status_changed' => 'ticket',
        'ticket.attachment_added' => 'ticket',
        'ticket.asset_linked' => 'ticket',
        'ticket.asset_unlinked' => 'ticket',
        'ticket.auto_closed' => 'ticket',
        'ticket.sla_breached' => 'ticket',

        'ticket_category.created' => 'ticket_category',
        'ticket_category.updated' => 'ticket_category',
        'ticket_category.deleted' => 'ticket_category',

        'sla_policy.updated' => 'sla_policy',

        'asset.created' => 'asset',
        'asset.updated' => 'asset',
        'asset.assigned' => 'asset',
        'asset.reassigned' => 'asset',
        'asset.returned' => 'asset',
        'asset.status_changed' => 'asset',

        'asset_category.created' => 'asset_category',
        'asset_category.updated' => 'asset_category',
        'asset_category.deleted' => 'asset_category',

        'location.created' => 'location',
        'location.updated' => 'location',
        'location.deleted' => 'location',
    ];

    /** Códigos guardados por versiones anteriores (hasta 0.5.0) => código actual. */
    public const array LEGACY_ACTIONS = [
        'group.created' => 'support_group.created',
        'group.updated' => 'support_group.updated',
        'group.deleted' => 'support_group.deleted',
        'category.created' => 'ticket_category.created',
        'category.updated' => 'ticket_category.updated',
        'category.deleted' => 'ticket_category.deleted',
        'sla.updated' => 'sla_policy.updated',
    ];

    /** Tipos de entidad de versiones anteriores => tipo actual. */
    public const array LEGACY_ENTITY_TYPES = [
        'priority' => 'sla_policy',
    ];

    public static function entityTypeOf(string $action): ?string
    {
        return self::ACTIONS[$action] ?? null;
    }

    /** Código actual de una acción guardada (las desconocidas se devuelven tal cual). */
    public static function canonical(string $action): string
    {
        return self::LEGACY_ACTIONS[$action] ?? $action;
    }

    public static function canonicalEntityType(?string $entityType): ?string
    {
        return $entityType === null ? null : (self::LEGACY_ENTITY_TYPES[$entityType] ?? $entityType);
    }

    public static function moduleOf(string $action): string
    {
        return explode('.', self::canonical($action), 2)[0];
    }

    /**
     * Códigos guardados que corresponden a una acción actual (ella misma y sus alias).
     *
     * @return list<string>
     */
    public static function storedCodes(string $action): array
    {
        return [$action, ...array_keys(array_filter(self::LEGACY_ACTIONS, static fn(string $current): bool => $current === $action))];
    }

    /**
     * Códigos guardados de todas las acciones de un módulo.
     *
     * @return list<string>
     */
    public static function storedCodesOfModule(string $module): array
    {
        $codes = [];
        foreach (array_keys(self::ACTIONS) as $action) {
            if (self::moduleOf($action) === $module) {
                array_push($codes, ...self::storedCodes($action));
            }
        }

        return $codes;
    }

    /**
     * @return list<string>
     */
    public static function storedEntityTypes(string $entityType): array
    {
        return [$entityType, ...array_keys(array_filter(self::LEGACY_ENTITY_TYPES, static fn(string $current): bool => $current === $entityType))];
    }

    /**
     * @return list<string>
     */
    public static function modules(): array
    {
        return array_values(array_unique(array_map(self::moduleOf(...), array_keys(self::ACTIONS))));
    }

    /**
     * @return list<string>
     */
    public static function entityTypes(): array
    {
        return array_values(array_unique(array_values(self::ACTIONS)));
    }
}
