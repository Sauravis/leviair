import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { apiGet, apiPost, queryString } from '@/api/client';
import type { PageMeta } from '@/features/users/api';

export interface Notification {
  id: number;
  ticketId: number | null;
  type: string;
  title: string;
  body: string | null;
  readAt: string | null;
  createdAt: string;
}

export const notificationsKeys = {
  all: ['notifications'] as const,
  unread: ['notifications', 'unread'] as const,
  list: (unreadOnly: boolean, page: number) => ['notifications', 'list', unreadOnly, page] as const,
};

/** Contador de no leídas para la campana. Se consulta cada minuto (sin WebSockets). */
export function useUnreadNotifications() {
  return useQuery({
    queryKey: notificationsKeys.unread,
    queryFn: ({ signal }) => apiGet<{ data: { unread: number } }>('/notifications/unread-count', { signal }).then((response) => response.data.unread),
    refetchInterval: 60_000,
  });
}

export function useNotifications(unreadOnly: boolean, page: number) {
  return useQuery({
    queryKey: notificationsKeys.list(unreadOnly, page),
    queryFn: ({ signal }) =>
      apiGet<{ data: Notification[]; meta: PageMeta & { unread: number } }>(`/notifications${queryString({ unread: unreadOnly ? 1 : '', page })}`, {
        signal,
      }),
    placeholderData: keepPreviousData,
  });
}

export function useMarkNotificationsRead() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: number | 'all') => apiPost<{ data: { unread: number } }>(id === 'all' ? '/notifications/read-all' : `/notifications/${id}/read`),
    onSuccess: async (response) => {
      queryClient.setQueryData(notificationsKeys.unread, response.data.unread);
      await queryClient.invalidateQueries({ queryKey: notificationsKeys.all });
    },
  });
}
