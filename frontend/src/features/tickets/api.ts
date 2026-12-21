import { keepPreviousData, useQuery } from '@tanstack/react-query';

import { apiDelete, apiGet, apiPatch, apiPost, apiRequest, apiUpload, queryString } from '@/api/client';
import type { LinkedAsset } from '@/features/assets/api';
import type { PageMeta } from '@/features/users/api';

export type TicketStatus = 'new' | 'assigned' | 'in_progress' | 'pending' | 'resolved' | 'closed' | 'reopened';
export type TicketType = 'incident' | 'request';

export const TICKET_STATUSES: readonly TicketStatus[] = ['new', 'assigned', 'in_progress', 'pending', 'resolved', 'closed', 'reopened'];
export const TICKET_TYPES: readonly TicketType[] = ['incident', 'request'];

/** Impacto y urgencia (ITIL): la prioridad se deriva de ambos con la matriz de prioridad. */
export type Level = 'high' | 'medium' | 'low';
export const LEVELS: readonly Level[] = ['high', 'medium', 'low'];

export type SlaState = 'on_track' | 'at_risk' | 'breached' | 'met' | 'paused';

export interface SlaTargets {
  responseMinutes: number;
  resolutionMinutes: number;
}

/** Seguimiento SLA de un ticket. Solo lo recibe el soporte. */
export interface TicketSla {
  state: SlaState;
  response: { dueAt: string; state: SlaState; respondedAt: string | null } | null;
  resolution: { dueAt: string; state: SlaState; pausedSince: string | null } | null;
  targets: SlaTargets;
}

export type PriorityMatrix = Record<Level, Record<Level, string>>;

export interface PriorityTarget extends Priority, SlaTargets {}

export interface Reference {
  id: number;
  name: string;
}

export interface Priority {
  code: string;
  name: string;
}

export interface TicketSummary {
  id: number;
  code: string;
  type: TicketType;
  title: string;
  status: TicketStatus;
  priority: Priority;
  impact: Level;
  urgency: Level;
  /** Solo para el soporte. */
  sla?: TicketSla | null;
  category: Reference;
  group: Reference | null;
  assignee: Reference | null;
  requester: Reference;
  createdAt: string;
  updatedAt: string;
  resolvedAt: string | null;
  closedAt: string | null;
}

export interface Attachment {
  id: number;
  name: string;
  mime: string;
  size: number;
  uploadedBy: Reference;
  createdAt: string;
}

export type ActivityEntry =
  | { kind: 'comment'; id: number; author: Reference | null; body: string; internal: boolean; createdAt: string }
  | { kind: 'change'; id: number; author: Reference | null; field: string; oldValue: string | null; newValue: string | null; createdAt: string };

/** Acciones que la API permite al usuario actual sobre el ticket. */
export interface TicketAllowed {
  edit: boolean;
  classify: boolean;
  changeGroup: boolean;
  statuses: TicketStatus[];
  comment: boolean;
  internalNotes: boolean;
  upload: boolean;
  /** Vincular y desvincular activos (soporte con acceso al inventario). */
  linkAssets: boolean;
}

export interface Ticket extends TicketSummary {
  description: string;
  requester: Reference & { email: string };
  createdBy: Reference;
  attachments: Attachment[];
  assets: LinkedAsset[];
  activity: ActivityEntry[];
  allowed: TicketAllowed;
}

export interface TicketCatalog {
  categories: (Reference & { description: string | null })[];
  /** Con objetivos SLA para el soporte. */
  priorities: (Priority & Partial<SlaTargets>)[];
  groups: Reference[];
  /** Solo para el soporte. */
  matrix: PriorityMatrix | null;
}

export interface TicketQueues {
  mine: number;
  unassigned: number;
  atRisk: number;
  breached: number;
}

export interface TicketCategory {
  id: number;
  name: string;
  description: string | null;
  defaultGroup: Reference | null;
  isActive: boolean;
  ticketCount: number;
}

export type TicketView = '' | 'assignedToMe' | 'unassigned' | 'atRisk' | 'breached' | 'mine';
export type TicketSort = '' | 'due';

