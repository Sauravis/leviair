import { StatusBadge, type Tone } from '@/components/ui/StatusBadge';
import { es } from '@/i18n/es';

import type { AssetStatus } from '../api';

const TONES: Record<AssetStatus, Tone> = {
  available: 'success',
  assigned: 'info',
  in_repair: 'warning',
  retired: 'neutral',
};

export function AssetStatusBadge({ status }: { status: AssetStatus }) {
  return <StatusBadge tone={TONES[status]}>{es.assets.statuses[status] ?? status}</StatusBadge>;
}
