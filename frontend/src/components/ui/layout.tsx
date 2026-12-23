import type { ReactNode } from 'react';
import { Link } from 'react-router';

import { useDocumentTitle } from '@/lib/useDocumentTitle';

type AlertTone = 'error' | 'success' | 'info';

const alertTones: Record<AlertTone, string> = {
  error: 'bg-red-50 text-red-800 ring-red-200',
  success: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
  info: 'bg-blue-50 text-blue-800 ring-blue-200',
};

export function Alert({ tone, children }: { tone: AlertTone; children: ReactNode }) {
  return (
    <div role={tone === 'error' ? 'alert' : 'status'} className={`rounded-md px-4 py-3 text-sm ring-1 ring-inset ${alertTones[tone]}`}>
      {children}
    </div>
  );
}

interface PageHeaderProps {
  title: string;
  subtitle?: string;
  actions?: ReactNode;
}

export function PageHeader({ title, subtitle, actions }: PageHeaderProps) {
  useDocumentTitle(title);
  return (
    <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <h1 className="text-2xl font-semibold tracking-tight text-slate-900">{title}</h1>
        {subtitle && <p className="mt-1 text-sm text-slate-600">{subtitle}</p>}
      </div>
      {actions && <div className="flex shrink-0 gap-2">{actions}</div>}
    </div>
  );
}

export function Card({ title, children, description }: { title?: string | undefined; description?: string | undefined; children: ReactNode }) {
  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
      {title && <h2 className="text-base font-semibold text-slate-900">{title}</h2>}
      {description && <p className="mt-1 text-sm text-slate-600">{description}</p>}
      <div className={title || description ? 'mt-4' : ''}>{children}</div>
    </section>
  );
}

export function Spinner({ label }: { label: string }) {
  return (
    <div role="status" className="flex items-center gap-2 text-sm text-slate-600">
      <span aria-hidden="true" className="size-4 animate-spin rounded-full border-2 border-slate-300 border-t-blue-700" />
      {label}
    </div>
  );
}

interface StatusMessageProps {
  /** Código breve sobre el título, p. ej. 403 o 404. */
  code: string;
  tone?: 'info' | 'error';
  title: string;
  description: string;
  action: { to: string; label: string };
}

/** Página de estado centrada (acceso denegado, no encontrado), con un único enlace para seguir. */
export function StatusMessage({ code, tone = 'info', title, description, action }: StatusMessageProps) {
  useDocumentTitle(title);
  return (
    <div className="mx-auto max-w-md py-16 text-center">
      <p className={`text-sm font-semibold ${tone === 'error' ? 'text-red-700' : 'text-blue-700'}`}>{code}</p>
      <h1 className="mt-2 text-2xl font-semibold text-slate-900">{title}</h1>
      <p className="mt-2 text-slate-600">{description}</p>
      <Link
        to={action.to}
        className="mt-6 inline-block rounded-md bg-blue-700 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
      >
        {action.label}
      </Link>
    </div>
  );
}