export interface TicketFilters {
  view: TicketView;
  search: string;
  status: TicketStatus | 'open' | '';
  priority: string;
  type: TicketType | '';
  sort: TicketSort;
  page: number;
}

export interface TicketInput {
  type: TicketType;
  title: string;
  description: string;
  categoryId: number;
  requesterId?: number;
  impact?: Level;
  urgency?: Level;
  groupId?: number;
  assigneeId?: number;
  assetIds?: number[];
}

export type TicketChanges = Partial<{
  title: string;
  description: string;
  type: TicketType;
  categoryId: number;
  impact: Level;
  urgency: Level;
  groupId: number | null;
  assigneeId: number | null;
}>;

export interface CategoryInput {
  name: string;
  description: string | null;
  defaultGroupId: number | null;
  isActive: boolean;
}

export const ticketsKeys = {
  all: ['tickets'] as const,
  list: (filters: TicketFilters) => ['tickets', 'list', filters] as const,
  detail: (id: number) => ['tickets', 'detail', id] as const,
  catalog: ['tickets', 'catalog'] as const,
  queues: ['tickets', 'queues'] as const,
  workload: ['tickets', 'workload'] as const,
  assignees: (groupId: number | null) => ['tickets', 'assignees', groupId] as const,
  requesters: (search: string) => ['tickets', 'requesters', search] as const,
  categories: ['ticket-categories'] as const,
};

/**
 * Parámetros de cada bandeja. Coinciden con los contadores de GET /tickets/queues:
 * «Sin asignar» se limita a los grupos propios salvo para quien ve todos los tickets.
 */
function viewParams(view: TicketView, seesAll: boolean): Record<string, string> {
  switch (view) {
    case 'assignedToMe':
      return { assignee: 'me' };
    case 'unassigned':
      return seesAll ? { assignee: 'none' } : { assignee: 'none', groups: 'mine' };
    case 'atRisk':
      return { sla: 'at_risk' };
    case 'breached':
      return { sla: 'breached' };
    case 'mine':
      return { requester: 'me' };
    default:
      return {};
  }
}

export function useTickets(filters: TicketFilters, seesAll: boolean) {
  return useQuery({
    queryKey: [...ticketsKeys.list(filters), seesAll],
    queryFn: ({ signal }) =>
      apiGet<{ data: TicketSummary[]; meta: PageMeta }>(
        `/tickets${queryString({
          ...viewParams(filters.view, seesAll),
          search: filters.search.trim(),
          status: filters.status,
          priority: filters.priority,
          type: filters.type,
          sort: filters.sort,
          page: filters.page,
        })}`,
        { signal },
      ),
    placeholderData: keepPreviousData,
  });
}

/** Contadores de las bandejas del soporte; se refrescan cada minuto. */
export function useTicketQueues(enabled: boolean) {
  return useQuery({
    queryKey: ticketsKeys.queues,
    queryFn: ({ signal }) => apiGet<{ data: TicketQueues }>('/tickets/queues', { signal }).then((response) => response.data),
    enabled,
    refetchInterval: 60_000,
  });
}

export interface WorkloadCounts {
  open: number;
  pending: number;
  breached: number;
}

export interface TicketWorkload {
  unassigned: WorkloadCounts;
  assignees: (WorkloadCounts & { user: Reference })[];
}

/** Tickets abiertos por responsable (solo supervisión). */
export function useTicketWorkload(enabled: boolean) {
  return useQuery({
    queryKey: ticketsKeys.workload,
    queryFn: ({ signal }) => apiGet<{ data: TicketWorkload }>('/tickets/workload', { signal }).then((response) => response.data),
    enabled,
    refetchInterval: 60_000,
  });
}

/** Prioridad que corresponde a un impacto y una urgencia según la matriz. */
export function priorityFor(matrix: PriorityMatrix | null | undefined, impact: Level, urgency: Level): string | undefined {
  return matrix?.[impact][urgency];
}

export function useTicket(id: number) {
  return useQuery({
    queryKey: ticketsKeys.detail(id),
    queryFn: ({ signal }) => apiGet<{ data: Ticket }>(`/tickets/${id}`, { signal }).then((response) => response.data),
  });
}

