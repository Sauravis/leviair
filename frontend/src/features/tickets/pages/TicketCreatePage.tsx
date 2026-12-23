import { zodResolver } from '@hookform/resolvers/zod';
import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useForm, useWatch, type UseFormRegisterReturn } from 'react-hook-form';
import { Link, useNavigate } from 'react-router';
import { z } from 'zod';

import { ApiError } from '@/api/client';
import { Button } from '@/components/ui/Button';
import { Checkbox, SelectField, TextareaField, TextField } from '@/components/ui/fields';
import { Alert, Card, PageHeader, Spinner } from '@/components/ui/layout';
import { useMyAssets } from '@/features/assets/api';
import { useAuth } from '@/features/auth/api';
import { es } from '@/i18n/es';
import { applyServerErrors } from '@/lib/forms';
import { Permission } from '@/lib/permissions';

import {
  LEVELS,
  priorityFor,
  TICKET_TYPES,
  ticketsApi,
  ticketsKeys,
  useAssignees,
  useRequesters,
  useTicketCatalog,
  type Reference,
  type TicketCatalog,
  type TicketInput,
} from '../api';
import { PriorityBadge } from '../components/badges';

const schema = z.object({
  type: z.enum(['incident', 'request'], { error: es.validation.required }),
  categoryId: z.string().min(1, es.validation.required),
  title: z.string().trim().min(1, es.validation.required).max(200, es.validation.maxLength(200)),
  description: z.string().trim().min(1, es.validation.required).max(10000, es.validation.maxLength(10000)),
  impact: z.enum(['high', 'medium', 'low']),
  urgency: z.enum(['high', 'medium', 'low']),
  groupId: z.string(),
  assigneeId: z.string(),
});

type FormValues = z.infer<typeof schema>;

const FIELDS = ['type', 'categoryId', 'title', 'description', 'impact', 'urgency', 'groupId', 'assigneeId'] as const;

export function TicketCreatePage() {
  const catalog = useTicketCatalog();

  return (
    <div className="max-w-3xl space-y-6">
      <PageHeader title={es.tickets.newTitle} subtitle={es.tickets.newSubtitle} />
      {catalog.isError && <Alert tone="error">{es.common.loadError}</Alert>}
      {catalog.isPending && <Spinner label={es.common.loading} />}
      {catalog.data && <TicketForm catalog={catalog.data} />}
    </div>
  );
}

