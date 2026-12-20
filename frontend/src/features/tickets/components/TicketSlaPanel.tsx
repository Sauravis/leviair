import { useId } from 'react';

import { es } from '@/i18n/es';
import { formatDateTime, formatMinutes } from '@/lib/forms';

import type { SlaState, TicketSla } from '../api';
import { SlaBadge } from './badges';

/** Seguimiento SLA del ticket (solo soporte): un reloj de respuesta y otro de resolución. */
export function TicketSlaPanel({ sla }: { sla: TicketSla }) {
  const headingId = useId();

  return (
    <section aria-labelledby={headingId} className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
      <h2 id={headingId} className="text-base font-semibold text-slate-900">
        {es.tickets.sla.title}
      </h2>
      <div className="mt-4 space-y-4">
        <div className="flex items-center justify-between gap-3">
          <span className="text-sm text-slate-500">{es.tickets.sla.label}</span>
          <SlaBadge state={sla.state} />
        </div>
        <dl className="divide-y divide-slate-100 border-t border-slate-100">
          {sla.response && (
            <Clock
              label={es.tickets.sla.response}
              state={sla.response.state}
              dueAt={sla.response.dueAt}
              note={sla.response.respondedAt ? es.tickets.sla.respondedAt(formatDateTime(sla.response.respondedAt) ?? '') : null}
            />
          )}
          {sla.resolution && (
            <Clock
              label={es.tickets.sla.resolution}
              state={sla.resolution.state}
              dueAt={sla.resolution.dueAt}
              note={sla.resolution.pausedSince ? es.tickets.sla.pausedSince(formatDateTime(sla.resolution.pausedSince) ?? '') : null}
            />
          )}
        </dl>
        <p className="text-xs text-slate-500">
          {es.tickets.sla.targets(formatMinutes(sla.targets.responseMinutes), formatMinutes(sla.targets.resolutionMinutes))} {es.tickets.sla.calendar}
        </p>
      </div>
    </section>
  );
}

function Clock({ label, state, dueAt, note }: { label: string; state: SlaState; dueAt: string; note: string | null }) {
  return (
    <div className="py-2.5">
      <dt className="flex items-center justify-between gap-3 text-sm font-medium text-slate-800">
        {label}
        <SlaBadge state={state} />
      </dt>
      <dd className="mt-1 text-sm text-slate-600">
        {es.tickets.sla.dueAt}: <time dateTime={dueAt}>{formatDateTime(dueAt)}</time>
        {note && <span className="block text-slate-500">{note}</span>}
      </dd>
    </div>
  );
}
