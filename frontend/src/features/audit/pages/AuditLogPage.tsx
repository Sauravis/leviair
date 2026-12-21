import { useDeferredValue, useLayoutEffect, useRef } from 'react';
import { Link, useLocation, useSearchParams } from 'react-router';

import { ApiError } from '@/api/client';
import { Button } from '@/components/ui/Button';
import { FilterPanel } from '@/components/ui/FilterPanel';
import { Pagination } from '@/components/ui/Pagination';
import { SelectField, TextField } from '@/components/ui/fields';
import { Alert, PageHeader, Spinner } from '@/components/ui/layout';
import { es } from '@/i18n/es';
import { formatDateTime } from '@/lib/forms';

import { auditLabel, entityPath, useAuditCatalog, useAuditEntries, type AuditEntrySummary, type AuditFilters } from '../api';

/** Los filtros viven en la URL: se conservan al volver desde el detalle y se pueden enlazar desde otras fichas. */
const PARAM_NAMES: Record<keyof AuditFilters, string> = {
  module: 'modulo',
  action: 'accion',
  actorType: 'origen',
  entityType: 'entidad',
  entityId: 'id',
  actorId: 'autor',
  ip: 'ip',
  from: 'desde',
  to: 'hasta',
  page: 'pagina',
};

function readFilters(params: URLSearchParams): AuditFilters {
  const value = (key: keyof AuditFilters) => params.get(PARAM_NAMES[key]) ?? '';
  const page = Number(value('page') || '1');

  // Los valores se validan en el servidor (422); aquí solo se leen.
  return {
    module: value('module'),
    action: value('action'),
    actorType: value('actorType'),
    entityType: value('entityType'),
    entityId: value('entityId'),
    actorId: value('actorId'),
    ip: value('ip'),
    from: value('from'),
    to: value('to'),
    page: Number.isInteger(page) && page > 0 ? page : 1,
  };
}