function TicketForm({ catalog }: { catalog: TicketCatalog }) {
  const { can, user } = useAuth();
  const isStaff = can(Permission.TicketsHandle) || can(Permission.TicketsViewAll);
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [error, setError] = useState<string | null>(null);
  const [requester, setRequester] = useState<Reference | null>(null);
  const [requesterError, setRequesterError] = useState<string | undefined>();
  const [assetIds, setAssetIds] = useState<number[]>([]);
  const [assetsError, setAssetsError] = useState<string | undefined>();

  const {
    register,
    handleSubmit,
    control,
    setValue,
    setError: setFieldError,
    formState: { errors, isSubmitting },
  } = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: { type: 'incident', categoryId: '', title: '', description: '', impact: 'medium', urgency: 'medium', groupId: '', assigneeId: '' },
  });

  const type = useWatch({ control, name: 'type' });
  const groupId = useWatch({ control, name: 'groupId' });
  const impact = useWatch({ control, name: 'impact' });
  const urgency = useWatch({ control, name: 'urgency' });
  const computedCode = priorityFor(catalog.matrix, impact, urgency);
  const computed = catalog.priorities.find((priority) => priority.code === computedCode);

  const submit = handleSubmit(async (values) => {
    setError(null);
    setRequesterError(undefined);
    setAssetsError(undefined);
    const input: TicketInput = {
      type: values.type,
      title: values.title,
      description: values.description,
      categoryId: Number(values.categoryId),
      ...(requester && { requesterId: requester.id }),
      ...(isStaff && { impact: values.impact, urgency: values.urgency }),
      ...(values.groupId && { groupId: Number(values.groupId) }),
      ...(values.assigneeId && { assigneeId: Number(values.assigneeId) }),
      ...(assetIds.length > 0 && { assetIds }),
    };

    try {
      const ticket = await ticketsApi.create(input);
      await queryClient.invalidateQueries({ queryKey: ticketsKeys.all });
      void navigate(`/tickets/${ticket.id}`, { state: { flash: es.tickets.created } });
    } catch (e) {
      const general = applyServerErrors(e, setFieldError, FIELDS);
      const fieldErrors = e instanceof ApiError ? e.fieldErrors : {};
      if (fieldErrors.requesterId) {
        setRequesterError(fieldErrors.requesterId);
      } else if (fieldErrors.assetIds) {
        setAssetsError(fieldErrors.assetIds);
      } else if (general) {
        setError(general);
      }
    }
  });

  return (
    <form noValidate onSubmit={(event) => void submit(event)} className="space-y-6">
      {error && <Alert tone="error">{error}</Alert>}

      <Card>
        <div className="space-y-5">
          <fieldset>
            <legend className="text-sm font-medium text-slate-800">{es.tickets.type}</legend>
            <div className="mt-2 grid gap-3 sm:grid-cols-2">
              {TICKET_TYPES.map((value) => (
                <label
                  key={value}
                  className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm ${
                    type === value ? 'border-blue-600 bg-blue-50 ring-1 ring-blue-600' : 'border-slate-300 hover:bg-slate-50'
                  }`}
                >
                  <input type="radio" value={value} className="mt-0.5 size-4 shrink-0 accent-blue-700" {...register('type')} />
                  <span>
                    <span className="block font-medium text-slate-900">{es.tickets.types[value]}</span>
                    <span className="block text-slate-600">{es.tickets.typeHints[value]}</span>
                  </span>
                </label>
              ))}
            </div>
          </fieldset>

          <SelectField label={es.tickets.category} error={errors.categoryId?.message} {...register('categoryId')}>
            <option value="">{es.tickets.chooseCategory}</option>
            {catalog.categories.map((category) => (
              <option key={category.id} value={category.id}>
                {category.description ? `${category.name} — ${category.description}` : category.name}
              </option>
            ))}
          </SelectField>

          <TextField label={es.tickets.titleField} hint={es.tickets.titleHint} maxLength={200} error={errors.title?.message} {...register('title')} />

          <TextareaField
            label={es.tickets.description}
            hint={es.tickets.descriptionHint}
            rows={6}
            maxLength={10000}
            error={errors.description?.message}
            {...register('description')}
          />

          <MyAssetsPicker selected={assetIds} onChange={setAssetIds} error={assetsError} />
        </div>
      </Card>

      {isStaff && (
        <Card title={es.tickets.staffOptions} description={es.tickets.staffOptionsHelp}>
          <div className="space-y-5">
            <RequesterPicker selected={requester} onSelect={setRequester} selfName={user?.name ?? ''} error={requesterError} />
            <div className="grid gap-5 sm:grid-cols-3">
              <SelectField label={es.tickets.impact} hint={es.tickets.impactHint} error={errors.impact?.message} {...register('impact')}>
                {LEVELS.map((level) => (
                  <option key={level} value={level}>
                    {es.tickets.levels[level]}
                  </option>
                ))}
              </SelectField>
              <SelectField label={es.tickets.urgency} hint={es.tickets.urgencyHint} error={errors.urgency?.message} {...register('urgency')}>
                {LEVELS.map((level) => (
                  <option key={level} value={level}>
                    {es.tickets.urgencyLevels[level]}
                  </option>
                ))}
              </SelectField>
              <div>
                <p className="text-sm font-medium text-slate-800">{es.tickets.computedPriority}</p>
                <p className="mt-2" aria-live="polite">
                  {computed ? <PriorityBadge priority={computed} /> : '—'}
                </p>
                <p className="mt-1.5 text-sm text-slate-500">{es.tickets.computedPriorityHint}</p>
              </div>
            </div>
            <div className="grid gap-5 sm:grid-cols-2">
              <SelectField
                label={es.tickets.group}
                optional
                hint={es.tickets.defaultGroupHint}
                error={errors.groupId?.message}
                {...register('groupId', {
                  onChange: () => {
                    setValue('assigneeId', '');
                  },
                })}
              >
                <option value="">—</option>
                {catalog.groups.map((group) => (
                  <option key={group.id} value={group.id}>
                    {group.name}
                  </option>
                ))}
              </SelectField>
              <AssigneeSelect groupId={groupId} error={errors.assigneeId?.message} register={register('assigneeId')} />
            </div>
          </div>
        </Card>
      )}

      <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
        <Link
          to="/tickets"
          className="rounded-md px-3.5 py-2 text-center text-sm font-medium text-slate-700 ring-1 ring-slate-300 ring-inset hover:bg-slate-50"
        >
          {es.common.cancel}
        </Link>
        <Button type="submit" disabled={isSubmitting}>
          {isSubmitting ? es.tickets.submitting : es.tickets.submit}
        </Button>
      </div>
    </form>
  );
}

/** Equipos asignados al usuario que puede marcar como afectados (si tiene alguno). */
function MyAssetsPicker({ selected, onChange, error }: { selected: number[]; onChange: (ids: number[]) => void; error: string | undefined }) {
  const mine = useMyAssets();
  const usable = mine.data?.filter((asset) => asset.status !== 'retired') ?? [];

  if (usable.length === 0) return null;

  return (
    <fieldset>
      <legend className="text-sm font-medium text-slate-800">
        {es.tickets.assets.mineTitle} <span className="font-normal text-slate-500">{es.common.optional}</span>
      </legend>
      <p className="mt-1 text-sm text-slate-500">{es.tickets.assets.mineHelp}</p>
      <div className="mt-2 space-y-2">
        {usable.map((asset) => (
          <Checkbox
            key={asset.id}
            label={`${asset.manufacturer} ${asset.model} (${asset.code})`}
            checked={selected.includes(asset.id)}
            onChange={(event) => {
              onChange(event.target.checked ? [...selected, asset.id] : selected.filter((id) => id !== asset.id));
            }}
          />
        ))}
      </div>
      {error && <p className="mt-1.5 text-sm text-red-700">{error}</p>}
    </fieldset>
  );
}

function AssigneeSelect({ groupId, error, register }: { groupId: string; error: string | undefined; register: UseFormRegisterReturn<'assigneeId'> }) {
  const assignees = useAssignees(groupId ? Number(groupId) : null, true);

  return (
    <SelectField label={es.tickets.assignee} optional error={error} {...register}>
      <option value="">{es.tickets.noAssignee}</option>
      {assignees.data?.map((person) => (
        <option key={person.id} value={person.id}>
          {person.name}
        </option>
      ))}
    </SelectField>
  );
}

interface RequesterPickerProps {
  selected: Reference | null;
  onSelect: (requester: Reference | null) => void;
  selfName: string;
  error: string | undefined;
}

/** Abrir el ticket en nombre de otra persona: búsqueda por nombre o correo. */
function RequesterPicker({ selected, onSelect, selfName, error }: RequesterPickerProps) {
  const [search, setSearch] = useState('');
  const results = useRequesters(search);

  if (selected) {
    return (
      <div>
        <p className="text-sm font-medium text-slate-800">{es.tickets.requester}</p>
        <div className="mt-1.5 flex items-center gap-3">
          <span className="text-sm text-slate-900">{selected.name}</span>
          <Button
            variant="ghost"
            onClick={() => {
              onSelect(null);
              setSearch('');
            }}
          >
            {es.tickets.change}
          </Button>
        </div>
        {error && <p className="mt-1.5 text-sm text-red-700">{error}</p>}
      </div>
    );
  }

  return (
    <div>
      <TextField
        label={es.tickets.requesterSearch}
        type="search"
        placeholder={`${es.tickets.requesterSelf} (${selfName})`}
        hint={es.tickets.requesterSearchHint}
        error={error}
        value={search}
        onChange={(event) => {
          setSearch(event.target.value);
        }}
      />
      {results.data && results.data.length > 0 && (
        <ul aria-label={es.tickets.requester} className="mt-2 divide-y divide-slate-100 rounded-md border border-slate-200 bg-white">
          {results.data.map((person) => (
            <li key={person.id}>
              <button
                type="button"
                className="w-full px-3 py-2 text-left text-sm hover:bg-slate-50 focus-visible:bg-slate-50 focus-visible:outline-none"
                onClick={() => {
                  onSelect(person);
                }}
              >
                <span className="font-medium text-slate-900">{person.name}</span>
                <span className="ml-2 text-slate-500">{person.email}</span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
