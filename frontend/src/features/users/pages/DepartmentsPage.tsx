import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';

import { ApiError } from '@/api/client';
import { Button } from '@/components/ui/Button';
import { TextField } from '@/components/ui/fields';
import { Alert, Card, PageHeader, Spinner } from '@/components/ui/layout';
import { es } from '@/i18n/es';

import { departmentsApi, useDepartments, type Department } from '../api';

type Message = { tone: 'success' | 'error'; text: string } | null;

function errorText(error: unknown, field: string): string {
  if (error instanceof ApiError) return error.fieldErrors[field] ?? error.message;
  return es.errors.unexpected;
}

export function DepartmentsPage() {
  const queryClient = useQueryClient();
  const { data, isPending, isError } = useDepartments();
  const [message, setMessage] = useState<Message>(null);
  const [newName, setNewName] = useState('');
  const [creating, setCreating] = useState(false);

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['departments'] });

  const create = async (event: React.SyntheticEvent) => {
    event.preventDefault();
    setCreating(true);
    setMessage(null);
    try {
      await departmentsApi.create(newName.trim());
      setNewName('');
      setMessage({ tone: 'success', text: es.departments.created });
      await refresh();
    } catch (e) {
      setMessage({ tone: 'error', text: errorText(e, 'name') });
    } finally {
      setCreating(false);
    }
  };

  return (
    <div className="mx-auto max-w-3xl space-y-6">
      <PageHeader title={es.departments.title} subtitle={es.departments.subtitle} />
      {message && <Alert tone={message.tone}>{message.text}</Alert>}

      <Card title={es.departments.new}>
        <form onSubmit={(event) => void create(event)} className="flex flex-col gap-3 sm:flex-row sm:items-end">
          <div className="flex-1">
            <TextField
              label={es.departments.name}
              value={newName}
              maxLength={120}
              onChange={(event) => {
                setNewName(event.target.value);
              }}
            />
          </div>
          <Button type="submit" disabled={creating || newName.trim() === ''}>
            {es.common.create}
          </Button>
        </form>
      </Card>

      {isPending && <Spinner label={es.common.loading} />}
      {isError && <Alert tone="error">{es.common.loadError}</Alert>}
      {data && (
        <Card>
          {data.length === 0 ? (
            <p className="text-sm text-slate-500">{es.departments.empty}</p>
          ) : (
            <ul className="divide-y divide-slate-100">
              {data.map((department) => (
                <DepartmentRow key={department.id} department={department} onChange={refresh} onMessage={setMessage} />
              ))}
            </ul>
          )}
        </Card>
      )}
    </div>
  );
}

interface RowProps {
  department: Department;
  onChange: () => Promise<unknown>;
  onMessage: (message: Message) => void;
}

function DepartmentRow({ department, onChange, onMessage }: RowProps) {
  const [editing, setEditing] = useState(false);
  const [name, setName] = useState(department.name);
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
      onMessage({ tone: 'error', text: errorText(e, 'name') });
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
            void run(() => departmentsApi.update(department.id, name.trim()), es.departments.updated);
          }}
        >
          <div className="flex-1">
            <TextField
              label={es.departments.name}
              value={name}
              maxLength={120}
              autoFocus
              onChange={(event) => {
                setName(event.target.value);
              }}
            />
          </div>
          <div className="flex gap-2">
            <Button type="submit" disabled={busy || name.trim() === ''}>
              {es.common.save}
            </Button>
            <Button
              variant="secondary"
              onClick={() => {
                setName(department.name);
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
      <div>
        <p className="font-medium text-slate-900">{department.name}</p>
        <p className="text-sm text-slate-500">
          {es.departments.users}: {department.userCount}
        </p>
      </div>
      <div className="flex gap-2">
        <Button
          variant="secondary"
          aria-label={`${es.common.edit} ${department.name}`}
          onClick={() => {
            setEditing(true);
          }}
        >
          {es.common.edit}
        </Button>
        <Button
          variant="danger"
          aria-label={`${es.common.delete} ${department.name}`}
          disabled={busy}
          onClick={() => {
            if (window.confirm(es.departments.deleteConfirm(department.name))) {
              void run(() => departmentsApi.remove(department.id), es.departments.deleted);
            }
          }}
        >
          {es.common.delete}
        </Button>
      </div>
    </li>
  );
}
