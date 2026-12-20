import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';

import { Button } from '@/components/ui/Button';
import { StatusBadge } from '@/components/ui/StatusBadge';
import { Checkbox, SelectField, TextField } from '@/components/ui/fields';
import { Alert, Card, PageHeader, Spinner } from '@/components/ui/layout';
import { useSupportGroups, type SupportGroup } from '@/features/users/api';
import { es } from '@/i18n/es';

import { categoriesApi, ticketsKeys, useTicketCategories, type CategoryInput, type TicketCategory } from '../api';
import { errorText, type Feedback } from '../components/useTicketAction';

interface CategoryValues {
  name: string;
  description: string;
  defaultGroupId: string;
  isActive: boolean;
}

const EMPTY: CategoryValues = { name: '', description: '', defaultGroupId: '', isActive: true };

function toInput(values: CategoryValues): CategoryInput {
  const description = values.description.trim();
  return {
    name: values.name.trim(),
    description: description === '' ? null : description,
    defaultGroupId: values.defaultGroupId === '' ? null : Number(values.defaultGroupId),
    isActive: values.isActive,
  };
}

function CategoryFields({
  values,
  onChange,
  groups,
  autoFocus = false,
}: {
  values: CategoryValues;
  onChange: (values: CategoryValues) => void;
  groups: SupportGroup[];
  autoFocus?: boolean;
}) {
  return (
    <div className="grid flex-1 gap-3 sm:grid-cols-2">
      <TextField
        label={es.categories.name}
        value={values.name}
        maxLength={120}
        autoFocus={autoFocus}
        onChange={(event) => {
          onChange({ ...values, name: event.target.value });
        }}
      />
      <TextField
        label={es.categories.description}
        optional
        value={values.description}
        maxLength={255}
        onChange={(event) => {
          onChange({ ...values, description: event.target.value });
        }}
      />
      <SelectField
        label={es.categories.defaultGroup}
        value={values.defaultGroupId}
        onChange={(event) => {
          onChange({ ...values, defaultGroupId: event.target.value });
        }}
      >
        <option value="">{es.categories.noDefaultGroup}</option>
        {groups.map((group) => (
          <option key={group.id} value={group.id}>
            {group.name}
          </option>
        ))}
      </SelectField>
      <div className="flex items-end pb-2">
        <Checkbox
          label={es.categories.isActive}
          checked={values.isActive}
          onChange={(event) => {
            onChange({ ...values, isActive: event.target.checked });
          }}
        />
      </div>
    </div>
  );
}

export function CategoriesPage() {
  const queryClient = useQueryClient();
  const categories = useTicketCategories();
  const groups = useSupportGroups();
  const [message, setMessage] = useState<Feedback>(null);
  const [draft, setDraft] = useState<CategoryValues>(EMPTY);
  const [creating, setCreating] = useState(false);

  const refresh = () => Promise.all([
    queryClient.invalidateQueries({ queryKey: ticketsKeys.categories }),
    queryClient.invalidateQueries({ queryKey: ticketsKeys.catalog }),
  ]);

  const create = async (event: React.SyntheticEvent) => {
    event.preventDefault();
    setCreating(true);
    setMessage(null);
    try {
      await categoriesApi.create(toInput(draft));
      setDraft(EMPTY);
      setMessage({ tone: 'success', text: es.categories.created });
      await refresh();
    } catch (e) {
      setMessage({ tone: 'error', text: errorText(e) });
    } finally {
      setCreating(false);
    }
  };

  const loading = categories.isPending || groups.isPending;

  return (
    <div className="mx-auto max-w-4xl space-y-6">
      <PageHeader title={es.categories.title} subtitle={es.categories.subtitle} />
      {message && <Alert tone={message.tone}>{message.text}</Alert>}
      {(categories.isError || groups.isError) && <Alert tone="error">{es.common.loadError}</Alert>}
      {loading && <Spinner label={es.common.loading} />}

      {groups.data && (
        <Card title={es.categories.new}>
          <form onSubmit={(event) => void create(event)} className="flex flex-col gap-3">
            <CategoryFields values={draft} onChange={setDraft} groups={groups.data} />
            <div>
              <Button type="submit" disabled={creating || draft.name.trim() === ''}>
                {es.common.create}
              </Button>
            </div>
          </form>
        </Card>
      )}

      {categories.data && groups.data && (
        <Card>
          {categories.data.length === 0 ? (
            <p className="text-sm text-slate-500">{es.categories.empty}</p>
          ) : (
            <ul className="divide-y divide-slate-100">
              {categories.data.map((category) => (
                <CategoryRow key={category.id} category={category} groups={groups.data} onChange={refresh} onMessage={setMessage} />
              ))}
            </ul>
          )}
        </Card>
      )}
    </div>
  );
}

interface RowProps {
  category: TicketCategory;
  groups: SupportGroup[];
  onChange: () => Promise<unknown>;
  onMessage: (message: Feedback) => void;
}

function CategoryRow({ category, groups, onChange, onMessage }: RowProps) {
  const initial: CategoryValues = {
    name: category.name,
    description: category.description ?? '',
    defaultGroupId: category.defaultGroup ? String(category.defaultGroup.id) : '',
    isActive: category.isActive,
  };
  const [editing, setEditing] = useState(false);
  const [values, setValues] = useState<CategoryValues>(initial);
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
            void run(() => categoriesApi.update(category.id, toInput(values)), es.categories.updated);
          }}
        >
          <CategoryFields values={values} onChange={setValues} groups={groups} autoFocus />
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
          {category.name}
          {category.isActive ? (
            <StatusBadge tone="success">{es.categories.active}</StatusBadge>
          ) : (
            <StatusBadge tone="neutral">{es.categories.inactive}</StatusBadge>
          )}
        </p>
        {category.description && <p className="text-sm text-slate-600">{category.description}</p>}
        <p className="text-sm text-slate-500">
          {es.categories.defaultGroup}: {category.defaultGroup?.name ?? es.categories.noDefaultGroup} · {es.categories.tickets}: {category.ticketCount}
        </p>
      </div>
      <div className="flex gap-2">
        <Button
          variant="secondary"
          aria-label={`${es.common.edit} ${category.name}`}
          onClick={() => {
            setEditing(true);
          }}
        >
          {es.common.edit}
        </Button>
        <Button
          variant="danger"
          aria-label={`${es.common.delete} ${category.name}`}
          disabled={busy}
          onClick={() => {
            if (window.confirm(es.categories.deleteConfirm(category.name))) {
              void run(() => categoriesApi.remove(category.id), es.categories.deleted);
            }
          }}
        >
          {es.common.delete}
        </Button>
      </div>
    </li>
  );
}
