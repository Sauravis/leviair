import { Link } from 'react-router';

import { es } from '@/i18n/es';

import { useUnreadNotifications } from '../api';

/** Acceso a las notificaciones con el número de avisos sin leer. */
export function NotificationBell({ onNavigate }: { onNavigate?: () => void }) {
  const { data: unread = 0 } = useUnreadNotifications();

  return (
    <Link
      to="/notificaciones"
      onClick={onNavigate}
      aria-label={es.notifications.bell(unread)}
      className="relative inline-flex rounded-md p-2 text-slate-700 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-blue-600"
    >
      <svg aria-hidden="true" viewBox="0 0 24 24" className="size-6" fill="none" stroke="currentColor" strokeWidth="1.8">
        <path
          strokeLinecap="round"
          strokeLinejoin="round"
          d="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 0 0-4-5.7V5a2 2 0 1 0-4 0v.3A6 6 0 0 0 6 11v3.2a2 2 0 0 1-.6 1.4L4 17h5m6 0a3 3 0 1 1-6 0m6 0H9"
        />
      </svg>
      {unread > 0 && (
        <span
          aria-hidden="true"
          className="absolute -top-0.5 -right-0.5 min-w-5 rounded-full bg-red-600 px-1 text-center text-xs leading-5 font-semibold text-white"
        >
          {unread > 99 ? '99+' : unread}
        </span>
      )}
    </Link>
  );
}
