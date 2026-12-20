import { keepPreviousData, useQuery } from '@tanstack/react-query';

import { apiDelete, apiGet, apiPatch, apiPost, apiPut, queryString } from '@/api/client';
import type { RoleCode } from '@/lib/permissions';

export interface User {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  isActive: boolean;
  role: { code: RoleCode; name: string };
  department: { id: number; name: string } | null;
  groups: { id: number; name: string }[];
  lastLoginAt: string | null;
  createdAt: string;
  updatedAt: string;
}

export interface Department {
  id: number;
  name: string;
  userCount: number;
}

export interface SupportGroup {
  id: number;
  name: string;
  description: string | null;
  /** Asigna los tickets nuevos al miembro con menos carga. */
  autoAssign: boolean;
  memberCount: number;
}

export interface SupportGroupInput {
  name: string;
  description: string | null;
  autoAssign: boolean;
}

export interface Role {
  code: RoleCode;
  name: string;
  description: string | null;
  permissions: string[];
}

export interface PageMeta {
  page: number;
  perPage: number;
  total: number;
  totalPages: number;
}

export interface UserFilters {
  search: string;
  role: RoleCode | '';
  active: '' | 'true' | 'false';
  page: number;
}

export interface UserInput {
  name: string;
  email: string;
  role: RoleCode;
  departmentId: number | null;
  groupIds: number[];
  phone: string | null;
  isActive: boolean;
  password?: string;
}

export const usersKeys = {
  all: ['users'] as const,
  list: (filters: UserFilters) => ['users', 'list', filters] as const,
  detail: (id: number) => ['users', 'detail', id] as const,
};

export function useUsers(filters: UserFilters) {
  return useQuery({
    queryKey: usersKeys.list(filters),
    queryFn: ({ signal }) =>
      apiGet<{ data: User[]; meta: PageMeta }>(
        `/users${queryString({ search: filters.search.trim(), role: filters.role, active: filters.active, page: filters.page })}`,
        { signal },
      ),
    placeholderData: keepPreviousData,
  });
}

export function useUser(id: number) {
  return useQuery({
    queryKey: usersKeys.detail(id),
    queryFn: ({ signal }) => apiGet<{ data: User }>(`/users/${id}`, { signal }).then((response) => response.data),
  });
}

export function useRoles() {
  return useQuery({
    queryKey: ['roles'],
    queryFn: ({ signal }) => apiGet<{ data: Role[] }>('/roles', { signal }).then((response) => response.data),
    staleTime: Infinity,
  });
}

export function useDepartments() {
  return useQuery({
    queryKey: ['departments'],
    queryFn: ({ signal }) => apiGet<{ data: Department[] }>('/departments', { signal }).then((response) => response.data),
  });
}

export function useSupportGroups() {
  return useQuery({
    queryKey: ['support-groups'],
    queryFn: ({ signal }) => apiGet<{ data: SupportGroup[] }>('/support-groups', { signal }).then((response) => response.data),
  });
}

export const usersApi = {
  create: (input: UserInput) => apiPost<{ data: User }>('/users', input).then((response) => response.data),
  update: (id: number, input: Partial<UserInput>) => apiPatch<{ data: User }>(`/users/${id}`, input).then((response) => response.data),
  setPassword: (id: number, password: string) => apiPut<undefined>(`/users/${id}/password`, { password }),
  revokeSessions: (id: number) => apiPost<undefined>(`/users/${id}/sessions/revoke`),
};

export const departmentsApi = {
  create: (name: string) => apiPost<{ data: Department }>('/departments', { name }),
  update: (id: number, name: string) => apiPatch<{ data: Department }>(`/departments/${id}`, { name }),
  remove: (id: number) => apiDelete(`/departments/${id}`),
};

export const groupsApi = {
  create: (input: SupportGroupInput) => apiPost<{ data: SupportGroup }>('/support-groups', input),
  update: (id: number, input: SupportGroupInput) => apiPatch<{ data: SupportGroup }>(`/support-groups/${id}`, input),
  remove: (id: number) => apiDelete(`/support-groups/${id}`),
};
