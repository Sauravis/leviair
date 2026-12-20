import { keepPreviousData, useQuery } from '@tanstack/react-query';

import { apiDelete, apiGet, apiPatch, apiPost, queryString } from '@/api/client';
import type { Reference, TicketSummary } from '@/features/tickets/api';
import type { PageMeta } from '@/features/users/api';

export type AssetStatus = 'available' | 'assigned' | 'in_repair' | 'retired';
export type AssetType = 'laptop' | 'desktop' | 'monitor' | 'printer' | 'phone' | 'server' | 'peripheral' | 'other';

export const ASSET_STATUSES: readonly AssetStatus[] = ['available', 'assigned', 'in_repair', 'retired'];
export const ASSET_TYPES: readonly AssetType[] = ['laptop', 'desktop', 'monitor', 'printer', 'phone', 'server', 'peripheral', 'other'];

export interface AssetSummary {
  id: number;
  code: string;
  serialNumber: string | null;
  type: AssetType;
  category: Reference;
  manufacturer: string;
  model: string;
  status: AssetStatus;
  location: Reference | null;
  assignee: Reference | null;
  warrantyEnd: string | null;
  updatedAt: string;
}

export interface AssetAssignment {
  id: number;
  user: Reference;
  assignedBy: Reference;
  assignedAt: string;
  assignNotes: string | null;
  returnedBy: Reference | null;
  returnedAt: string | null;
  returnNotes: string | null;
}

export interface AssetHistoryEntry {
  id: number;
  author: Reference | null;
  field: string;
  oldValue: string | null;
  newValue: string | null;
  createdAt: string;
}

/** Cambios de estado explícitos: reparación (ida y vuelta) y retirada. */
export type AssetStatusRequest = 'in_repair' | 'available' | 'retired';

/** Acciones que la API permite al usuario actual sobre el activo. */
export interface AssetAllowed {
  edit: boolean;
  assign: boolean;
  return: boolean;
  statuses: AssetStatusRequest[];
}

export interface Asset extends AssetSummary {
  description: string | null;
  purchaseDate: string | null;
  /** Solo para quien gestiona el inventario (assets.manage). */
  supplier?: string | null;
  /** Solo para quien gestiona el inventario (assets.manage). */
  cost?: number | null;
  notes: string | null;
  assignedAt: string | null;
  createdBy: Reference;
  createdAt: string;
  retiredAt: string | null;
  assignments: AssetAssignment[];
  history: AssetHistoryEntry[];
  /** Solo los tickets que el usuario puede ver. */
  tickets: TicketSummary[];
  allowed: AssetAllowed;
}

/** Equipo propio (Mis equipos): sin datos internos. */
export interface MyAsset {
  id: number;
  code: string;
  serialNumber: string | null;
  type: AssetType;
  category: string;
  manufacturer: string;
  model: string;
  status: AssetStatus;
  location: Reference | null;
  warrantyEnd: string | null;
  assignedAt: string | null;
}

/** Activo vinculado a un ticket. Estado y responsable solo para el soporte con acceso al inventario. */
export interface LinkedAsset {
  id: number;
  code: string;
  type: AssetType;
  manufacturer: string;
  model: string;
  status?: AssetStatus;
  assignee?: Reference | null;
}

export interface AssetCatalog {
  types: AssetType[];
  statuses: AssetStatus[];
  categories: Reference[];
  locations: Reference[];
}

export type AssetSort = '' | 'updated' | 'warranty';

export interface AssetFilters {
  search: string;
  status: AssetStatus | 'in_service' | '';
  type: AssetType | '';
  categoryId: string;
  locationId: string;
  assigneeId: string;
  sort: AssetSort;
  page: number;
}

export interface AssetInput {
  code: string;
  serialNumber: string | null;
  type: AssetType;
  categoryId: number;
  manufacturer: string;
  model: string;
  description: string | null;
  locationId: number | null;
  purchaseDate: string | null;
  supplier: string | null;
  cost: number | null;
  warrantyEnd: string | null;
  notes: string | null;
}

/** Categorías de activos y ubicaciones: misma forma y misma API. */
export type CatalogKind = 'categories' | 'locations';

export interface CatalogItem {
  id: number;
  name: string;
  description: string | null;
  isActive: boolean;
  assetCount: number;
}

export interface CatalogInput {
  name: string;
  description: string | null;
  isActive: boolean;
}

const CATALOG_PATHS: Record<CatalogKind, string> = {
  categories: '/asset-categories',
  locations: '/locations',
};

