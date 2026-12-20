import { useId, useState } from 'react';

import { Button } from '@/components/ui/Button';
import { SelectField, TextareaField, TextField } from '@/components/ui/fields';
import type { Feedback } from '@/features/tickets/components/useTicketAction';
import { es } from '@/i18n/es';

import { assetsApi, useAssetCatalog, useAssignablePeople, type Asset, type AssetStatusRequest } from '../api';
import { useAssetAction } from './useAssetAction';

type Mode = 'idle' | 'assign' | 'return';

const STATUS_BUTTONS: Record<AssetStatusRequest, { label: string; variant: 'secondary' | 'danger' }> = {
  in_repair: { label: es.assets.actions.toRepair, variant: 'secondary' },
  available: { label: es.assets.actions.repaired, variant: 'secondary' },
  retired: { label: es.assets.actions.retire, variant: 'danger' },
};

/** Acciones del ciclo de vida que la API permite al usuario (allowed). */
export function AssetActions({ asset, onFeedback }: { asset: Asset; onFeedback: (feedback: Feedback) => void }) {
  const headingId = useId();
  const [mode, setMode] = useState<Mode>('idle');
  const { run, busy } = useAssetAction(asset.id, onFeedback);
  const { allowed } = asset;
  const nothing = !allowed.assign && !allowed.return && allowed.statuses.length === 0;

  const close = (ok: boolean) => {
    if (ok) setMode('idle');
  };

  return (
    <section aria-labelledby={headingId} className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
      <h2 id={headingId} className="text-base font-semibold text-slate-900">
        {es.assets.actions.title}
      </h2>
      <div className="mt-4 space-y-4">
        {nothing && <p className="text-sm text-slate-500">{es.assets.actions.none}</p>}

        {mode === 'idle' && !nothing && (
          <div className="flex flex-col gap-2">
            {allowed.assign && (
              <Button
                onClick={() => {
                  setMode('assign');
                }}
              >
                {asset.assignee ? es.assets.actions.reassign : es.assets.actions.assign}
              </Button>
            )}
            {allowed.return && (
              <Button
                variant="secondary"
                onClick={() => {
                  setMode('return');
                }}
              >
                {es.assets.actions.return}
              </Button>
            )}
            {allowed.statuses.map((status) => (
              <Button
                key={status}
                variant={STATUS_BUTTONS[status].variant}
                disabled={busy}
                onClick={() => {
                  if (status === 'retired' && !window.confirm(es.assets.actions.retireConfirm(asset.code))) return;
                  void run(() => assetsApi.changeStatus(asset.id, status), es.assets.actions.statusChanged[status] ?? '');
                }}
              >
                {STATUS_BUTTONS[status].label}
              </Button>
            ))}
          </div>
        )}

        {mode === 'assign' && (
          <AssignForm
            asset={asset}
            busy={busy}
            onCancel={() => {
              setMode('idle');
            }}
            onSubmit={(person, notes, locationId) =>
              void run(() => assetsApi.assign(asset.id, person.id, notes, locationId), es.assets.actions.assigned(person.name)).then(close)
            }
          />
        )}

        {mode === 'return' && (
          <ReturnForm
            asset={asset}
            busy={busy}
            onCancel={() => {
              setMode('idle');
            }}
            onSubmit={(notes, locationId) => void run(() => assetsApi.return(asset.id, notes, locationId), es.assets.actions.returned).then(close)}
          />
        )}
      </div>
    </section>
  );
}

/** Ubicación opcional al entregar o devolver: por defecto se mantiene la actual. */
function LocationSelect({ value, onChange }: { value: string; onChange: (value: string) => void }) {
  const catalog = useAssetCatalog();

  return (
    <SelectField
      label={es.assets.actions.newLocation}
      optional
      value={value}
      onChange={(event) => {
        onChange(event.target.value);
      }}
    >
      <option value="">{es.assets.actions.keepLocation}</option>
      {catalog.data?.locations.map((location) => (
        <option key={location.id} value={location.id}>
          {location.name}
        </option>
      ))}
    </SelectField>
  );
}

