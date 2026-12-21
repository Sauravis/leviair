import { useRef } from 'react';

import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/layout';
import { es } from '@/i18n/es';
import { formatDateTime } from '@/lib/forms';

import { ATTACHMENT_EXTENSIONS, attachmentProblem, ticketsApi, type Ticket } from '../api';
import { useTicketAction, type Feedback } from './useTicketAction';

function formatSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toLocaleString('es-ES', { maximumFractionDigits: 0 })} KB`;
  return `${(bytes / (1024 * 1024)).toLocaleString('es-ES', { maximumFractionDigits: 1 })} MB`;
}

export function TicketAttachments({ ticket, onFeedback }: { ticket: Ticket; onFeedback: (feedback: Feedback) => void }) {
  const input = useRef<HTMLInputElement>(null);
  const { run, busy } = useTicketAction(ticket.id, onFeedback);

  const upload = (file: File | undefined) => {
    if (!file) return;
    const problem = attachmentProblem(file);
    if (problem !== null) {
      onFeedback({ tone: 'error', text: problem === 'size' ? es.tickets.fileTooLarge : es.tickets.fileTypeNotAllowed });
      if (input.current) input.current.value = '';
      return;
    }
    void run(() => ticketsApi.upload(ticket.id, file), es.tickets.uploaded).finally(() => {
      if (input.current) input.current.value = '';
    });
  };

  return (
    <Card title={es.tickets.attachments}>
      {ticket.attachments.length === 0 ? (
        <p className="text-sm text-slate-500">{es.tickets.noAttachments}</p>
      ) : (
        <ul className="divide-y divide-slate-100">
          {ticket.attachments.map((attachment) => (
            <li key={attachment.id} className="flex flex-col gap-1 py-2 sm:flex-row sm:items-center sm:justify-between">
              <a
                href={ticketsApi.attachmentUrl(ticket.id, attachment.id)}
                download={attachment.name}
                className="min-w-0 truncate text-sm font-medium text-blue-700 hover:underline"
              >
                {attachment.name}
              </a>
              <span className="shrink-0 text-xs text-slate-500">
                {formatSize(attachment.size)} · {es.tickets.uploadedBy(attachment.uploadedBy.name)} · {formatDateTime(attachment.createdAt)}
              </span>
            </li>
          ))}
        </ul>
      )}

      {ticket.allowed.upload && (
        <div className="mt-4 flex flex-col gap-2 sm:flex-row sm:items-center">
          <input
            ref={input}
            type="file"
            accept={ATTACHMENT_EXTENSIONS.map((extension) => '.' + extension).join(',')}
            className="sr-only"
            id={`attachment-${ticket.id}`}
            aria-label={es.tickets.attach}
            onChange={(event) => {
              upload(event.target.files?.[0]);
            }}
          />
          <Button
            variant="secondary"
            disabled={busy}
            onClick={() => {
              input.current?.click();
            }}
          >
            {busy ? es.tickets.uploading : es.tickets.attach}
          </Button>
          <p className="text-xs text-slate-500">{es.tickets.attachHint}</p>
        </div>
      )}
    </Card>
  );
}
