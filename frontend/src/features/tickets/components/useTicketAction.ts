import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';

import { ApiError } from '@/api/client';
import { es } from '@/i18n/es';

import { ticketsKeys, type Ticket } from '../api';

export type Feedback = { tone: 'success' | 'error'; text: string } | null;

/**
 * Ejecuta una acción sobre el ticket que devuelve la ficha actualizada: la guarda en
 * caché (sin otra petición), invalida los listados y expone el estado y el mensaje.
 */
export function useTicketAction(ticketId: number, onFeedback: (feedback: Feedback) => void) {
  const queryClient = useQueryClient();
  const [busy, setBusy] = useState(false);

  const run = async (action: () => Promise<Ticket>, success: string): Promise<boolean> => {
    setBusy(true);
    onFeedback(null);
    try {
      const ticket = await action();
      queryClient.setQueryData(ticketsKeys.detail(ticketId), ticket);
      void queryClient.invalidateQueries({ queryKey: ['tickets', 'list'] });
      onFeedback({ tone: 'success', text: success });
      return true;
    } catch (e) {
      onFeedback({ tone: 'error', text: errorText(e) });
      // La ficha puede haber cambiado (p. ej. otra persona lo cerró): se recarga.
      void queryClient.invalidateQueries({ queryKey: ticketsKeys.detail(ticketId) });
      return false;
    } finally {
      setBusy(false);
    }
  };

  return { run, busy };
}

export function errorText(error: unknown): string {
  if (error instanceof ApiError) {
    const fields = Object.values(error.fieldErrors);
    return fields[0] ?? error.message;
  }
  return es.errors.unexpected;
}
