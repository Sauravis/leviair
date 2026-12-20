import { useState } from 'react';
import { Link } from 'react-router';

import { Button } from '@/components/ui/Button';
import { Checkbox } from '@/components/ui/fields';
import { Alert, Card, PageHeader, Spinner } from '@/components/ui/layout';
import { Pagination } from '@/components/ui/Pagination';
import { es } from '@/i18n/es';
import { formatDateTime } from '@/lib/forms';

import { useMarkNotificationsRead, useNotifications, type Notification } from '../api';

export function NotificationsPage() {
  const [unreadOnly, setUnreadOnly] = useState(false);
  const [page, setPage] = useState(1);
  const { data, isPending, isError } = useNotifications(unreadOnly, page);
  const markRead = useMarkNotificationsRead();
  const unread = data?.meta.unread ?? 0;

  return (
    <div className="mx-auto max-w-3xl space-y-6">
      <PageHeader
        title={es.notifications.title}
        subtitle={es.notifications.subtitle}
        actions={
          <Button
            variant="secondary"
            disabled={unread === 0 || markRead.isPending}
            onClick={() => {
              markRead.mutate('all');
            }}
          >
            {es.notifications.markAllRead}
          </Button>
        }
      />

      <Checkbox
        label={es.notifications.unreadOnly}
        checked={unreadOnly}
        onChange={(event) => {
          setUnreadOnly(event.target.checked);
          setPage(1);
        }}
      />

      {isPending && <Spinner label={es.common.loading} />}
      {isError && <Alert tone="error">{es.common.loadError}</Alert>}
      {markRead.isError && <Alert tone="error">{es.errors.unexpected}</Alert>}

      {data && (
        <>
          <Card>
            {data.data.length === 0 ? (
              <p className="text-sm text-slate-500">{unreadOnly ? es.notifications.emptyUnread : es.notifications.empty}</p>
            ) : (
              <ul className="-my-2 divide-y divide-slate-100">
                {data.data.map((notification) => (
                  <NotificationItem
                    key={notification.id}
                    notification={notification}
                    busy={markRead.isPending}
                    onRead={() => {
                      markRead.mutate(notification.id);
                    }}
                  />
                ))}
              </ul>
            )}
          </Card>
          <Pagination page={data.meta.page} totalPages={data.meta.totalPages} total={data.meta.total} onChange={setPage} />
        </>
      )}
    </div>
  );
}

function NotificationItem({ notification, busy, onRead }: { notification: Notification; busy: boolean; onRead: () => void }) {
  const isUnread = notification.readAt === null;

  return (
    <li className="flex flex-col gap-2 py-3 sm:flex-row sm:items-start sm:justify-between">
      <div className="min-w-0">
        <p className={`text-sm break-words ${isUnread ? 'font-semibold text-slate-900' : 'text-slate-700'}`}>
          {isUnread && (
            <>
              <span aria-hidden="true" className="mr-2 inline-block size-2 rounded-full bg-blue-600 align-middle" />
              <span className="sr-only">{es.notifications.unread}: </span>
            </>
          )}
          {notification.title}
        </p>
        {notification.body && <p className="mt-0.5 text-sm break-words text-slate-600">{notification.body}</p>}
        <p className="mt-1 text-xs text-slate-500">
          <time dateTime={notification.createdAt}>{formatDateTime(notification.createdAt)}</time>
          {notification.ticketId !== null && (
            <>
              {' · '}
              <Link to={`/tickets/${notification.ticketId}`} onClick={isUnread ? onRead : undefined} className="font-medium text-blue-700 hover:underline">
                {es.notifications.openTicket}
              </Link>
            </>
          )}
        </p>
      </div>
      {isUnread && (
        <Button variant="ghost" className="-my-1 self-start" disabled={busy} onClick={onRead}>
          {es.notifications.markRead}
        </Button>
      )}
    </li>
  );
}