export function AuditLogPage() {
  const [params, setParams] = useSearchParams();
  const location = useLocation();
  const filters = readFilters(params);
  const deferredFilters = useDeferredValue(filters);
  const { data, isPending, error, refetch } = useAuditEntries(deferredFilters);
  const catalog = useAuditCatalog();
  const fieldErrors = error instanceof ApiError && error.status === 422 ? error.fieldErrors : {};
  const activeFilters = Object.entries(filters).filter(([key, value]) => key !== 'page' && value !== '').length;
  const hasFilters = activeFilters > 0;

  // El actualizador de setParams recibe los parámetros del último render, no encola como
  // setState: varios cambios seguidos antes de volver a renderizar perderían los primeros.
  // `latest` guarda la URL a la que vamos; los renders intermedios no la pisan hasta llegar.
  const latest = useRef(params);
  const pending = useRef<string | null>(null);
  useLayoutEffect(() => {
    if (pending.current === null || pending.current === params.toString()) {
      pending.current = null;
      latest.current = params;
    }
  }, [params]);

  const apply = (next: URLSearchParams) => {
    if (next.toString() === latest.current.toString()) return;
    latest.current = next;
    pending.current = next.toString();
    setParams(next, { replace: true });
  };

  const update = (changes: Partial<AuditFilters>) => {
    const next = new URLSearchParams(latest.current);
    for (const [key, value] of Object.entries({ page: 1, ...changes })) {
      const name = PARAM_NAMES[key as keyof AuditFilters];
      if (value === '' || (key === 'page' && value === 1)) next.delete(name);
      else next.set(name, String(value));
    }
    apply(next);
  };

  const actions = (catalog.data?.actions ?? []).filter((action) => !filters.module || action.module === filters.module);

  return (
    <div className="space-y-6">
      <PageHeader title={es.audit.title} subtitle={es.audit.subtitle} />

      <FilterPanel gridClassName="sm:grid-cols-2 lg:grid-cols-4" activeCount={activeFilters}>
        <SelectField
          label={es.audit.module}
          value={filters.module}
          error={fieldErrors.module}
          onChange={(event) => {
            const module = event.target.value;
            const keepAction = actions.some((action) => action.code === filters.action && (!module || action.module === module));
            update({ module, ...(keepAction ? {} : { action: '' }) });
          }}
        >
          <option value="">{es.audit.allModules}</option>
          {catalog.data?.modules.map((module) => (
            <option key={module} value={module}>
              {auditLabel.module(module)}
            </option>
          ))}
        </SelectField>
        <SelectField
          label={es.audit.action}
          value={filters.action}
          error={fieldErrors.action}
          onChange={(event) => {
            update({ action: event.target.value });
          }}
        >
          <option value="">{es.audit.allActions}</option>
          {actions.map((action) => (
            <option key={action.code} value={action.code}>
              {auditLabel.action(action.code)}
            </option>
          ))}
        </SelectField>
        <SelectField
          label={es.audit.origin}
          value={filters.actorType}
          error={fieldErrors.actorType}
          onChange={(event) => {
            update({ actorType: event.target.value });
          }}
        >
          <option value="">{es.audit.allOrigins}</option>
          {catalog.data?.actorTypes.map((type) => (
            <option key={type} value={type}>
              {auditLabel.origin(type)}
            </option>
          ))}
        </SelectField>
        <TextField
          label={es.audit.actorId}
          inputMode="numeric"
          value={filters.actorId}
          error={fieldErrors.actorId}
          onChange={(event) => {
            update({ actorId: event.target.value.trim() });
          }}
        />
        <SelectField
          label={es.audit.entityType}
          value={filters.entityType}
          error={fieldErrors.entityType}
          onChange={(event) => {
            update({ entityType: event.target.value, ...(event.target.value === '' && { entityId: '' }) });
          }}
        >
          <option value="">{es.audit.allEntityTypes}</option>
          {catalog.data?.entityTypes.map((type) => (
            <option key={type} value={type}>
              {auditLabel.entityType(type)}
            </option>
          ))}
        </SelectField>
        <TextField
          label={es.audit.entityId}
          inputMode="numeric"
          value={filters.entityId}
          error={fieldErrors.entityId}
          onChange={(event) => {
            update({ entityId: event.target.value.trim() });
          }}
        />
        <TextField
          label={es.audit.from}
          type="date"
          value={filters.from}
          error={fieldErrors.from}
          onChange={(event) => {
            update({ from: event.target.value });
          }}
        />
        <TextField
          label={es.audit.to}
          type="date"
          value={filters.to}
          error={fieldErrors.to}
          onChange={(event) => {
            update({ to: event.target.value });
          }}
        />
        <TextField
          label={es.audit.ip}
          value={filters.ip}
          error={fieldErrors.ip}
          onChange={(event) => {
            update({ ip: event.target.value.trim() });
          }}
        />
        {hasFilters && (
          <div className="flex items-end">
            <Button
              variant="secondary"
              onClick={() => {
                apply(new URLSearchParams());
              }}
            >
              {es.audit.clearFilters}
            </Button>
          </div>
        )}
      </FilterPanel>

      {isPending && <Spinner label={es.common.loading} />}
      {error && (
        <Alert tone="error">
          {Object.keys(fieldErrors).length > 0 ? (
            es.audit.invalidFilters + ' ' + Object.values(fieldErrors).join(' ')
          ) : (
            <>
              {es.common.loadError}{' '}
              <button type="button" className="font-medium underline" onClick={() => void refetch()}>
                {es.common.retry}
              </button>
            </>
          )}
        </Alert>
      )}

      {data && !error && (
        <>
          <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
            <table className="min-w-full divide-y divide-slate-200 text-sm">
              <thead className="bg-slate-50 text-left text-xs font-semibold tracking-wide text-slate-600 uppercase">
                <tr>
                  <th scope="col" className="px-4 py-3">{es.audit.date}</th>
                  <th scope="col" className="px-4 py-3">{es.audit.action}</th>
                  <th scope="col" className="hidden px-4 py-3 md:table-cell">{es.audit.actor}</th>
                  <th scope="col" className="hidden px-4 py-3 lg:table-cell">{es.audit.entity}</th>
                  <th scope="col" className="hidden px-4 py-3 xl:table-cell">{es.audit.ip}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {data.data.map((entry) => (
                  <tr key={entry.id} className="align-top hover:bg-slate-50">
                    <td className="px-4 py-3 whitespace-nowrap text-slate-700">{formatDateTime(entry.createdAt)}</td>
                    <td className="px-4 py-3">
                      <Link to={`/auditoria/${entry.id}`} state={{ from: location.pathname + location.search }} className="font-medium text-blue-700 hover:underline">
                        {auditLabel.action(entry.action)}
                      </Link>
                      <p className="text-slate-500">
                        <span className="font-mono text-xs">{entry.action}</span> · {auditLabel.module(entry.module)}
                      </p>
                    </td>
                    <td className="hidden px-4 py-3 md:table-cell">
                      <ActorCell entry={entry} />
                    </td>
                    <td className="hidden px-4 py-3 text-slate-700 lg:table-cell">
                      <EntityCell entry={entry} />
                    </td>
                    <td className="hidden px-4 py-3 font-mono text-xs text-slate-600 xl:table-cell">{entry.ip ?? '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            {data.data.length === 0 && <p className="px-4 py-8 text-center text-sm text-slate-500">{es.audit.empty}</p>}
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

export function ActorCell({ entry }: { entry: AuditEntrySummary }) {
  return (
    <>
      <span className="text-slate-800">{entry.actor?.name ?? es.audit.noActor}</span>
      <span className="block text-xs text-slate-500">{auditLabel.origin(entry.actorType)}</span>
    </>
  );
}

export function EntityCell({ entry }: { entry: AuditEntrySummary }) {
  if (!entry.entity) return <>—</>;
  const path = entityPath(entry.entity);
  const label = entry.entity.label ?? (entry.entity.id !== null ? `#${entry.entity.id}` : '—');

  return (
    <>
      {path ? (
        <Link to={path} className="text-blue-700 hover:underline">
          {label}
        </Link>
      ) : (
        <span>{label}</span>
      )}
      <span className="block text-xs text-slate-500">{auditLabel.entityType(entry.entity.type)}</span>
    </>
  );
}
