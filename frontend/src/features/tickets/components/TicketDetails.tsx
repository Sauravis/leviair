import type { ReactNode } from 'react';

import { Button } from '@/components/ui/Button';
import { SelectField } from '@/components/ui/fields';
import { Card } from '@/components/ui/layout';
import { useAuth } from '@/features/auth/api';
import { es } from '@/i18n/es';
import { formatDateTime } from '@/lib/forms';

import { LEVELS, TICKET_TYPES, ticketsApi, useAssignees, useTicketCatalog, type Level, type Reference, type Ticket, type TicketChanges } from '../api';
import { PriorityBadge } from './badges';
import { useTicketAction, type Feedback } from './useTicketAction';

function Row({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="py-2 sm:grid sm:grid-cols-3 sm:gap-3 lg:block xl:grid">
      <dt className="text-sm text-slate-500">{label}</dt>
      <dd className="mt-0.5 text-sm text-slate-900 sm:col-span-2 sm:mt-0 lg:mt-0.5 xl:mt-0">{children}</dd>
    </div>
  );
}

/** Añade la opción actual si no está en la lista (p. ej. una categoría ya desactivada). */
function withCurrent(options: Reference[], current: Reference | null): Reference[] {
  return current && !options.some((option) => option.id === current.id) ? [current, ...options] : options;
}

export function TicketDetails({ ticket, onFeedback }: { ticket: Ticket; onFeedback: (feedback: Feedback) => void }) {
  return (
    <Card title={es.tickets.details}>
      {ticket.allowed.classify ? <ClassificationFields ticket={ticket} onFeedback={onFeedback} /> : <ReadOnlyClassification ticket={ticket} />}
      <dl className="mt-2 divide-y divide-slate-100 border-t border-slate-100">
        <Row label={es.tickets.requester}>
          {ticket.requester.name}
          <span className="block text-slate-500">{ticket.requester.email}</span>
        </Row>
        {ticket.createdBy.id !== ticket.requester.id && <Row label={es.tickets.createdBy}>{ticket.createdBy.name}</Row>}
        <Row label={es.tickets.createdAt}>{formatDateTime(ticket.createdAt)}</Row>
        <Row label={es.tickets.updatedAt}>{formatDateTime(ticket.updatedAt)}</Row>
        {ticket.resolvedAt && <Row label={es.tickets.resolvedAt}>{formatDateTime(ticket.resolvedAt)}</Row>}
        {ticket.closedAt && <Row label={es.tickets.closedAt}>{formatDateTime(ticket.closedAt)}</Row>}
      </dl>
    </Card>
  );
}

function ReadOnlyClassification({ ticket }: { ticket: Ticket }) {
  return (
    <dl className="divide-y divide-slate-100">
      <Row label={es.tickets.type}>{es.tickets.types[ticket.type]}</Row>
      <Row label={es.tickets.category}>{ticket.category.name}</Row>
      <Row label={es.tickets.priority}>
        <PriorityBadge priority={ticket.priority} />
      </Row>
      <Row label={es.tickets.group}>{ticket.group?.name ?? es.tickets.noGroup}</Row>
      <Row label={es.tickets.assignee}>{ticket.assignee?.name ?? es.tickets.noAssignee}</Row>
    </dl>
  );
}

/**
 * Clasificación editable por el soporte. Cada cambio se guarda al momento; la API
 * valida de nuevo permisos y valores (p. ej. que el responsable sea del grupo).
 */
function ClassificationFields({ ticket, onFeedback }: { ticket: Ticket; onFeedback: (feedback: Feedback) => void }) {
  const { user } = useAuth();
  const catalog = useTicketCatalog();
  const assignees = useAssignees(ticket.group?.id ?? null, true);
  const { run, busy } = useTicketAction(ticket.id, onFeedback);

  const save = (changes: TicketChanges) => {
    void run(() => ticketsApi.update(ticket.id, changes), es.tickets.saved);
  };

  const assigneeOptions = withCurrent(assignees.data ?? [], ticket.assignee);
  const canSelfAssign = user !== null && ticket.assignee?.id !== user.id && (assignees.data ?? []).some((person) => person.id === user.id);

  return (
    <div className="space-y-4">
      <SelectField
        label={es.tickets.type}
        value={ticket.type}
        disabled={busy}
        onChange={(event) => {
          save({ type: event.target.value as Ticket['type'] });
        }}
      >
        {TICKET_TYPES.map((type) => (
          <option key={type} value={type}>
            {es.tickets.types[type]}
          </option>
        ))}
      </SelectField>

      <SelectField
        label={es.tickets.category}
        value={ticket.category.id}
        disabled={busy || !catalog.data}
        onChange={(event) => {
          save({ categoryId: Number(event.target.value) });
        }}
      >
        {withCurrent(catalog.data?.categories ?? [], ticket.category).map((category) => (
          <option key={category.id} value={category.id}>
            {category.name}
          </option>
        ))}
      </SelectField>

      <div className="grid grid-cols-2 gap-3">
        <SelectField
          label={es.tickets.impact}
          value={ticket.impact}
          disabled={busy}
          onChange={(event) => {
            save({ impact: event.target.value as Level });
          }}
        >
          {LEVELS.map((level) => (
            <option key={level} value={level}>
              {es.tickets.levels[level]}
            </option>
          ))}
        </SelectField>
        <SelectField
          label={es.tickets.urgency}
          value={ticket.urgency}
          disabled={busy}
          onChange={(event) => {
            save({ urgency: event.target.value as Level });
          }}
        >
          {LEVELS.map((level) => (
            <option key={level} value={level}>
              {es.tickets.urgencyLevels[level]}
            </option>
          ))}
        </SelectField>
      </div>
      <dl>
        <Row label={es.tickets.priority}>
          <PriorityBadge priority={ticket.priority} />
          <span className="mt-1 block text-xs text-slate-500">{es.tickets.computedPriorityHint}</span>
        </Row>
      </dl>

      {ticket.allowed.changeGroup ? (
        <SelectField
          label={es.tickets.group}
          value={ticket.group?.id ?? ''}
          disabled={busy || !catalog.data}
          onChange={(event) => {
            save({ groupId: event.target.value === '' ? null : Number(event.target.value) });
          }}
        >
          <option value="">{es.tickets.noGroup}</option>
          {withCurrent(catalog.data?.groups ?? [], ticket.group).map((group) => (
            <option key={group.id} value={group.id}>
              {group.name}
            </option>
          ))}
        </SelectField>
      ) : (
        <dl>
          <Row label={es.tickets.group}>{ticket.group?.name ?? es.tickets.noGroup}</Row>
        </dl>
      )}

      <div>
        <SelectField
          label={es.tickets.assignee}
          value={ticket.assignee?.id ?? ''}
          disabled={busy || assignees.isPending}
          onChange={(event) => {
            save({ assigneeId: event.target.value === '' ? null : Number(event.target.value) });
          }}
        >
          <option value="">{es.tickets.noAssignee}</option>
          {assigneeOptions.map((person) => (
            <option key={person.id} value={person.id}>
              {person.name}
            </option>
          ))}
        </SelectField>
        {canSelfAssign && (
          <Button
            variant="ghost"
            className="mt-1 -ml-3"
            disabled={busy}
            onClick={() => {
              save({ assigneeId: user.id });
            }}
          >
            {es.tickets.assignToMe}
          </Button>
        )}
      </div>
    </div>
  );
}
