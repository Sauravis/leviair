import type { ReactNode } from 'react';
import { Link } from 'react-router';

import { Alert, Card } from '@/components/ui/layout';
import { useAuth } from '@/features/auth/api';
import { SlaBadge, TicketStatusBadge } from '@/features/tickets/components/badges';
import {
  useTicketQueues,
  useTickets,
  useTicketWorkload,
  type TicketFilters,
  type TicketSummary,
  type TicketWorkload,
} from '@/features/tickets/api';
import { es } from '@/i18n/es';
import { formatDateTime } from '@/lib/forms';
import { Permission } from '@/lib/permissions';
import { useDocumentTitle } from '@/lib/useDocumentTitle';

import { SystemStatusCard } from '../components/SystemStatusCard';

const t = es.home;

const BASE: TicketFilters = { view: '', search: '', status: '', priority: '', type: '', sort: '', page: 1 };

/**
 * Inicio según los permisos (nunca según el nombre del rol): el usuario ve sus tickets,
 * el soporte su trabajo, la supervisión la visión general y la carga por responsable,
 * y la administración, además, el estado técnico. Los números enlazan a los listados.
 */
export function HomePage() {
  const { user, can } = useAuth();
  useDocumentTitle(es.nav.home);
  const seesAll = can(Permission.TicketsViewAll);
  const handles = can(Permission.TicketsHandle);
  const canCreate = can(Permission.TicketsCreate);

  return (
    <div className="space-y-8">
      <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 className="text-2xl font-semibold tracking-tight text-slate-900 sm:text-3xl">{t.greeting(user?.name ?? '')}</h1>
          {user && <p className="mt-1 text-slate-600">{t.roleLine(user.role.name)}</p>}
        </div>
        {canCreate && (
          <Link
            to="/tickets/nuevo"
            className="inline-flex shrink-0 justify-center rounded-md bg-blue-700 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
          >
            {t.newTicket}
          </Link>
        )}
      </header>

      {seesAll ? <SupervisionSummary /> : handles ? <TechnicianSummary /> : canCreate ? <RequesterSummary /> : null}

      {/* El estado técnico interesa a quien administra la plataforma. */}
      {can(Permission.UsersManage) && <SystemStatusCard />}
    </div>
  );
}

function RequesterSummary() {
  const open = useTickets({ ...BASE, status: 'open' }, false);
  const toConfirm = useTickets({ ...BASE, status: 'resolved' }, false);

  return (
    <section aria-labelledby="home-mine" className="space-y-4">
      <SectionTitle id="home-mine" title={t.myTickets} hint={t.myTicketsHint} />
      <div className="grid gap-3 sm:grid-cols-2">
        <Stat label={t.myOpen} value={open.data?.meta.total} to="/tickets?estado=open" />
        <Stat label={t.myToConfirm} hint={t.myToConfirmHint} value={toConfirm.data?.meta.total} to="/tickets?estado=resolved" tone="attention" />
      </div>
      <TicketList query={open} empty={t.myEmpty} more="/tickets?estado=open" showUpdated />
    </section>
  );
}

function TechnicianSummary() {
  const queues = useTicketQueues(true);
  const pending = useTickets({ ...BASE, view: 'assignedToMe', status: 'pending' }, false);
  const nextDue = useTickets({ ...BASE, view: 'assignedToMe', status: 'open', sort: 'due' }, false);

  return (
    <section aria-labelledby="home-work" className="space-y-4">
      <SectionTitle id="home-work" title={t.myWork} />
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Stat label={t.assignedToMe} value={queues.data?.mine} to="/tickets?vista=assignedToMe" />
        <Stat label={t.pendingOnRequester} value={pending.data?.meta.total} to="/tickets?vista=assignedToMe&estado=pending" />
        <Stat label={t.atRisk} value={queues.data?.atRisk} to="/tickets?vista=atRisk" tone="attention" />
        <Stat label={t.breached} value={queues.data?.breached} to="/tickets?vista=breached" tone="danger" />
      </div>
      <Card title={t.nextDue} description={t.nextDueHint}>
        <TicketList query={nextDue} empty={t.nextDueEmpty} more="/tickets?vista=assignedToMe&orden=due" plain />
      </Card>
    </section>
  );
}

function SupervisionSummary() {
  const queues = useTicketQueues(true);
  const open = useTickets({ ...BASE, status: 'open' }, true);
  const workload = useTicketWorkload(true);

  return (
    <section aria-labelledby="home-overview" className="space-y-4">
      <SectionTitle id="home-overview" title={t.overview} />
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Stat label={t.openTickets} value={open.data?.meta.total} to="/tickets" />
        <Stat label={t.unassigned} value={queues.data?.unassigned} to="/tickets?vista=unassigned" />
        <Stat label={t.atRisk} value={queues.data?.atRisk} to="/tickets?vista=atRisk" tone="attention" />
        <Stat label={t.breached} value={queues.data?.breached} to="/tickets?vista=breached" tone="danger" />
      </div>
      <Card title={t.workload} description={t.workloadHint}>
        {workload.isError ? <Alert tone="error">{es.common.loadError}</Alert> : <WorkloadTable data={workload.data} />}
      </Card>
    </section>
  );
}

