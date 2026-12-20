import { useId, useState } from 'react';
import { Link } from 'react-router';

import { Button } from '@/components/ui/Button';
import { TextField } from '@/components/ui/fields';
import { useAuth } from '@/features/auth/api';
import { useAssets } from '@/features/assets/api';
import { AssetStatusBadge } from '@/features/assets/components/badges';
import { es } from '@/i18n/es';
import { Permission } from '@/lib/permissions';

import { ticketsApi, type Ticket } from '../api';
import { useTicketAction, type Feedback } from './useTicketAction';

/**
 * Activos vinculados al ticket. El soporte con acceso al inventario los vincula y
 * desvincula; el solicitante solo ve qué equipos son.
 */
export function TicketAssets({ ticket, onFeedback }: { ticket: Ticket; onFeedback: (feedback: Feedback) => void }) {
  const headingId = useId();
  const { can } = useAuth();
  const { run, busy } = useTicketAction(ticket.id, onFeedback);
  const [adding, setAdding] = useState(false);
  const canOpenAssets = can(Permission.AssetsView);

  return (
    <section aria-labelledby={headingId} className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
      <h2 id={headingId} className="text-base font-semibold text-slate-900">
        {es.tickets.assets.title}
      </h2>
      <p className="mt-1 text-sm text-slate-500">{es.tickets.assets.help}</p>

      {ticket.assets.length === 0 ? (
        <p className="mt-4 text-sm text-slate-500">{es.tickets.assets.empty}</p>
      ) : (
        <ul className="mt-4 divide-y divide-slate-100">
          {ticket.assets.map((asset) => (
            <li key={asset.id} className="flex items-start justify-between gap-3 py-2.5 text-sm">
              <div className="min-w-0">
                {canOpenAssets ? (
                  <Link to={`/activos/${asset.id}`} className="font-medium break-words text-blue-700 hover:underline">
                    {asset.manufacturer} {asset.model}
                  </Link>
                ) : (
                  <p className="font-medium break-words text-slate-900">
                    {asset.manufacturer} {asset.model}
                  </p>
                )}
                <p className="mt-0.5 flex flex-wrap items-center gap-2 text-slate-500">
                  <span className="font-mono text-xs">{asset.code}</span>
                  {es.assets.types[asset.type]}
                  {asset.status && <AssetStatusBadge status={asset.status} />}
                </p>
                {asset.assignee && <p className="text-slate-500">{asset.assignee.name}</p>}
              </div>
              {ticket.allowed.linkAssets && (
                <Button
                  variant="ghost"
                  className="-my-1 shrink-0"
                  aria-label={es.tickets.assets.unlinkLabel(asset.code)}
                  disabled={busy}
                  onClick={() => void run(() => ticketsApi.unlinkAsset(ticket.id, asset.id), es.tickets.assets.unlinked)}
                >
                  {es.tickets.assets.unlink}
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}

      {ticket.allowed.linkAssets &&
        (adding ? (
          <AssetSearch
            excluded={ticket.assets.map((asset) => asset.id)}
            busy={busy}
            onPick={(assetId) => void run(() => ticketsApi.linkAsset(ticket.id, assetId), es.tickets.assets.linked)}
            onClose={() => {
              setAdding(false);
            }}
          />
        ) : (
          <Button
            variant="secondary"
            className="mt-4 w-full"
            onClick={() => {
              setAdding(true);
            }}
          >
            {es.tickets.assets.add}
          </Button>
        ))}
    </section>
  );
}

interface AssetSearchProps {
  excluded: number[];
  busy: boolean;
  onPick: (assetId: number) => void;
  onClose: () => void;
}

function AssetSearch({ excluded, busy, onPick, onClose }: AssetSearchProps) {
  const [search, setSearch] = useState('');
  const term = search.trim();
  const results = useAssets({ search: term, status: 'in_service' }, term.length >= 2);
  const candidates = results.data?.data.filter((asset) => !excluded.includes(asset.id)) ?? [];

  return (
    <div className="mt-4 space-y-3">
      <TextField
        label={es.tickets.assets.search}
        type="search"
        hint={es.tickets.assets.searchHint}
        autoFocus
        value={search}
        onChange={(event) => {
          setSearch(event.target.value);
        }}
      />
      {term.length >= 2 && results.data && candidates.length === 0 && <p className="text-sm text-slate-500">{es.tickets.assets.noResults}</p>}
      {term.length >= 2 && candidates.length > 0 && (
        <ul aria-label={es.tickets.assets.search} className="divide-y divide-slate-100 rounded-md border border-slate-200">
          {candidates.map((asset) => (
            <li key={asset.id}>
              <button
                type="button"
                disabled={busy}
                aria-label={es.tickets.assets.link(asset.code)}
                className="w-full px-3 py-2 text-left text-sm hover:bg-slate-50 focus-visible:bg-slate-50 focus-visible:outline-none disabled:opacity-50"
                onClick={() => {
                  onPick(asset.id);
                }}
              >
                <span className="block font-medium text-slate-900">
                  {asset.manufacturer} {asset.model}
                </span>
                <span className="block text-slate-500">
                  <span className="font-mono text-xs">{asset.code}</span> · {asset.assignee?.name ?? es.assets.noAssignee}
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}
      <Button variant="secondary" className="w-full" onClick={onClose}>
        {es.common.cancel}
      </Button>
    </div>
  );
}
