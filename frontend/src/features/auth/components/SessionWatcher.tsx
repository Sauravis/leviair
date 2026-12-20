import { useQueryClient } from '@tanstack/react-query';
import { useEffect } from 'react';
import { Outlet } from 'react-router';

import { onUnauthorized } from '@/api/client';

import { endSession, SESSION_QUERY_KEY } from '../api';

/**
 * Raíz del router: si la API responde que la sesión ya no es válida (caducada, revocada
 * o desactivada) mientras había un usuario dentro, se cierra la sesión local y los
 * guardas llevan al login explicando el motivo.
 */
export function SessionWatcher() {
  const queryClient = useQueryClient();

  useEffect(() => {
    onUnauthorized(() => {
      if (queryClient.getQueryData(SESSION_QUERY_KEY)) {
        endSession(queryClient, 'caducada');
      }
    });
    return () => {
      onUnauthorized(null);
    };
  }, [queryClient]);

  return <Outlet />;
}