export function useTicketCatalog() {
  return useQuery({
    queryKey: ticketsKeys.catalog,
    queryFn: ({ signal }) => apiGet<{ data: TicketCatalog }>('/tickets/catalog', { signal }).then((response) => response.data),
    staleTime: 5 * 60 * 1000,
  });
}

export function useAssignees(groupId: number | null, enabled: boolean) {
  return useQuery({
    queryKey: ticketsKeys.assignees(groupId),
    queryFn: ({ signal }) =>
      apiGet<{ data: Reference[] }>(`/tickets/assignees${queryString({ groupId })}`, { signal }).then((response) => response.data),
    enabled,
  });
}

export function useRequesters(search: string) {
  const term = search.trim();
  return useQuery({
    queryKey: ticketsKeys.requesters(term),
    queryFn: ({ signal }) =>
      apiGet<{ data: (Reference & { email: string })[] }>(`/tickets/requesters${queryString({ search: term })}`, { signal }).then(
        (response) => response.data,
      ),
    enabled: term.length >= 2,
  });
}

export function useTicketCategories() {
  return useQuery({
    queryKey: ticketsKeys.categories,
    queryFn: ({ signal }) => apiGet<{ data: TicketCategory[] }>('/ticket-categories', { signal }).then((response) => response.data),
  });
}

export const ticketsApi = {
  create: (input: TicketInput) => apiPost<{ data: Ticket }>('/tickets', input).then((response) => response.data),
  update: (id: number, changes: TicketChanges) => apiPatch<{ data: Ticket }>(`/tickets/${id}`, changes).then((response) => response.data),
  changeStatus: (id: number, status: TicketStatus, comment?: string) =>
    apiPost<{ data: Ticket }>(`/tickets/${id}/status`, comment ? { status, comment } : { status }).then((response) => response.data),
  comment: (id: number, body: string, internal: boolean) =>
    apiPost<{ data: Ticket }>(`/tickets/${id}/comments`, { body, internal }).then((response) => response.data),
  upload: (id: number, file: File) => {
    const form = new FormData();
    form.append('file', file);
    return apiUpload<{ data: Ticket }>(`/tickets/${id}/attachments`, form).then((response) => response.data);
  },
  attachmentUrl: (ticketId: number, attachmentId: number) => `/api/v1/tickets/${ticketId}/attachments/${attachmentId}`,
  linkAsset: (id: number, assetId: number) => apiPost<{ data: Ticket }>(`/tickets/${id}/assets`, { assetId }).then((response) => response.data),
  unlinkAsset: (id: number, assetId: number) =>
    apiRequest<{ data: Ticket }>('DELETE', `/tickets/${id}/assets/${assetId}`).then((response) => response.data),
};

export const categoriesApi = {
  create: (input: CategoryInput) => apiPost<{ data: TicketCategory }>('/ticket-categories', input),
  update: (id: number, input: CategoryInput) => apiPatch<{ data: TicketCategory }>(`/ticket-categories/${id}`, input),
  remove: (id: number) => apiDelete(`/ticket-categories/${id}`),
};

/** Tamaño máximo de un adjunto (debe coincidir con AttachmentService::MAX_BYTES). */
export const MAX_ATTACHMENT_BYTES = 10 * 1024 * 1024;

/** Extensiones admitidas (deben coincidir con AttachmentService::ALLOWED). El servidor vuelve a comprobar el contenido. */
export const ATTACHMENT_EXTENSIONS = ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'txt', 'log', 'csv', 'docx', 'xlsx', 'pptx', 'odt', 'ods', 'zip'] as const;

/** Comprobación previa a la subida: evita enviar un archivo que el servidor rechazaría por tamaño o extensión. */
export function attachmentProblem(file: Pick<File, 'name' | 'size'>): 'size' | 'type' | null {
  if (file.size > MAX_ATTACHMENT_BYTES) return 'size';
  const extension = file.name.includes('.') ? (file.name.split('.').pop() ?? '').toLowerCase() : '';
  return (ATTACHMENT_EXTENSIONS as readonly string[]).includes(extension) ? null : 'type';
}
