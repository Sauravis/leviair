import { useState } from 'react';

import { Button } from '@/components/ui/Button';
import { Checkbox, TextareaField } from '@/components/ui/fields';
import { es } from '@/i18n/es';
import { formatDateTime } from '@/lib/forms';

import { ticketsApi, type ActivityEntry, type Ticket } from '../api';
import { useTicketAction, type Feedback } from './useTicketAction';

const STATUS_LABELS: Partial<Record<string, string>> = es.tickets.statuses;
const TYPE_LABELS: Partial<Record<string, string>> = es.tickets.types;

/** Traduce los valores guardados en el historial (códigos de estado, tipo y prioridad). */
function displayValue(field: string, value: string | null): string {
  if (value === null || value === '') return '—';
  if (field === 'status' || field === 'created') return STATUS_LABELS[value] ?? value;
  if (field === 'type') return TYPE_LABELS[value] ?? value;
  if (field === 'priority') return es.tickets.priorities[value] ?? value;
  if (field === 'impact') return es.tickets.levels[value] ?? value;
  if (field === 'urgency') return es.tickets.urgencyLevels[value] ?? value;
  return value;
}

function ChangeText({ entry }: { entry: Extract<ActivityEntry, { kind: 'change' }> }) {
  const verb = es.tickets.history[entry.field] ?? entry.field;
  const author = entry.author?.name ?? es.tickets.system;

  if (entry.field === 'created' || entry.field === 'description') {
    return (
      <>
        <strong className="font-medium text-slate-900">{author}</strong> {verb}
      </>
    );
  }
  if (entry.field === 'asset') {
    return (
      <>
        <strong className="font-medium text-slate-900">{author}</strong> {es.tickets.assets.linkedValue(entry.oldValue, entry.newValue)}
      </>
    );
  }
  if (entry.field === 'attachment') {
    return (
      <>
        <strong className="font-medium text-slate-900">{author}</strong> {verb}: {entry.newValue}
      </>
    );
  }
  return (
    <>
      <strong className="font-medium text-slate-900">{author}</strong> {verb}: {displayValue(entry.field, entry.oldValue)} →{' '}
      <span className="font-medium text-slate-900">{displayValue(entry.field, entry.newValue)}</span>
    </>
  );
}

function Entry({ entry }: { entry: ActivityEntry }) {
  if (entry.kind === 'change') {
    return (
      <li className="flex gap-3 text-sm text-slate-600">
        <span aria-hidden="true" className="mt-1.5 size-2 shrink-0 rounded-full bg-slate-300" />
        <p>
          <ChangeText entry={entry} /> <span className="whitespace-nowrap text-slate-500">· {formatDateTime(entry.createdAt)}</span>
        </p>
      </li>
    );
  }

  return (
    <li>
      <article
        className={`rounded-lg border p-4 ${entry.internal ? 'border-amber-200 bg-amber-50' : 'border-slate-200 bg-white'}`}
        aria-label={entry.internal ? es.tickets.internalBadge : es.tickets.comment}
      >
        <header className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
          <span className="font-medium text-slate-900">{entry.author?.name ?? es.tickets.system}</span>
          <span className="text-slate-500">{formatDateTime(entry.createdAt)}</span>
          {entry.internal && (
            <span className="rounded bg-amber-200/70 px-1.5 py-0.5 text-xs font-medium text-amber-900">{es.tickets.internalBadge}</span>
          )}
        </header>
        <p className="mt-2 text-sm whitespace-pre-line text-slate-800">{entry.body}</p>
      </article>
    </li>
  );
}

export function TicketActivity({ ticket, onFeedback }: { ticket: Ticket; onFeedback: (feedback: Feedback) => void }) {
  return (
    <section aria-labelledby="activity-title" className="space-y-4">
      <h2 id="activity-title" className="text-base font-semibold text-slate-900">
        {es.tickets.activity}
      </h2>
      {ticket.activity.length === 0 ? (
        <p className="text-sm text-slate-500">{es.tickets.noActivity}</p>
      ) : (
        <ol className="space-y-3">
          {ticket.activity.map((entry) => (
            <Entry key={`${entry.kind}-${entry.id}`} entry={entry} />
          ))}
        </ol>
      )}
      {ticket.allowed.comment ? <CommentForm ticket={ticket} onFeedback={onFeedback} /> : null}
    </section>
  );
}

function CommentForm({ ticket, onFeedback }: { ticket: Ticket; onFeedback: (feedback: Feedback) => void }) {
  const [body, setBody] = useState('');
  const [internal, setInternal] = useState(false);
  const { run, busy } = useTicketAction(ticket.id, onFeedback);

  return (
    <form
      className="space-y-3 rounded-lg border border-slate-200 bg-white p-4"
      onSubmit={(event) => {
        event.preventDefault();
        void run(() => ticketsApi.comment(ticket.id, body.trim(), internal), es.tickets.commentAdded).then((ok) => {
          if (ok) {
            setBody('');
            setInternal(false);
          }
        });
      }}
    >
      <TextareaField
        label={es.tickets.comment}
        placeholder={es.tickets.commentPlaceholder}
        rows={3}
        maxLength={5000}
        value={body}
        onChange={(event) => {
          setBody(event.target.value);
        }}
      />
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        {ticket.allowed.internalNotes ? (
          <Checkbox
            label={es.tickets.internalNote}
            checked={internal}
            onChange={(event) => {
              setInternal(event.target.checked);
            }}
          />
        ) : (
          <span />
        )}
        <Button type="submit" disabled={busy || body.trim() === ''}>
          {busy ? es.tickets.sending : es.tickets.send}
        </Button>
      </div>
    </form>
  );
}
