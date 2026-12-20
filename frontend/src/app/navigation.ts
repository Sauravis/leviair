import { es } from '@/i18n/es';
import { Permission, type PermissionCode } from '@/lib/permissions';

export interface NavItem {
  to: string;
  label: string;
  /** Basta con tener uno de estos permisos. Sin permisos: visible para cualquier sesión. */
  anyOf?: PermissionCode[];
}

export const NAV_ITEMS: NavItem[] = [
  { to: '/', label: es.nav.home },
  { to: '/tickets', label: es.nav.tickets, anyOf: [Permission.TicketsCreate] },
  { to: '/mis-equipos', label: es.nav.myAssets },
  { to: '/activos', label: es.nav.assets, anyOf: [Permission.AssetsView] },
  { to: '/usuarios', label: es.nav.users, anyOf: [Permission.UsersView] },
  { to: '/departamentos', label: es.nav.departments, anyOf: [Permission.DepartmentsManage] },
  { to: '/grupos', label: es.nav.groups, anyOf: [Permission.GroupsManage] },
  { to: '/categorias', label: es.nav.categories, anyOf: [Permission.CategoriesManage] },
  { to: '/categorias-activos', label: es.nav.assetCategories, anyOf: [Permission.AssetCatalogsManage] },
  { to: '/ubicaciones', label: es.nav.locations, anyOf: [Permission.AssetCatalogsManage] },
  { to: '/sla', label: es.nav.sla, anyOf: [Permission.SlaManage, Permission.TicketsViewAll, Permission.TicketsHandle] },
  { to: '/auditoria', label: es.nav.audit, anyOf: [Permission.AuditView] },
  { to: '/notificaciones', label: es.nav.notifications },
  { to: '/cuenta', label: es.nav.account },
];

export function visibleNavItems(can: (permission: PermissionCode) => boolean): NavItem[] {
  return NAV_ITEMS.filter((item) => !item.anyOf || item.anyOf.some(can));
}
