<?php

declare(strict_types=1);

namespace Leviair\Auth\Domain;

/**
 * Códigos de permiso. El código comprueba permisos, nunca nombres de rol.
 * Deben coincidir con la tabla permissions (migración CreateAccessControl).
 */
final class Permission
{
    public const string USERS_VIEW = 'users.view';
    public const string USERS_MANAGE = 'users.manage';
    public const string DEPARTMENTS_MANAGE = 'departments.manage';
    public const string GROUPS_MANAGE = 'groups.manage';
}