function SectionTitle({ id, title, hint }: { id: string; title: string; hint?: string }) {
  return (
    <div>
      <h2 id={id} className="text-base font-semibold text-slate-900">
        {title}
      </h2>
      {hint && <p className="mt-1 text-sm text-slate-600">{hint}</p>}
    </div>
  );
}

const STAT_TONES = {
  neutral: 'text-slate-900',
  attention: 'text-amber-700',
  danger: 'text-red-700',
} as const;

/** Contador que enlaza al listado filtrado. Solo resalta en color si hay algo que atender. */
function Stat({ label, value, to, hint, tone = 'neutral' }: { label: string; value: number | undefined; to: string; hint?: string; tone?: keyof typeof STAT_TONES }) {
  const color = value !== undefined && value > 0 ? STAT_TONES[tone] : 'text-slate-900';

  return (
    <Link
      to={to}
      className="block rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm hover:border-blue-300 focus-visible:outline-2 focus-visible:outline-blue-600"
    >
      <span className="block text-sm font-medium text-slate-600">{label}</span>
      <span className={`mt-1 block text-2xl font-semibold tabular-nums ${color}`}>{value ?? '—'}</span>
      {hint && <span className="mt-1 block text-xs text-slate-500">{hint}</span>}
    </Link>
  );
}

interface ListQuery {
  data?: { data: TicketSummary[]; meta: { total: number } } | undefined;
  isPending: boolean;
  isError: boolean;
}

/** Los cinco primeros tickets de una consulta, con su estado y, para el soporte, el SLA. */
function TicketList({ query, empty, more, showUpdated = false, plain = false }: { query: ListQuery; empty: string; more: string; showUpdated?: boolean; plain?: boolean }) {
  if (query.isError) return <Alert tone="error">{es.common.loadError}</Alert>;
  if (query.isPending || !query.data) return <p className="text-sm text-slate-500">{es.common.loading}</p>;
  const tickets = query.data.data.slice(0, 5);
  if (tickets.length === 0) return <p className="text-sm text-slate-600">{empty}</p>;

  const list = (
    <ul className="divide-y divide-slate-100">
      {tickets.map((ticket) => (
        <li key={ticket.id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
          <div className="min-w-0">
            <Link to={`/tickets/${ticket.id}`} className="font-medium break-words text-blue-700 hover:underline">
              {ticket.title}
            </Link>
            <p className="text-xs text-slate-500">
              <span className="font-mono">{ticket.code}</span> · {ticket.category.name}
              {showUpdated && <> · {formatDateTime(ticket.updatedAt)}</>}
            </p>
          </div>
          <div className="flex shrink-0 flex-wrap items-center gap-2">
            <TicketStatusBadge status={ticket.status} />
            {ticket.sla && ticket.sla.state !== 'on_track' && <SlaBadge state={ticket.sla.state} />}
            {ticket.sla?.resolution && <span className="text-xs text-slate-500">{t.due(formatDateTime(ticket.sla.resolution.dueAt) ?? '')}</span>}
          </div>
        </li>
      ))}
    </ul>
  );

  const footer = query.data.meta.total > tickets.length && (
    <Link to={more} className="mt-2 inline-block text-sm font-medium text-blue-700 hover:underline">
      {t.seeAll} ({query.data.meta.total})
    </Link>
  );

  return plain ? (
    <>
      {list}
      {footer}
    </>
  ) : (
    <div className="rounded-xl border border-slate-200 bg-white px-5 py-2 shadow-sm">
      {list}
      {footer && <div className="pb-2">{footer}</div>}
    </div>
  );
}

function WorkloadTable({ data }: { data: TicketWorkload | undefined }) {
  if (!data) return <p className="text-sm text-slate-500">{es.common.loading}</p>;
  if (data.assignees.length === 0 && data.unassigned.open === 0) return <p className="text-sm text-slate-600">{t.workloadEmpty}</p>;

  const rows: { key: string; name: ReactNode; open: number; pending: number; breached: number }[] = [
    ...data.assignees.map((row) => ({ key: String(row.user.id), name: row.user.name, ...row })),
  ];
  if (data.unassigned.open > 0) rows.push({ key: 'none', name: <span className="text-slate-600 italic">{t.workloadUnassigned}</span>, ...data.unassigned });

  return (
    <div className="-mx-5 overflow-x-auto sm:-mx-6">
      <table className="min-w-full text-sm">
        <thead className="text-left text-xs font-semibold tracking-wide text-slate-600 uppercase">
          <tr>
            <th scope="col" className="px-5 py-2 sm:px-6">{t.workloadPerson}</th>
            <th scope="col" className="px-3 py-2 text-right">{t.workloadOpen}</th>
            <th scope="col" className="px-3 py-2 text-right">{t.workloadPending}</th>
            <th scope="col" className="px-5 py-2 text-right sm:px-6">{t.workloadBreached}</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {rows.map((row) => (
            <tr key={row.key}>
              <th scope="row" className="px-5 py-2 text-left font-medium text-slate-900 sm:px-6">{row.name}</th>
              <td className="px-3 py-2 text-right tabular-nums">{row.open}</td>
              <td className="px-3 py-2 text-right text-slate-600 tabular-nums">{row.pending}</td>
              <td className={`px-5 py-2 text-right tabular-nums sm:px-6 ${row.breached > 0 ? 'font-semibold text-red-700' : 'text-slate-600'}`}>{row.breached}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
