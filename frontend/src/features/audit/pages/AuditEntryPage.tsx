import type { ReactNode } from 'react';
import { Link, useLocation, useParams } from 'react-router';

import { ApiError } from '@/api/client';
import { Alert, Card, Spinner } from '@/components/ui/layout';
import { es } from '@/i18n/es';
import { formatDateTime } from '@/lib/forms';
import { useDocumentTitle } from '@/lib/useDocumentTitle';

import { auditLabel, useAuditEntry, type AuditValues } from '../api';
import { ActorCell, EntityCell } from './AuditLogPage';

export function AuditEntryPage() {
  const id = Number(useParams().id);
  // Volver conserva los filtros con los que se llegó desde el listado.
  const from = (useLocation().state as { from?: string } | null)?.from ?? '/auditoria';
  const { data: entry, isPending, error } = useAuditEntry(id);
  useDocumentTitle(entry ? auditLabel.action(entry.action) : es.nav.audit);

  const back = (
    <Link to={from} className="text-sm font-medium text-blue-700 hover:underline">
      ← {es.common.back}
    </Link>
  );

  if (isPending) return <Spinner label={es.common.loading} />;
  if (error) {
    return (
      <div className="space-y-4">
        {back}
        <Alert tone="error">{error instanceof ApiError && error.status === 404 ? es.audit.notFound : es.common.loadError}</Alert>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {back}
      <header className="space-y-1">
        <p className="font-mono text-sm text-slate-500">{entry.action}</p>
        <h1 className="text-2xl font-semibold tracking-tight text-slate-900">{auditLabel.action(entry.action)}</h1>
        <p className="text-sm text-slate-600">{es.audit.detailTitle(entry.id)}</p>
      </header>

      <div className="grid gap-6 lg:grid-cols-3">
        <div className="lg:col-span-2">
          {/* El aviso de claves ocultas solo tiene sentido si la entrada guarda valores. */}
          <Card title={es.audit.changes} description={hasValues(entry.oldValues, entry.newValues) ? es.audit.redactedHint : undefined}>
            <ValuesTable oldValues={entry.oldValues} newValues={entry.newValues} />
          </Card>
        </div>
        <Card>
          <dl className="space-y-3 text-sm">
            <Item label={es.audit.date}>{formatDateTime(entry.createdAt)}</Item>
            <Item label={es.audit.module}>{auditLabel.module(entry.module)}</Item>
            <Item label={es.audit.actor}>
              <ActorCell entry={entry} />
            </Item>
            <Item label={es.audit.entity}>
              <EntityCell entry={entry} />
            </Item>
            <Item label={es.audit.ip}>
              <span className="font-mono text-xs">{entry.ip ?? '—'}</span>
            </Item>
            <Item label={es.audit.userAgent}>
              <span className="break-words">{entry.userAgent ?? '—'}</span>
            </Item>
            {entry.legacyAction && (
              <Item label={es.audit.legacyAction}>
                <span className="font-mono text-xs">{entry.legacyAction}</span>
                <span className="block text-xs text-slate-500">{es.audit.legacyHint}</span>
              </Item>
            )}
          </dl>
        </Card>
      </div>
    </div>
  );
}

function Item({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div>
      <dt className="font-medium text-slate-500">{label}</dt>
      <dd className="mt-0.5 text-slate-800">{children}</dd>
    </div>
  );
}

function hasValues(oldValues: AuditValues, newValues: AuditValues): boolean {
  return Object.keys(oldValues ?? {}).length + Object.keys(newValues ?? {}).length > 0;
}

function show(value: unknown): string {
  if (value === undefined) return '—';
  if (value === null) return 'null';
  return typeof value === 'string' ? value : JSON.stringify(value);
}

/** Valores antes y después, campo a campo. Los valores se muestran como texto, nunca como HTML. */
function ValuesTable({ oldValues, newValues }: { oldValues: AuditValues; newValues: AuditValues }) {
  const keys = [...new Set([...Object.keys(oldValues ?? {}), ...Object.keys(newValues ?? {})])];
  if (keys.length === 0) return <p className="text-sm text-slate-500">{es.audit.noValues}</p>;
  const hasOld = oldValues !== null;

  return (
    <div className="overflow-x-auto">
      <table className="min-w-full divide-y divide-slate-200 text-sm">
        <thead className="text-left text-xs font-semibold tracking-wide text-slate-600 uppercase">
          <tr>
            <th scope="col" className="py-2 pr-4">{es.audit.field}</th>
            {hasOld && <th scope="col" className="py-2 pr-4">{es.audit.before}</th>}
            <th scope="col" className="py-2">{es.audit.after}</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {keys.map((key) => (
            <tr key={key} className="align-top">
              <th scope="row" className="py-2 pr-4 font-mono text-xs font-normal text-slate-600">{key}</th>
              {hasOld && <td className="py-2 pr-4 break-all text-slate-700">{show(oldValues[key])}</td>}
              <td className="py-2 break-all text-slate-900">{show(newValues?.[key])}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
