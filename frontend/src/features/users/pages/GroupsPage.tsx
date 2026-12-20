import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';

import { ApiError } from '@/api/client';
import { Button } from '@/components/ui/Button';
import { TextField } from '@/components/ui/fields';
import { Alert, Card, PageHeader, Spinner } from '@/components/ui/layout';
import { es } from '@/i18n/es';

import { groupsApi, useSupportGroups, type SupportGroup } from '../api';

type Message = { tone: 'success' | 'error'; text: string } | null;

interface GroupValues {
  name: string;
  description: string;
}

function errorText(error: unknown): string {
  if (error instanceof ApiError) {
    const fields = error.fieldErrors;
    return fields.name ?? fields.description ?? error.message;
  }
  return es.errors.unexpected;
}

function toInput(values: GroupValues) {
  const description = values.description.trim();
  return { name: values.name.trim(), description: description === '' ? null : description };
}

function GroupFields({ values, onChange, autoFocus = false }: { values: GroupValues; onChange: (values: GroupValues) => void; autoFocus?: boolean }) {
  return (
    <div className="grid flex-1 gap-3 sm:grid-cols-2">
      <TextField
        label={es.groups.name}
        value={values.name}
        maxLength={120}
        autoFocus={autoFocus}
        onChange={(event) => {
          onChange({ ...values, name: event.target.value });
        }}
      />
      <TextField
        label={es.groups.description}
        optional
        value={values.description}
        maxLength={255}
        onChange={(event) => {
          onChange({ ...values, description: event.target.value });
        }}
      />
    </div>
  );
}

export function GroupsPage() {
  const queryClient = useQueryClient();
  const { data, isPending, isError } = useSupportGroups();
  const [message, setMessage] = useState<Message>(null);
  const [draft, setDraft] = useState<GroupValues>({ name: '', description: '' });
  const [creating, setCreating] = useState(false);

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['support-groups'] });

  const create = async (event: React.SyntheticEvent) => {
    event.preventDefault();
    setCreating(true);
    setMessage(null);
    try {
      await groupsApi.create(toInput(draft));
      setDraft({ name: '', description: '' });
      setMessage({ tone: 'success', text: es.groups.created });
      await refresh();
    } catch (e) {
      setMessage({ tone: 'error', text: errorText(e) });
    } finally {
      setCreating(false);
    }
  };

  return (
    <div className="mx-auto max-w-3xl space-y-6">
      <PageHeader title={es.groups.title} subtitle={es.groups.subtitle} />
      {message && <Alert tone={message.tone}>{message.text}</Alert>}

      <Card title={es.groups.new}>
        <form onSubmit={(event) => void create(event)} className="flex flex-col gap-3 sm:flex-row sm:items-end">
          <GroupFields values={draft} onChange={setDraft} />
          <Button type="submit" disabled={creating || draft.name.trim() === ''}>
            {es.common.create}
          </Button>
        </form>
      </Card>

      {isPending && <Spinner label={es.common.loading} />}
      {isError && <Alert tone="error">{es.common.loadError}</Alert>}
      {data && (
        <Card>
          {data.length === 0 ? (
            <p className="text-sm text-slate-500">{es.groups.empty}</p>
          ) : (
            <ul className="divide-y divide-slate-100">
              {data.map((group) => (
                <GroupRow key={group.id} group={group} onChange={refresh} onMessage={setMessage} />
              ))}
            </ul>
          )}
        </Card>
      )}
    </div>
  );
}

interface RowProps {
  group: SupportGroup;
  onChange: () => Promise<unknown>;
  onMessage: (message: Message) => void;
}

function GroupRow({ group, onChange, onMessage }: RowProps) {
  const initial = { name: group.name, description: group.description ?? '' };
  const [editing, setEditing] = useState(false);
  const [values, setValues] = useState<GroupValues>(initial);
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
      <li className="py-3">
        <form
          className="flex flex-col gap-3 sm:flex-row sm:items-end"
          onSubmit={(event) => {
            event.preventDefault();
            void run(() => groupsApi.update(group.id, toInput(values)), es.groups.updated);
          }}
        >
          <GroupFields values={values} onChange={setValues} autoFocus />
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
        <p className="font-medium text-slate-900">{group.name}</p>
        {group.description && <p className="text-sm text-slate-600">{group.description}</p>}
        <p className="text-sm text-slate-500">
          {es.groups.members}: {group.memberCount}
        </p>
      </div>
      <div className="flex gap-2">
        <Button
          variant="secondary"
          aria-label={`${es.common.edit} ${group.name}`}
          onClick={() => {
            setEditing(true);
          }}
        >
          {es.common.edit}
        </Button>
        <Button
          variant="danger"
          aria-label={`${es.common.delete} ${group.name}`}
          disabled={busy}
          onClick={() => {
            if (window.confirm(es.groups.deleteConfirm(group.name))) {
              void run(() => groupsApi.remove(group.id), es.groups.deleted);
            }
          }}
        >
          {es.common.delete}
        </Button>
      </div>
    </li>
  );
}
