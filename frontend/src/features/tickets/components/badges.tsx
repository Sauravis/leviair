import { StatusBadge, type Tone } from '@/components/ui/StatusBadge';
import { es } from '@/i18n/es';

import type { Priority, SlaState, TicketStatus } from '../api';

const STATUS_TONES: Record<TicketStatus, Tone> = {
  new: 'warning',
  assigned: 'info',
  in_progress: 'info',
  pending: 'neutral',
  resolved: 'success',
  closed: 'neutral',
  reopened: 'danger',
};

const PRIORITY_TONES: Record<string, Tone> = {
  P1: 'danger',
  P2: 'warning',
  P3: 'info',
  P4: 'neutral',
};

export function TicketStatusBadge({ status }: { status: TicketStatus }) {
  return <StatusBadge tone={STATUS_TONES[status]}>{es.tickets.statuses[status]}</StatusBadge>;
}

export function PriorityBadge({ priority }: { priority: Priority }) {
  return (
    <StatusBadge tone={PRIORITY_TONES[priority.code] ?? 'neutral'}>
      <span className="sr-only">{es.tickets.priority}: </span>
      {priority.name}
    </StatusBadge>
  );
}

const SLA_TONES: Record<SlaState, Tone> = {
  on_track: 'success',
  at_risk: 'warning',
  breached: 'danger',
  met: 'neutral',
  paused: 'neutral',
};

export function SlaBadge({ state }: { state: SlaState }) {
  return (
    <StatusBadge tone={SLA_TONES[state]}>
      <span className="sr-only">{es.tickets.sla.label}: </span>
      {es.tickets.sla.states[state]}
    </StatusBadge>
  );
}
