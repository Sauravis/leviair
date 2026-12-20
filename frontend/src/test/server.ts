import { http, HttpResponse } from 'msw';
import { setupServer } from 'msw/node';

import type { SessionUser } from '@/features/auth/api';
import type { Health } from '@/features/system/api/health';
import { Permission, type RoleCode } from '@/lib/permissions';

export const healthyResponse: Health = {
  status: 'ok',
  service: 'LEVIAIR',
  version: '0.6.0',
  checks: { database: 'ok' },
  time: '2026-12-20T10:00:00+00:00',
};

export const CSRF_TOKEN = 'a'.repeat(64);

/** Permisos de cada rol, como los define la migración de control de acceso. */
const ROLE_PERMISSIONS: Record<RoleCode, string[]> = {
  user: [Permission.TicketsCreate],
  technician: [Permission.AssetsRepair, Permission.AssetsView, Permission.TicketsCreate, Permission.TicketsHandle],
  supervisor: [
    Permission.AssetsManage,
    Permission.AssetsRepair,
    Permission.AssetsView,
    Permission.TicketsCreate,
    Permission.TicketsHandle,
    Permission.TicketsViewAll,
    Permission.UsersView,
  ],
  admin: [
    Permission.AssetCatalogsManage,
    Permission.AssetsManage,
    Permission.AssetsRepair,
    Permission.AssetsView,
    Permission.AuditView,
    Permission.CategoriesManage,
    Permission.DepartmentsManage,
    Permission.GroupsManage,
    Permission.SlaManage,
    Permission.TicketsCreate,
    Permission.TicketsHandle,
    Permission.TicketsViewAll,
    Permission.UsersManage,
    Permission.UsersView,
  ],
};

const ROLE_NAMES: Record<RoleCode, string> = {
  user: 'Usuario',
  technician: 'Técnico',
  supervisor: 'Supervisor',
  admin: 'Administrador',
};

export function sessionUser(role: RoleCode, overrides: Partial<SessionUser> = {}): SessionUser {
  return {
    id: 1,
    name: `Persona ${ROLE_NAMES[role]}`,
    email: `${role}@leviair.local`,
    role: { code: role, name: ROLE_NAMES[role] },
    permissions: ROLE_PERMISSIONS[role],
    ...overrides,
  };
}

export function unauthenticated() {
  return HttpResponse.json({ error: { code: 'unauthenticated', message: 'Debes iniciar sesión.' } }, { status: 401 });
}

/** Simula una sesión abierta con el rol indicado. */
export function mockSession(role: RoleCode, overrides: Partial<SessionUser> = {}): SessionUser {
  const user = sessionUser(role, overrides);
  server.use(http.get('/api/v1/auth/me', () => HttpResponse.json({ data: { user, csrfToken: CSRF_TOKEN } })));
  return user;
}

/** Manejadores por defecto: sin sesión y la API sana. */
export const handlers = [
  http.get('/api/v1/health', () => HttpResponse.json({ data: healthyResponse })),
  http.get('/api/v1/auth/me', () => unauthenticated()),
  http.get('/api/v1/notifications/unread-count', () => HttpResponse.json({ data: { unread: 0 } })),
  http.get('/api/v1/assets/mine', () => HttpResponse.json({ data: [] })),
  http.get('/api/v1/assets', () => HttpResponse.json({ data: [], meta: { page: 1, perPage: 20, total: 0, totalPages: 1 } })),
  http.get('/api/v1/tickets/queues', () => HttpResponse.json({ data: { mine: 0, unassigned: 0, atRisk: 0, breached: 0 } })),
];

export const server = setupServer(...handlers);
