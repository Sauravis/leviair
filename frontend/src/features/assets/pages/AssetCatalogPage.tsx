import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';

import { Button } from '@/components/ui/Button';
import { StatusBadge } from '@/components/ui/StatusBadge';
import { Checkbox, TextField } from '@/components/ui/fields';
import { Alert, Card, PageHeader, Spinner } from '@/components/ui/layout';
import { errorText, type Feedback } from '@/features/tickets/components/useTicketAction';
import { es } from '@/i18n/es';

import { assetsKeys, catalogApi, useCatalogItems, type CatalogInput, type CatalogItem, type CatalogKind } from '../api';

interface Values {
  name: string;
  description: string;
  isActive: boolean;
}

const EMPTY: Values = { name: '', description: '', isActive: true };

function toInput(values: Values): CatalogInput {
  const description = values.description.trim();
  return { name: values.name.trim(), description: description === '' ? null : description, isActive: values.isActive };
}

function Fields({ values, onChange, autoFocus = false }: { values: Values; onChange: (values: Values) => void; autoFocus?: boolean }) {
  return (
    <div className="grid flex-1 gap-3 sm:grid-cols-2">
      <TextField
        label={es.assetCatalogs.name}
        value={values.name}
        maxLength={120}
        autoFocus={autoFocus}
        onChange={(event) => {
          onChange({ ...values, name: event.target.value });
        }}
      />
      <TextField
        label={es.assetCatalogs.description}
        optional
        value={values.description}
        maxLength={255}
        onChange={(event) => {
          onChange({ ...values, description: event.target.value });
        }}
      />
      <Checkbox
        label={es.assetCatalogs.isActive}
        checked={values.isActive}
        onChange={(event) => {
          onChange({ ...values, isActive: event.target.checked });
        }}
      />
    </div>
  );
}

/**
 * Administración de las categorías de activos o de las ubicaciones (misma estructura).
 * Lo que tiene activos no se puede eliminar: se desactiva.
 */
export function AssetCatalogPage({ kind }: { kind: CatalogKind }) {
  const texts = es.assetCatalogs[kind];
  const queryClient = useQueryClient();
  const items = useCatalogItems(kind);
  const [message, setMessage] = useState<Feedback>(null);
  const [draft, setDraft] = useState<Values>(EMPTY);
  const [creating, setCreating] = useState(false);

  const refresh = () =>
    Promise.all([
      queryClient.invalidateQueries({ queryKey: assetsKeys.catalogItems(kind) }),
      queryClient.invalidateQueries({ queryKey: assetsKeys.catalog }),
    ]);

  const create = async (event: React.SyntheticEvent) => {
    event.preventDefault();
    setCreating(true);
    setMessage(null);
    try {
      await catalogApi.create(kind, toInput(draft));
      setDraft(EMPTY);
      setMessage({ tone: 'success', text: texts.created });
      await refresh();
    } catch (e) {
      setMessage({ tone: 'error', text: errorText(e) });
    } finally {
      setCreating(false);
    }
  };

  return (
    <div className="mx-auto max-w-4xl space-y-6">
      <PageHeader title={texts.title} subtitle={texts.subtitle} />
      {message && <Alert tone={message.tone}>{message.text}</Alert>}
      {items.isError && <Alert tone="error">{es.common.loadError}</Alert>}
      {items.isPending && <Spinner label={es.common.loading} />}

      <Card title={texts.new}>
        <form onSubmit={(event) => void create(event)} className="flex flex-col gap-3">
          <Fields values={draft} onChange={setDraft} />
          <div>
            <Button type="submit" disabled={creating || draft.name.trim() === ''}>
              {es.common.create}
            </Button>
          </div>
        </form>
      </Card>

      {items.data && (
        <Card>
          {items.data.length === 0 ? (
            <p className="text-sm text-slate-500">{texts.empty}</p>
          ) : (
            <ul className="divide-y divide-slate-100">
              {items.data.map((item) => (
                <CatalogRow key={item.id} kind={kind} item={item} onChange={refresh} onMessage={setMessage} />
              ))}
            </ul>
          )}
        </Card>
      )}
    </div>
  );
}

interface RowProps {
  kind: CatalogKind;
  item: CatalogItem;
  onChange: () => Promise<unknown>;
  onMessage: (message: Feedback) => void;
}

function CatalogRow({ kind, item, onChange, onMessage }: RowProps) {
  const texts = es.assetCatalogs[kind];
  const initial: Values = { name: item.name, description: item.description ?? '', isActive: item.isActive };
  const [editing, setEditing] = useState(false);
  const [values, setValues] = useState<Values>(initial);
  const [busy, setBusy] = useState(false);

  const run = async (action: () => Promise<unknown>, success: string) => {
    setBusy(true);
    onMessage(null);
    try {
      await action();
      onMessage({ tone: 'success', text: success });
      setEditing(false);
      await onChange();
    } catch (e) {
      onMessage({ tone: 'error', text: errorText(e) });
    } finally {
      setBusy(false);
    }
  };

  if (editing) {
    return (
      <li className="py-4">
        <form
          className="flex flex-col gap-3"
          onSubmit={(event) => {
            event.preventDefault();
            void run(() => catalogApi.update(kind, item.id, toInput(values)), texts.updated);
          }}
        >
          <Fields values={values} onChange={setValues} autoFocus />
          <div className="flex gap-2">
            <Button type="submit" disabled={busy || values.name.trim() === ''}>
              {es.common.save}
            </Button>
            <Button
              variant="secondary"
              onClick={() => {
                setValues(initial);
                setEditing(false);
              }}
            >
              {es.common.cancel}
            </Button>
          </div>
        </form>
      </li>
    );
  }

  return (
    <li className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
      <div className="min-w-0">
        <p className="flex flex-wrap items-center gap-2 font-medium text-slate-900">
          {item.name}
          {item.isActive ? (
            <StatusBadge tone="success">{es.assetCatalogs.active}</StatusBadge>
          ) : (
            <StatusBadge tone="neutral">{es.assetCatalogs.inactive}</StatusBadge>
          )}
        </p>
        {item.description && <p className="text-sm text-slate-600">{item.description}</p>}
        <p className="text-sm text-slate-500">
          {es.assetCatalogs.assets}: {item.assetCount}
        </p>
      </div>
      <div className="flex gap-2">
        <Button
          variant="secondary"
          aria-label={`${es.common.edit} ${item.name}`}
          onClick={() => {
            setEditing(true);
          }}
        >
          {es.common.edit}
        </Button>
        <Button
          variant="danger"
          aria-label={`${es.common.delete} ${item.name}`}
          disabled={busy}
          onClick={() => {
            if (window.confirm(texts.deleteConfirm(item.name))) {
              void run(() => catalogApi.remove(kind, item.id), texts.deleted);
            }
          }}
        >
          {es.common.delete}
        </Button>
      </div>
    </li>
  );
}
