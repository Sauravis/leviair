import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';

import { errorText, type Feedback } from '@/features/tickets/components/useTicketAction';

import { assetsKeys, type Asset } from '../api';

/**
 * Ejecuta una acción que devuelve la ficha actualizada del activo: la guarda en caché,
 * invalida los listados (y «Mis equipos») y comunica el resultado.
 */
export function useAssetAction(assetId: number, onFeedback: (feedback: Feedback) => void) {
  const queryClient = useQueryClient();
  const [busy, setBusy] = useState(false);

  const run = async (action: () => Promise<Asset>, success: string | ((asset: Asset) => string)): Promise<boolean> => {
    setBusy(true);
    onFeedback(null);
    try {
      const asset = await action();
      queryClient.setQueryData(assetsKeys.detail(assetId), asset);
      void queryClient.invalidateQueries({ queryKey: ['assets', 'list'] });
      void queryClient.invalidateQueries({ queryKey: assetsKeys.mine });
      onFeedback({ tone: 'success', text: typeof success === 'string' ? success : success(asset) });
      return true;
    } catch (e) {
      onFeedback({ tone: 'error', text: errorText(e) });
      // Otra persona puede haberlo cambiado a la vez: se recarga la ficha.
      void queryClient.invalidateQueries({ queryKey: assetsKeys.detail(assetId) });
      return false;
    } finally {
      setBusy(false);
    }
  };

  return { run, busy };
}
