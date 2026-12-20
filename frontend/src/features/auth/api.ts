import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';

import { ApiError, apiGet, apiPost, apiPut, setCsrfToken } from '@/api/client';
import type { PermissionCode, RoleCode } from '@/lib/permissions';

export interface SessionUser {
  id: number;
  name: string;
  email: string;
  role: { code: RoleCode; name: string };
  permissions: string[];
}

interface SessionPayload {
  data: { user: SessionUser; csrfToken: string | null };
}

export const SESSION_QUERY_KEY = ['auth', 'session'] as const;

export type SessionEndReason = 'caducada' | 'salida';
let sessionEndReason: SessionEndReason | null = null;

/** Motivo por el que terminó la última sesión, para explicarlo en la pantalla de login. */
export function getSessionEndReason(): SessionEndReason | null {
  return sessionEndReason;
}

export function clearSessionEndReason(): void {
  sessionEndReason = null;
}

/**
 * Sustituye la sesión en caché y descarta los datos del resto de consultas, que pertenecían
 * a la sesión anterior. La consulta de sesión se actualiza en su sitio (no se elimina) para
 * que los guardas que la observan reaccionen.
 */
function replaceSession(queryClient: QueryClient, user: SessionUser | null): void {
  queryClient.setQueryData(SESSION_QUERY_KEY, user);
  queryClient.removeQueries({ predicate: (query) => query.queryKey[0] !== SESSION_QUERY_KEY[0] });
}

/** Olvida la sesión local (caché y token CSRF) y recuerda el motivo. */
export function endSession(queryClient: QueryClient, reason: SessionEndReason): void {
  sessionEndReason = reason;
  setCsrfToken(null);
  replaceSession(queryClient, null);
}

/**
 * Sesión actual. null si no hay sesión (401). Guarda el token CSRF en memoria.
 */
export async function fetchSession(): Promise<SessionUser | null> {
  try {
    const { data } = await apiGet<SessionPayload>('/auth/me');
    setCsrfToken(data.csrfToken);
    return data.user;
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      setCsrfToken(null);
      return null;
    }
    throw error;
  }
}

export function useSession() {
  return useQuery({
    queryKey: SESSION_QUERY_KEY,
    queryFn: fetchSession,
    staleTime: Infinity,
    retry: false,
  });
}

/** Usuario autenticado y comprobación de permisos. Solo dentro de rutas protegidas. */
export function useAuth() {
  const { data } = useSession();
  return {
    user: data ?? null,
    can: (permission: PermissionCode) => data?.permissions.includes(permission) ?? false,
  };
}

export function useLogin() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (credentials: { email: string; password: string }) => {
      const { data } = await apiPost<SessionPayload>('/auth/login', credentials);
      return data;
    },
    onSuccess: (data) => {
      // Al cambiar de usuario no puede quedar nada en caché del anterior.
      sessionEndReason = null;
      setCsrfToken(data.csrfToken);
      replaceSession(queryClient, data.user);
    },
  });
}

export function useLogout() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () => apiPost<undefined>('/auth/logout'),
    onSettled: () => {
      endSession(queryClient, 'salida');
    },
  });
}

export function changePassword(input: { currentPassword: string; newPassword: string }) {
  return apiPut<undefined>('/auth/password', input);
}

export function requestPasswordReset(email: string) {
  return apiPost<unknown>('/auth/password/forgot', { email });
}

export function resetPassword(token: string, password: string) {
  return apiPost<undefined>('/auth/password/reset', { token, password });
}