export const assetsKeys = {
  all: ['assets'] as const,
  list: (filters: Partial<AssetFilters>) => ['assets', 'list', filters] as const,
  detail: (id: number) => ['assets', 'detail', id] as const,
  catalog: ['assets', 'catalog'] as const,
  mine: ['assets', 'mine'] as const,
  people: (search: string) => ['assets', 'people', search] as const,
  catalogItems: (kind: CatalogKind) => ['asset-catalogs', kind] as const,
};

export function useAssets(filters: Partial<AssetFilters>, enabled = true) {
  return useQuery({
    queryKey: assetsKeys.list(filters),
    queryFn: ({ signal }) =>
      apiGet<{ data: AssetSummary[]; meta: PageMeta }>(
        `/assets${queryString({
          search: filters.search?.trim(),
          status: filters.status,
          type: filters.type,
          categoryId: filters.categoryId,
          locationId: filters.locationId,
          assigneeId: filters.assigneeId,
          sort: filters.sort,
          page: filters.page,
        })}`,
        { signal },
      ),
    placeholderData: keepPreviousData,
    enabled,
  });
}

export function useAsset(id: number) {
  return useQuery({
    queryKey: assetsKeys.detail(id),
    queryFn: ({ signal }) => apiGet<{ data: Asset }>(`/assets/${id}`, { signal }).then((response) => response.data),
  });
}

export function useAssetCatalog(enabled = true) {
  return useQuery({
    queryKey: assetsKeys.catalog,
    queryFn: ({ signal }) => apiGet<{ data: AssetCatalog }>('/assets/catalog', { signal }).then((response) => response.data),
    staleTime: 5 * 60 * 1000,
    enabled,
  });
}

export function useMyAssets() {
  return useQuery({
    queryKey: assetsKeys.mine,
    queryFn: ({ signal }) => apiGet<{ data: MyAsset[] }>('/assets/mine', { signal }).then((response) => response.data),
  });
}

/** Personas activas a las que entregar un equipo (búsqueda a partir de 2 caracteres). */
export function useAssignablePeople(search: string) {
  const term = search.trim();
  return useQuery({
    queryKey: assetsKeys.people(term),
    queryFn: ({ signal }) =>
      apiGet<{ data: (Reference & { email: string })[] }>(`/assets/assignable-users${queryString({ search: term })}`, { signal }).then(
        (response) => response.data,
      ),
    enabled: term.length >= 2,
  });
}

export function useCatalogItems(kind: CatalogKind) {
  return useQuery({
    queryKey: assetsKeys.catalogItems(kind),
    queryFn: ({ signal }) => apiGet<{ data: CatalogItem[] }>(CATALOG_PATHS[kind], { signal }).then((response) => response.data),
  });
}

export const assetsApi = {
  create: (input: AssetInput) => apiPost<{ data: Asset }>('/assets', input).then((response) => response.data),
  update: (id: number, changes: Partial<AssetInput>) => apiPatch<{ data: Asset }>(`/assets/${id}`, changes).then((response) => response.data),
  assign: (id: number, userId: number, notes: string | null, locationId?: number | null) =>
    apiPost<{ data: Asset }>(`/assets/${id}/assign`, { userId, notes, ...(locationId !== undefined && { locationId }) }).then((response) => response.data),
  return: (id: number, notes: string | null, locationId?: number | null) =>
    apiPost<{ data: Asset }>(`/assets/${id}/return`, { notes, ...(locationId !== undefined && { locationId }) }).then((response) => response.data),
  changeStatus: (id: number, status: AssetStatusRequest) =>
    apiPost<{ data: Asset }>(`/assets/${id}/status`, { status }).then((response) => response.data),
};

export const catalogApi = {
  create: (kind: CatalogKind, input: CatalogInput) => apiPost<{ data: CatalogItem }>(CATALOG_PATHS[kind], input),
  update: (kind: CatalogKind, id: number, input: CatalogInput) => apiPatch<{ data: CatalogItem }>(`${CATALOG_PATHS[kind]}/${id}`, input),
  remove: (kind: CatalogKind, id: number) => apiDelete(`${CATALOG_PATHS[kind]}/${id}`),
};

/** Fecha de calendario (AAAA-MM-DD) en formato local, sin desfases de zona horaria. */
export function formatDate(value: string | null): string | null {
  if (!value) return null;
  const [year, month, day] = value.split('-').map(Number);
  if (!year || !month || !day) return value;
  return new Intl.DateTimeFormat('es-ES', { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(Date.UTC(year, month - 1, day)));
}

export function formatCost(value: number | null): string | null {
  if (value === null) return null;
  return new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR' }).format(value);
}