const toLocation = (value: string): number | undefined => (value === '' ? undefined : Number(value));
const toNotes = (value: string): string | null => (value.trim() === '' ? null : value.trim());

interface AssignFormProps {
  asset: Asset;
  busy: boolean;
  onCancel: () => void;
  onSubmit: (person: { id: number; name: string }, notes: string | null, locationId: number | undefined) => void;
}

function AssignForm({ asset, busy, onCancel, onSubmit }: AssignFormProps) {
  const [search, setSearch] = useState('');
  const [person, setPerson] = useState<{ id: number; name: string } | null>(null);
  const [notes, setNotes] = useState('');
  const [location, setLocation] = useState('');
  const people = useAssignablePeople(search);
  const candidates = people.data?.filter((candidate) => candidate.id !== asset.assignee?.id) ?? [];

  return (
    <form
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault();
        if (person) onSubmit(person, toNotes(notes), toLocation(location));
      }}
    >
      {person ? (
        <div>
          <p className="text-sm font-medium text-slate-800">{es.assets.actions.assignTo}</p>
          <div className="mt-1.5 flex items-center gap-3">
            <span className="text-sm text-slate-900">{person.name}</span>
            <Button
              variant="ghost"
              onClick={() => {
                setPerson(null);
              }}
            >
              {es.tickets.change}
            </Button>
          </div>
        </div>
      ) : (
        <div>
          <TextField
            label={es.assets.actions.personSearch}
            type="search"
            hint={es.assets.actions.personSearchHint}
            autoFocus
            value={search}
            onChange={(event) => {
              setSearch(event.target.value);
            }}
          />
          {people.data && candidates.length === 0 && <p className="mt-2 text-sm text-slate-500">{es.assets.actions.noPeople}</p>}
          {candidates.length > 0 && (
            <ul aria-label={es.assets.actions.assignTo} className="mt-2 divide-y divide-slate-100 rounded-md border border-slate-200 bg-white">
              {candidates.map((candidate) => (
                <li key={candidate.id}>
                  <button
                    type="button"
                    aria-label={es.assets.actions.choose(candidate.name)}
                    className="w-full px-3 py-2 text-left text-sm hover:bg-slate-50 focus-visible:bg-slate-50 focus-visible:outline-none"
                    onClick={() => {
                      setPerson(candidate);
                    }}
                  >
                    <span className="block font-medium text-slate-900">{candidate.name}</span>
                    <span className="block break-all text-slate-500">{candidate.email}</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
      <TextareaField
        label={es.assets.actions.deliveryNotes}
        optional
        rows={2}
        maxLength={500}
        value={notes}
        onChange={(event) => {
          setNotes(event.target.value);
        }}
      />
      <LocationSelect value={location} onChange={setLocation} />
      <div className="flex flex-wrap gap-2">
        <Button type="submit" disabled={busy || !person}>
          {es.assets.actions.confirmAssign}
        </Button>
        <Button variant="secondary" onClick={onCancel}>
          {es.common.cancel}
        </Button>
      </div>
    </form>
  );
}

interface ReturnFormProps {
  asset: Asset;
  busy: boolean;
  onCancel: () => void;
  onSubmit: (notes: string | null, locationId: number | undefined) => void;
}

function ReturnForm({ asset, busy, onCancel, onSubmit }: ReturnFormProps) {
  const [notes, setNotes] = useState('');
  const [location, setLocation] = useState('');

  return (
    <form
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault();
        onSubmit(toNotes(notes), toLocation(location));
      }}
    >
      <p className="text-sm text-slate-700">
        {es.assets.assignee}: <span className="font-medium text-slate-900">{asset.assignee?.name}</span>
      </p>
      <TextareaField
        label={es.assets.actions.returnNotes}
        optional
        rows={2}
        maxLength={500}
        value={notes}
        onChange={(event) => {
          setNotes(event.target.value);
        }}
      />
      <LocationSelect value={location} onChange={setLocation} />
      <div className="flex flex-wrap gap-2">
        <Button type="submit" disabled={busy}>
          {es.assets.actions.confirmReturn}
        </Button>
        <Button variant="secondary" onClick={onCancel}>
          {es.common.cancel}
        </Button>
      </div>
    </form>
  );
}
