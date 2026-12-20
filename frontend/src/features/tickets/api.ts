import { keepPreviousData, useQuery } from '@tanstack/react-query';

import { apiDelete, apiGet, apiPatch, apiPost, apiUpload, queryString } from '@/api/client';
import type { PageMeta } from '@/features/users/api';

export type TicketStatus = 'new' | 'assigned' | 'in_progress' | 'pending' | 'resolved' | 'closed' | 'reopened';
export type TicketType = 'incident' | 'request';

export const TICKET_STATUSES: readonly TicketStatus[] = ['new', 'assigned', 'in_progress', 'pending', 'resolved', 'closed', 'reopened'];
export const TICKET_TYPES: readonly TicketType[] = ['incident', 'request'];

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
}

export interface Ticket extends TicketSummary {
  description: string;
  requester: Reference & { email: string };
  createdBy: Reference;
  attachments: Attachment[];
  activity: ActivityEntry[];
  allowed: TicketAllowed;
}

export interface TicketCatalog {
  categories: (Reference & { description: string | null })[];
  priorities: Priority[];
  groups: Reference[];
}

export interface TicketCategory {
  id: number;
  name: string;
  description: string | null;
  defaultGroup: Reference | null;
  isActive: boolean;
  ticketCount: number;
}

export type TicketView = '' | 'assignedToMe' | 'unassigned' | 'mine';

export interface TicketFilters {
  view: TicketView;
  search: string;
  status: TicketStatus | 'open' | '';
  priority: string;
  type: TicketType | '';
  page: number;
}

export interface TicketInput {
  type: TicketType;
  title: string;
  description: string;
  categoryId: number;
  requesterId?: number;
  priority?: string;
  groupId?: number;
  assigneeId?: number;
}

export type TicketChanges = Partial<{
  title: string;
  description: string;
  type: TicketType;
  categoryId: number;
  priority: string;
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
  assignees: (groupId: number | null) => ['tickets', 'assignees', groupId] as const,
  requesters: (search: string) => ['tickets', 'requesters', search] as const,
  categories: ['ticket-categories'] as const,
};

const VIEW_PARAMS: Record<TicketView, Record<string, string>> = {
  '': {},
  assignedToMe: { assignee: 'me' },
  unassigned: { assignee: 'none' },
  mine: { requester: 'me' },
};

export function useTickets(filters: TicketFilters) {
  return useQuery({
    queryKey: ticketsKeys.list(filters),
    queryFn: ({ signal }) =>
      apiGet<{ data: TicketSummary[]; meta: PageMeta }>(
        `/tickets${queryString({
          ...VIEW_PARAMS[filters.view],
          search: filters.search.trim(),
          status: filters.status,
          priority: filters.priority,
          type: filters.type,
          page: filters.page,
        })}`,
        { signal },
      ),
    placeholderData: keepPreviousData,
  });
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
};

export const categoriesApi = {
  create: (input: CategoryInput) => apiPost<{ data: TicketCategory }>('/ticket-categories', input),
  update: (id: number, input: CategoryInput) => apiPatch<{ data: TicketCategory }>(`/ticket-categories/${id}`, input),
  remove: (id: number) => apiDelete(`/ticket-categories/${id}`),
};

/** Tamaño máximo de un adjunto (debe coincidir con AttachmentService::MAX_BYTES). */
export const MAX_ATTACHMENT_BYTES = 10 * 1024 * 1024;
