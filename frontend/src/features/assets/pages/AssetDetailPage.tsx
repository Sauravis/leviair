import { useQueryClient } from '@tanstack/react-query';
import { useId, useState, type ReactNode } from 'react';
import { Link, useLocation, useParams } from 'react-router';

import { ApiError } from '@/api/client';
import { Button } from '@/components/ui/Button';
import { Alert, Card, Spinner } from '@/components/ui/layout';
import { AuditTrailLink } from '@/features/audit/components/AuditTrailLink';
import { TicketStatusBadge } from '@/features/tickets/components/badges';
import type { Feedback } from '@/features/tickets/components/useTicketAction';
import { es } from '@/i18n/es';
import { formatDateTime } from '@/lib/forms';
import { useDocumentTitle } from '@/lib/useDocumentTitle';

import { assetsApi, assetsKeys, formatCost, formatDate, useAsset, useAssetCatalog, type Asset, type AssetHistoryEntry } from '../api';
import { AssetActions } from '../components/AssetActions';
import { AssetForm } from '../components/AssetForm';
import { AssetStatusBadge } from '../components/badges';

export function AssetDetailPage() {
  const id = Number(useParams().id);
  const location = useLocation();
  const flash = (location.state as { flash?: string } | null)?.flash ?? null;
  const [feedback, setFeedback] = useState<Feedback>(flash ? { tone: 'success', text: flash } : null);
  const { data: asset, isPending, error } = useAsset(id);
  useDocumentTitle(asset ? `${asset.code} · ${asset.manufacturer} ${asset.model}` : null);

  const back = (
    <Link to="/activos" className="text-sm font-medium text-blue-700 hover:underline">
      ← {es.common.back}
    </Link>
  );

  if (isPending) return <Spinner label={es.common.loading} />;
  if (error) {
    return (
      <div className="space-y-4">
        {back}
        <Alert tone="error">{error instanceof ApiError && error.status === 404 ? es.assets.notFound : es.common.loadError}</Alert>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {back}
      <header className="space-y-2">
        <p className="font-mono text-sm text-slate-500">{asset.code}</p>
        <h1 className="text-2xl font-semibold tracking-tight break-words text-slate-900">
          {asset.manufacturer} {asset.model}
        </h1>
        <div className="flex flex-wrap items-center gap-2">
          <AssetStatusBadge status={asset.status} />
          <span className="text-sm text-slate-600">
            {es.assets.types[asset.type]} · {asset.category.name}
          </span>
          <AuditTrailLink entityType="asset" id={asset.id} />
        </div>
      </header>

      {feedback && <Alert tone={feedback.tone}>{feedback.text}</Alert>}

      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <AssetData asset={asset} onFeedback={setFeedback} />
          <AssetAssignments asset={asset} />
          <AssetHistory entries={asset.history} />
        </div>
        <aside className="space-y-6">
          <AssetActions asset={asset} onFeedback={setFeedback} />
          <RelatedTickets asset={asset} />
        </aside>
      </div>
    </div>
  );
}

function AssetData({ asset, onFeedback }: { asset: Asset; onFeedback: (feedback: Feedback) => void }) {
  const [editing, setEditing] = useState(false);
  const catalog = useAssetCatalog(editing);
  const queryClient = useQueryClient();

  if (editing && catalog.data) {
    return (
      <Card title={es.assets.edit}>
        <AssetForm
          catalog={catalog.data}
          asset={asset}
          submitLabel={es.common.save}
          onCancel={() => {
            setEditing(false);
          }}
          onSubmit={async (input) => {
            const updated = await assetsApi.update(asset.id, input);
            queryClient.setQueryData(assetsKeys.detail(asset.id), updated);
            void queryClient.invalidateQueries({ queryKey: ['assets', 'list'] });
            onFeedback({ tone: 'success', text: es.assets.updated });
            setEditing(false);
          }}
        />
      </Card>
    );
  }

  const rows: [string, ReactNode][] = [
    [es.assets.serialNumber, asset.serialNumber ?? '—'],
    [es.assets.assignee, asset.assignee ? `${asset.assignee.name}${asset.assignedAt ? ` · ${formatDateTime(asset.assignedAt)}` : ''}` : es.assets.noAssignee],
    [es.assets.location, asset.location?.name ?? es.assets.noLocation],
    [es.assets.purchaseDate, formatDate(asset.purchaseDate) ?? '—'],
    // El coste y el proveedor solo llegan a quien gestiona el inventario.
    ...(asset.supplier !== undefined ? [[es.assets.supplier, asset.supplier ?? '—'] satisfies [string, ReactNode]] : []),
    ...(asset.cost !== undefined ? [[es.assets.cost, formatCost(asset.cost) ?? '—'] satisfies [string, ReactNode]] : []),
    [es.assets.warrantyEnd, formatDate(asset.warrantyEnd) ?? '—'],
    [es.assets.createdBy, `${asset.createdBy.name} · ${formatDateTime(asset.createdAt) ?? ''}`],
  ];
  if (asset.retiredAt) rows.push([es.assets.retiredAt, formatDateTime(asset.retiredAt)]);

  return (
    <Card>
      <div className="flex items-start justify-between gap-4">
        <h2 className="text-base font-semibold text-slate-900">{es.assets.dataTitle}</h2>
        {asset.allowed.edit && (
          <Button
            variant="ghost"
            className="-my-2"
            onClick={() => {
              setEditing(true);
            }}
          >
            {es.assets.edit}
          </Button>
        )}
      </div>
      {editing && catalog.isPending && <Spinner label={es.common.loading} />}
      <dl className="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
        {rows.map(([label, value]) => (
          <div key={label}>
            <dt className="text-slate-500">{label}</dt>
            <dd className="mt-0.5 break-words text-slate-900">{value}</dd>
          </div>
        ))}
      </dl>
      {asset.description && (
        <div className="mt-4 text-sm">
          <h3 className="text-slate-500">{es.assets.description}</h3>
          <p className="mt-0.5 whitespace-pre-line text-slate-900">{asset.description}</p>
        </div>
      )}
      {asset.notes && (
        <div className="mt-4 rounded-md bg-amber-50 p-3 text-sm ring-1 ring-amber-200 ring-inset">
          <h3 className="font-medium text-amber-900">{es.assets.notes}</h3>
          <p className="mt-0.5 whitespace-pre-line text-amber-900">{asset.notes}</p>
        </div>
      )}
    </Card>
  );
}

function AssetAssignments({ asset }: { asset: Asset }) {
  return (
    <Card title={es.assets.assignments.title}>
      {asset.assignments.length === 0 ? (
        <p className="text-sm text-slate-500">{es.assets.assignments.empty}</p>
      ) : (
        <ol className="space-y-3">
          {asset.assignments.map((assignment) => (
            <li key={assignment.id} className="rounded-lg border border-slate-200 p-3 text-sm">
              <p className="flex flex-wrap items-center gap-2 font-medium text-slate-900">
                {assignment.user.name}
                {assignment.returnedAt === null && <span className="rounded bg-blue-50 px-1.5 text-xs text-blue-700">{es.assets.assignments.current}</span>}
              </p>
              <p className="text-slate-600">{es.assets.assignments.deliveredBy(assignment.assignedBy.name, formatDateTime(assignment.assignedAt) ?? '')}</p>
              {assignment.assignNotes && <p className="text-slate-500 italic">{assignment.assignNotes}</p>}
              {assignment.returnedAt && (
                <>
                  <p className="text-slate-600">
                    {es.assets.assignments.returnedBy(assignment.returnedBy?.name ?? es.tickets.system, formatDateTime(assignment.returnedAt) ?? '')}
                  </p>
                  {assignment.returnNotes && <p className="text-slate-500 italic">{assignment.returnNotes}</p>}
                </>
              )}
            </li>
          ))}
        </ol>
      )}
    </Card>
  );
}

const STATUS_FIELDS = new Set(['status', 'created']);
const NO_VALUES = new Set(['created', 'description', 'notes']);

function historyValue(entry: AssetHistoryEntry, value: string | null): string {
  if (value === null || value === '') return '—';
  if (STATUS_FIELDS.has(entry.field)) return es.assets.statuses[value] ?? value;
  if (entry.field === 'type') return es.assets.types[value] ?? value;
  if (entry.field === 'purchaseDate' || entry.field === 'warrantyEnd') return formatDate(value) ?? value;
  if (entry.field === 'cost') return formatCost(Number(value)) ?? value;
  return value;
}

function AssetHistory({ entries }: { entries: AssetHistoryEntry[] }) {
  return (
    <Card title={es.assets.history.title}>
      <ol className="space-y-3">
        {entries.map((entry) => (
          <li key={entry.id} className="flex gap-3 text-sm text-slate-600">
            <span aria-hidden="true" className="mt-1.5 size-2 shrink-0 rounded-full bg-slate-300" />
            <p>
              <strong className="font-medium text-slate-900">{entry.author?.name ?? es.tickets.system}</strong>{' '}
              {es.assets.history.fields[entry.field] ?? entry.field}
              {/* Sin valores: campos de texto largo, o datos de compra ocultos para este usuario. */}
              {!NO_VALUES.has(entry.field) && (entry.oldValue !== null || entry.newValue !== null) && (
                <>
                  : {historyValue(entry, entry.oldValue)} → <span className="font-medium text-slate-900">{historyValue(entry, entry.newValue)}</span>
                </>
              )}{' '}
              <span className="whitespace-nowrap text-slate-500">· {formatDateTime(entry.createdAt)}</span>
            </p>
          </li>
        ))}
      </ol>
    </Card>
  );
}

function RelatedTickets({ asset }: { asset: Asset }) {
  const headingId = useId();

  return (
    <section aria-labelledby={headingId} className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
      <h2 id={headingId} className="text-base font-semibold text-slate-900">
        {es.assets.tickets.title}
      </h2>
      <p className="mt-1 text-sm text-slate-500">{es.assets.tickets.help}</p>
      {asset.tickets.length === 0 ? (
        <p className="mt-4 text-sm text-slate-500">{es.assets.tickets.empty}</p>
      ) : (
        <ul className="mt-4 divide-y divide-slate-100">
          {asset.tickets.map((ticket) => (
            <li key={ticket.id} className="py-2.5 text-sm">
              <Link to={`/tickets/${ticket.id}`} className="font-medium break-words text-blue-700 hover:underline">
                {ticket.title}
              </Link>
              <p className="mt-1 flex flex-wrap items-center gap-2 text-slate-500">
                <span className="font-mono text-xs">{ticket.code}</span>
                <TicketStatusBadge status={ticket.status} />
              </p>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
