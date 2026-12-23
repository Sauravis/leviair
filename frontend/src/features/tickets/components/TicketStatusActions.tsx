import { useState } from 'react';

import { Button } from '@/components/ui/Button';
import { TextareaField } from '@/components/ui/fields';
import { Card } from '@/components/ui/layout';
import { useAuth } from '@/features/auth/api';
import { es } from '@/i18n/es';

import { ticketsApi, type Ticket, type TicketStatus } from '../api';
import { useSelfAssign } from './useSelfAssign';
import { useTicketAction, type Feedback } from './useTicketAction';

/** Estados a los que se llega explicando el motivo (el backend exige el comentario). */
const NEEDS_COMMENT: TicketStatus[] = ['resolved', 'reopened'];

export function TicketStatusActions({ ticket, onFeedback }: { ticket: Ticket; onFeedback: (feedback: Feedback) => void }) {
  const { user } = useAuth();
  const { run, busy } = useTicketAction(ticket.id, onFeedback);
  const [target, setTarget] = useState<TicketStatus | null>(null);
  const [comment, setComment] = useState('');
  const { canSelfAssign, userId } = useSelfAssign(ticket);

  const apply = (status: TicketStatus, text?: string) => {
    void run(() => ticketsApi.changeStatus(ticket.id, status, text), es.tickets.statusChanged).then((ok) => {
      if (ok) {
        setTarget(null);
        setComment('');
      }
    });
  };

  const isRequester = user?.id === ticket.requester.id;

  return (
    <Card title={es.tickets.actions}>
      {ticket.status === 'closed' && <p className="text-sm text-slate-600">{es.tickets.closedNotice}</p>}
      {ticket.status === 'resolved' && isRequester && <p className="mb-3 text-sm text-slate-700">{es.tickets.resolvedNotice}</p>}

      {ticket.allowed.statuses.length === 0 && !canSelfAssign && ticket.status !== 'closed' && (
        <p className="text-sm text-slate-600">{es.tickets.noActions}</p>
      )}

      {target ? (
        <form
          className="space-y-3"
          onSubmit={(event) => {
            event.preventDefault();
            apply(target, comment.trim());
          }}
        >
          <TextareaField
            label={es.tickets.statusCommentLabel[target as 'resolved' | 'reopened']}
            rows={3}
            maxLength={5000}
            autoFocus
            value={comment}
            onChange={(event) => {
              setComment(event.target.value);
            }}
          />
          <div className="flex gap-2">
            <Button type="submit" disabled={busy || comment.trim() === ''}>
              {es.tickets.statusActions[target]}
            </Button>
            <Button
              variant="secondary"
              onClick={() => {
                setTarget(null);
              }}
            >
              {es.common.cancel}
            </Button>
          </div>
        </form>
      ) : (
        <div className="flex flex-wrap gap-2">
          {canSelfAssign && userId !== null && (
            <Button
              variant={ticket.allowed.statuses.length === 0 ? 'primary' : 'secondary'}
              disabled={busy}
              onClick={() => {
                void run(() => ticketsApi.update(ticket.id, { assigneeId: userId }), es.tickets.assignedToMe);
              }}
            >
              {es.tickets.assignToMe}
            </Button>
          )}
          {ticket.allowed.statuses.map((status) => (
            <Button
              key={status}
              variant={status === 'resolved' || status === 'closed' ? 'primary' : 'secondary'}
              disabled={busy}
              onClick={() => {
                if (NEEDS_COMMENT.includes(status)) setTarget(status);
                else apply(status);
              }}
            >
              {es.tickets.statusActions[status]}
            </Button>
          ))}
        </div>
      )}
    </Card>
  );
}
