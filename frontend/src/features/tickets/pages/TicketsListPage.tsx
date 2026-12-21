import { useDeferredValue } from 'react';
import { Link, useSearchParams } from 'react-router';

import { FilterPanel } from '@/components/ui/FilterPanel';
import { Pagination } from '@/components/ui/Pagination';
import { ScrollFade } from '@/components/ui/ScrollFade';
import { SelectField, TextField } from '@/components/ui/fields';
import { Alert, PageHeader, Spinner } from '@/components/ui/layout';
import { useAuth } from '@/features/auth/api';
import { es } from '@/i18n/es';
import { formatDateTime } from '@/lib/forms';
import { Permission } from '@/lib/permissions';

import { TICKET_STATUSES, TICKET_TYPES, useTicketQueues, useTickets, type TicketFilters, type TicketQueues, type TicketView } from '../api';
import { PriorityBadge, SlaBadge, TicketStatusBadge } from '../components/badges';

/** Bandejas del soporte; las que tienen contador muestran el número de tickets abiertos. */
const VIEWS: { value: TicketView; label: string; count?: keyof TicketQueues; alert?: boolean }[] = [
  { value: '', label: es.tickets.views.all },
  { value: 'assignedToMe', label: es.tickets.views.assignedToMe, count: 'mine' },
  { value: 'unassigned', label: es.tickets.views.unassigned, count: 'unassigned' },
  { value: 'atRisk', label: es.tickets.views.atRisk, count: 'atRisk', alert: true },
  { value: 'breached', label: es.tickets.views.breached, count: 'breached', alert: true },
  { value: 'mine', label: es.tickets.views.mine },
];

const PRIORITY_CODES = ['P1', 'P2', 'P3', 'P4'];

/** Los filtros viven en la URL: se conservan al volver desde la ficha y se pueden compartir. */
function readFilters(params: URLSearchParams, isStaff: boolean): TicketFilters {
  const view = params.get('vista') ?? '';
  const status = params.get('estado');
  const type = params.get('tipo') ?? '';
  const page = Number(params.get('pagina') ?? '1');

  return {
    view: isStaff && VIEWS.some((item) => item.value === view) ? (view as TicketView) : '',
    search: params.get('buscar') ?? '',
    // Por defecto, el soporte ve los abiertos y el usuario todos los suyos.
    status: status === null ? (isStaff ? 'open' : '') : ([...TICKET_STATUSES, 'open'].includes(status) ? (status as TicketFilters['status']) : ''),
    priority: PRIORITY_CODES.includes(params.get('prioridad') ?? '') ? (params.get('prioridad') ?? '') : '',
    type: (TICKET_TYPES as readonly string[]).includes(type) ? (type as TicketFilters['type']) : '',
    sort: isStaff && params.get('orden') === 'due' ? 'due' : '',
    page: Number.isInteger(page) && page > 0 ? page : 1,
  };
}

const PARAM_NAMES: Record<keyof TicketFilters, string> = {
  view: 'vista',
  search: 'buscar',
  status: 'estado',
  priority: 'prioridad',
  type: 'tipo',
  sort: 'orden',
  page: 'pagina',
};

