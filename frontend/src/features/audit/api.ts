import { keepPreviousData, useQuery } from '@tanstack/react-query';

import { apiGet, queryString } from '@/api/client';
import type { Reference } from '@/features/tickets/api';
import type { PageMeta } from '@/features/users/api';
import { es } from '@/i18n/es';

/** Quién originó la acción: una persona con sesión, un proceso automático o alguien sin sesión. */
export type ActorType = 'user' | 'system' | 'anonymous';

export interface AuditEntity {
  type: string;
  id: number | null;
  /** Nombre o código actual de la entidad; null si ya no existe. */
  label: string | null;
}

export interface AuditEntrySummary {
  id: number;
  createdAt: string;
  action: string;
  module: string;
  actorType: ActorType;
  actor: Reference | null;
  entity: AuditEntity | null;
  ip: string | null;
}

export type AuditValues = Record<string, unknown> | null;

export interface AuditEntry extends AuditEntrySummary {
  userAgent: string | null;
  oldValues: AuditValues;
  newValues: AuditValues;
  /** Código con el que la guardó una versión anterior, si era distinto. */
  legacyAction: string | null;
}

export interface AuditCatalog {
  modules: string[];
  actions: { code: string; module: string; entityType: string }[];
  entityTypes: string[];
  actorTypes: ActorType[];
}

export interface AuditFilters {
  module: string;
  action: string;
  actorType: string;
  entityType: string;
  entityId: string;
  actorId: string;
  ip: string;
  from: string;
  to: string;
  page: number;
}

export const auditKeys = {
  list: (filters: AuditFilters) => ['audit', 'list', filters] as const,
  detail: (id: number) => ['audit', 'detail', id] as const,
  catalog: ['audit', 'catalog'] as const,
};

export function useAuditEntries(filters: AuditFilters) {
  return useQuery({
    queryKey: auditKeys.list(filters),
    queryFn: ({ signal }) =>
      apiGet<{ data: AuditEntrySummary[]; meta: PageMeta }>(
        `/audit${queryString({
          module: filters.module,
          action: filters.action,
          actorType: filters.actorType,
          entityType: filters.entityType,
          entityId: filters.entityId,
          actorId: filters.actorId,
          ip: filters.ip.trim(),
          from: filters.from,
          to: filters.to,
          page: filters.page,
        })}`,
        { signal },
      ),
    placeholderData: keepPreviousData,
    // Un 422 por un filtro no válido no mejora reintentando.
    retry: false,
  });
}

export function useAuditEntry(id: number) {
  return useQuery({
    queryKey: auditKeys.detail(id),
    queryFn: ({ signal }) => apiGet<{ data: AuditEntry }>(`/audit/${id}`, { signal }).then((response) => response.data),
    retry: false,
  });
}

export function useAuditCatalog() {
  return useQuery({
    queryKey: auditKeys.catalog,
    queryFn: ({ signal }) => apiGet<{ data: AuditCatalog }>('/audit/catalog', { signal }).then((response) => response.data),
    staleTime: Infinity,
  });
}

/** Textos con respaldo: una acción nueva del backend se muestra con su código. */
export const auditLabel = {
  action: (code: string) => es.audit.actions[code] ?? code,
  module: (code: string) => es.audit.modules[code] ?? code,
  entityType: (code: string) => es.audit.entityTypes[code] ?? code,
  origin: (code: string) => es.audit.origins[code] ?? code,
};

/** Ruta de la ficha de la entidad en la interfaz, si la tiene. */
export function entityPath(entity: AuditEntity | null): string | null {
  if (!entity?.id || entity.label === null) return null;
  const paths: Record<string, string> = { ticket: '/tickets', asset: '/activos', user: '/usuarios' };
  const base = paths[entity.type];
  return base ? `${base}/${entity.id}` : null;
}
