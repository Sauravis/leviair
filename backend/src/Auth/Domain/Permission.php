<?php

declare(strict_types=1);

namespace Leviair\Auth\Domain;

/**
 * Códigos de permiso. El código comprueba permisos, nunca nombres de rol.
 * Deben coincidir con la tabla permissions (migraciones CreateAccessControl y AddTicketPermissions).
 */
final class Permission
{
    public const string USERS_VIEW = 'users.view';
    public const string USERS_MANAGE = 'users.manage';
    public const string DEPARTMENTS_MANAGE = 'departments.manage';
    public const string GROUPS_MANAGE = 'groups.manage';

    /** Crear tickets y consultar los propios (todos los roles). */
    public const string TICKETS_CREATE = 'tickets.create';
    /** Atender los tickets de sus grupos de soporte o asignados a uno mismo. */
    public const string TICKETS_HANDLE = 'tickets.handle';
    /** Ver y gestionar todos los tickets y reasignarlos entre grupos. */
    public const string TICKETS_VIEW_ALL = 'tickets.view_all';
    public const string CATEGORIES_MANAGE = 'categories.manage';
    public const string SLA_MANAGE = 'sla.manage';
}
