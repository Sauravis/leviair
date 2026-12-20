/**
 * Códigos de permiso de la API. La interfaz comprueba permisos, nunca nombres de rol.
 * Ocultar opciones es solo comodidad: la autorización real la hace el backend.
 */
export const Permission = {
  UsersView: 'users.view',
  UsersManage: 'users.manage',
  DepartmentsManage: 'departments.manage',
  GroupsManage: 'groups.manage',
} as const;

export type PermissionCode = (typeof Permission)[keyof typeof Permission];

export type RoleCode = 'user' | 'technician' | 'supervisor' | 'admin';

export const ROLE_CODES: readonly RoleCode[] = ['user', 'technician', 'supervisor', 'admin'];