export function TicketsListPage() {
  const { can } = useAuth();
  const isStaff = can(Permission.TicketsHandle) || can(Permission.TicketsViewAll);
  const [params, setParams] = useSearchParams();
  const filters = readFilters(params, isStaff);
  const deferredFilters = useDeferredValue(filters);
  const { data, isPending, isError, refetch } = useTickets(deferredFilters, can(Permission.TicketsViewAll));
  const queues = useTicketQueues(isStaff);
  // Filtros del panel plegable distintos de los por defecto (la búsqueda está siempre a la vista).
  const defaults = readFilters(new URLSearchParams(), isStaff);
  const activeFilters = (['status', 'priority', 'type', 'sort'] as const).filter((key) => filters[key] !== defaults[key]).length;

  const update = (changes: Partial<TicketFilters>) => {
    setParams(
      (current) => {
        const next = new URLSearchParams(current);
        for (const [key, value] of Object.entries({ page: 1, ...changes })) {
          const name = PARAM_NAMES[key as keyof TicketFilters];
          // El estado vacío («todos») se guarda explícitamente para no volver al valor por defecto.
          if (value === '' && key !== 'status') next.delete(name);
          else if (key === 'page' && value === 1) next.delete(name);
          else next.set(name, String(value));
        }
        return next;
      },
      { replace: true },
    );
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title={isStaff ? es.tickets.title : es.tickets.myTitle}
        subtitle={isStaff ? es.tickets.subtitle : es.tickets.mySubtitle}
        actions={
          <Link
            to="/tickets/nuevo"
            className="rounded-md bg-blue-700 px-3.5 py-2 text-sm font-medium text-white hover:bg-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
          >
            {es.tickets.new}
          </Link>
        }
      />

      {isStaff && (
        <ScrollFade label={es.tickets.viewsLabel} className="-mx-1 flex gap-1 pb-1">
          {VIEWS.map((item) => {
            const active = filters.view === item.value;
            const count = item.count && queues.data ? queues.data[item.count] : null;
            const highlight = item.alert === true && count !== null && count > 0;
            return (
              <button
                key={item.value || 'all'}
                type="button"
                aria-pressed={active}
                onClick={() => {
                  update({ view: item.value });
                }}
                className={`inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium whitespace-nowrap focus-visible:outline-2 focus-visible:outline-blue-600 ${
                  active ? 'bg-blue-700 text-white' : 'text-slate-700 hover:bg-slate-100'
                }`}
              >
                {item.label}
                {count !== null && (
                  <>
                    <span
                      aria-hidden="true"
                      className={`rounded-full px-1.5 text-xs tabular-nums ${
                        active ? 'bg-white/20 text-white' : highlight ? 'bg-red-100 text-red-800' : 'bg-slate-100 text-slate-700'
                      }`}
                    >
                      {count}
                    </span>
                    <span className="sr-only">: {es.tickets.queueCount(count)}</span>
                  </>
                )}
              </button>
            );
          })}
        </ScrollFade>
      )}

      <FilterPanel
        gridClassName={`sm:grid-cols-2 ${isStaff ? 'lg:grid-cols-3 xl:grid-cols-5' : 'lg:grid-cols-4'}`}
        activeCount={activeFilters}
        primary={
          <TextField
            label={es.common.search}
            type="search"
            placeholder={es.tickets.searchPlaceholder}
            value={filters.search}
            onChange={(event) => {
              update({ search: event.target.value });
            }}
          />
        }
      >
        <SelectField
          label={es.tickets.status}
          value={filters.status}
          onChange={(event) => {
            update({ status: event.target.value as TicketFilters['status'] });
          }}
        >
          <option value="">{es.tickets.allStatuses}</option>
          <option value="open">{es.tickets.openStatuses}</option>
          {TICKET_STATUSES.map((status) => (
            <option key={status} value={status}>
              {es.tickets.statuses[status]}
            </option>
          ))}
        </SelectField>
        <SelectField
          label={es.tickets.priority}
          value={filters.priority}
          onChange={(event) => {
            update({ priority: event.target.value });
          }}
        >
          <option value="">{es.tickets.allPriorities}</option>
          {PRIORITY_CODES.map((code) => (
            <option key={code} value={code}>
              {es.tickets.priorities[code]}
            </option>
          ))}
        </SelectField>
        <SelectField
          label={es.tickets.type}
          value={filters.type}
          onChange={(event) => {
            update({ type: event.target.value as TicketFilters['type'] });
          }}
        >
          <option value="">{es.tickets.allTypes}</option>
          {TICKET_TYPES.map((type) => (
            <option key={type} value={type}>
              {es.tickets.types[type]}
            </option>
          ))}
        </SelectField>
        {isStaff && (
          <SelectField
            label={es.tickets.sort}
            value={filters.sort}
            onChange={(event) => {
              update({ sort: event.target.value as TicketFilters['sort'] });
            }}
          >
            <option value="">{es.tickets.sorts.updated}</option>
            <option value="due">{es.tickets.sorts.due}</option>
          </SelectField>
        )}
      </FilterPanel>

      {isPending && <Spinner label={es.common.loading} />}
      {isError && (
        <Alert tone="error">
          {es.common.loadError}{' '}
          <button type="button" className="font-medium underline" onClick={() => void refetch()}>
            {es.common.retry}
          </button>
        </Alert>
      )}

      {data && (
        <>
          <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
            <table className="min-w-full divide-y divide-slate-200 text-sm">
              <thead className="bg-slate-50 text-left text-xs font-semibold tracking-wide text-slate-600 uppercase">
                <tr>
                  <th scope="col" className="px-4 py-3">{es.tickets.titleField}</th>
                  <th scope="col" className="px-4 py-3">{es.tickets.status}</th>
                  <th scope="col" className="hidden px-4 py-3 sm:table-cell">{es.tickets.priority}</th>
                  <th scope="col" className="hidden px-4 py-3 md:table-cell">
                    {isStaff ? es.tickets.assignee : es.tickets.group}
                  </th>
                  <th scope="col" className="hidden px-4 py-3 lg:table-cell">{es.tickets.updatedAt}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {data.data.map((ticket) => (
                  <tr key={ticket.id} className="align-top hover:bg-slate-50">
                    <td className="px-4 py-3">
                      <Link to={`/tickets/${ticket.id}`} className="font-medium text-blue-700 hover:underline">
                        {ticket.title}
                      </Link>
                      <p className="text-slate-500">
                        <span className="font-mono text-xs">{ticket.code}</span> · {ticket.category.name}
                        {isStaff && <> · {ticket.requester.name}</>}
                      </p>
                    </td>
                    <td className="px-4 py-3">
                      <div className="flex flex-wrap gap-1.5">
                        <TicketStatusBadge status={ticket.status} />
                        {ticket.sla && ticket.sla.state !== 'on_track' && ticket.sla.state !== 'met' && <SlaBadge state={ticket.sla.state} />}
                      </div>
                      {ticket.sla?.resolution && ticket.sla.state !== 'met' && (
                        <p className="mt-1 text-xs whitespace-nowrap text-slate-500">
                          {es.tickets.sla.dueAt} {formatDateTime(ticket.sla.resolution.dueAt)}
                        </p>
                      )}
                    </td>
                    <td className="hidden px-4 py-3 sm:table-cell">
                      <PriorityBadge priority={ticket.priority} />
                    </td>
                    <td className="hidden px-4 py-3 text-slate-700 md:table-cell">
                      {isStaff
                        ? (ticket.assignee?.name ?? <span className="text-slate-500">{es.tickets.noAssignee}</span>)
                        : (ticket.group?.name ?? '—')}
                    </td>
                    <td className="hidden px-4 py-3 whitespace-nowrap text-slate-600 lg:table-cell">{formatDateTime(ticket.updatedAt)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            {data.data.length === 0 && (
              <p className="px-4 py-8 text-center text-sm text-slate-500">
                {!isStaff && params.toString() === '' ? es.tickets.emptyMine : es.tickets.empty}
              </p>
            )}
          </div>

          <Pagination
            page={data.meta.page}
            totalPages={data.meta.totalPages}
            total={data.meta.total}
            onChange={(page) => {
              update({ page });
            }}
          />
        </>
      )}
    </div>
  );
}
