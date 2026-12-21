import { useState } from 'react';
import { Link, useLocation, useParams } from 'react-router';

import { ApiError } from '@/api/client';
import { Button } from '@/components/ui/Button';
import { TextareaField, TextField } from '@/components/ui/fields';
import { Alert, Card, Spinner, StatusMessage } from '@/components/ui/layout';
import { AuditTrailLink } from '@/features/audit/components/AuditTrailLink';
import { es } from '@/i18n/es';
import { useDocumentTitle } from '@/lib/useDocumentTitle';

import { ticketsApi, useTicket, type Ticket } from '../api';
import { PriorityBadge, TicketStatusBadge } from '../components/badges';
import { TicketActivity } from '../components/TicketActivity';
import { TicketAssets } from '../components/TicketAssets';
import { TicketAttachments } from '../components/TicketAttachments';
import { TicketDetails } from '../components/TicketDetails';
import { TicketSlaPanel } from '../components/TicketSlaPanel';
import { TicketStatusActions } from '../components/TicketStatusActions';
import { useTicketAction, type Feedback } from '../components/useTicketAction';

export function TicketDetailPage() {
  const id = Number(useParams().id);
  const location = useLocation();
  const flash = (location.state as { flash?: string } | null)?.flash ?? null;
  const [feedback, setFeedback] = useState<Feedback>(flash ? { tone: 'success', text: flash } : null);
  const { data: ticket, isPending, error } = useTicket(id);
  useDocumentTitle(ticket ? `${ticket.code} · ${ticket.title}` : error ? es.tickets.notFoundTitle : null);

  const back = (
    <Link to="/tickets" className="text-sm font-medium text-blue-700 hover:underline">
      ← {es.common.back}
    </Link>
  );

  if (isPending) return <Spinner label={es.common.loading} />;
  if (error) {
    if (error instanceof ApiError && error.status === 404) {
      return (
        <StatusMessage
          code="404"
          title={es.tickets.notFoundTitle}
          description={es.tickets.notFoundDescription}
          action={{ to: '/tickets', label: es.tickets.backToList }}
        />
      );
    }
    return (
      <div className="space-y-4">
        {back}
        <Alert tone="error">{es.common.loadError}</Alert>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      {back}
      <header className="space-y-2">
        <p className="font-mono text-sm text-slate-500">{ticket.code}</p>
        <h1 className="text-2xl font-semibold tracking-tight break-words text-slate-900">{ticket.title}</h1>
        <div className="flex flex-wrap gap-2">
          <TicketStatusBadge status={ticket.status} />
          <PriorityBadge priority={ticket.priority} />
          <span className="text-sm text-slate-600">
            {es.tickets.types[ticket.type]} · {ticket.category.name}
          </span>
          <AuditTrailLink entityType="ticket" id={ticket.id} />
        </div>
      </header>

      {feedback && <Alert tone={feedback.tone}>{feedback.text}</Alert>}

      {/* En móvil las acciones van justo bajo la cabecera; en escritorio, arriba de la columna lateral. */}
      <div className="grid gap-6 lg:grid-cols-3 lg:grid-rows-[auto_1fr] lg:items-start">
        <div className="lg:col-start-3 lg:row-start-1">
          <TicketStatusActions ticket={ticket} onFeedback={setFeedback} />
        </div>
        <div className="space-y-6 lg:col-span-2 lg:col-start-1 lg:row-span-2 lg:row-start-1">
          <TicketContent ticket={ticket} onFeedback={setFeedback} />
          <TicketAttachments ticket={ticket} onFeedback={setFeedback} />
          <TicketActivity ticket={ticket} onFeedback={setFeedback} />
        </div>
        <aside className="space-y-6 lg:col-start-3 lg:row-start-2">
          {ticket.sla && <TicketSlaPanel sla={ticket.sla} />}
          <TicketDetails ticket={ticket} onFeedback={setFeedback} />
          {(ticket.assets.length > 0 || ticket.allowed.linkAssets) && <TicketAssets ticket={ticket} onFeedback={setFeedback} />}
        </aside>
      </div>
    </div>
  );
}

function TicketContent({ ticket, onFeedback }: { ticket: Ticket; onFeedback: (feedback: Feedback) => void }) {
  const [editing, setEditing] = useState(false);
  const [title, setTitle] = useState(ticket.title);
  const [description, setDescription] = useState(ticket.description);
  const { run, busy } = useTicketAction(ticket.id, onFeedback);

  if (editing) {
    return (
      <Card title={es.tickets.editContent}>
        <form
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            void run(() => ticketsApi.update(ticket.id, { title: title.trim(), description: description.trim() }), es.tickets.contentUpdated).then(
              (ok) => {
                if (ok) setEditing(false);
              },
            );
          }}
        >
          <TextField
            label={es.tickets.titleField}
            maxLength={200}
            value={title}
            onChange={(event) => {
              setTitle(event.target.value);
            }}
          />
          <TextareaField
            label={es.tickets.description}
            rows={6}
            maxLength={10000}
            value={description}
            onChange={(event) => {
              setDescription(event.target.value);
            }}
          />
          <div className="flex gap-2">
            <Button type="submit" disabled={busy || title.trim() === '' || description.trim() === ''}>
              {es.common.save}
            </Button>
            <Button
              variant="secondary"
              onClick={() => {
                setEditing(false);
              }}
            >
              {es.common.cancel}
            </Button>
          </div>
        </form>
      </Card>
    );
  }

  return (
    <Card>
      <div className="flex items-start justify-between gap-4">
        <h2 className="text-base font-semibold text-slate-900">{es.tickets.description}</h2>
        {ticket.allowed.edit && (
          <Button
            variant="ghost"
            className="-my-2"
            onClick={() => {
              setTitle(ticket.title);
              setDescription(ticket.description);
              setEditing(true);
            }}
          >
            {es.tickets.editContent}
          </Button>
        )}
      </div>
      <p className="mt-3 text-sm whitespace-pre-line text-slate-800">{ticket.description}</p>
    </Card>
  );
}
