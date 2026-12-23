import type { ReactNode } from 'react';

import { es } from '@/i18n/es';
import { useDocumentTitle } from '@/lib/useDocumentTitle';

/** Marco de las páginas públicas (login y recuperación de contraseña). */
export function AuthLayout({ title, subtitle, children }: { title: string; subtitle?: string | undefined; children: ReactNode }) {
  useDocumentTitle(title);
  return (
    <main className="grid min-h-dvh place-items-center px-4 py-10">
      <div className="w-full max-w-sm">
        <div className="mb-8 flex flex-col items-center text-center">
          <img src="/favicon.svg" alt="" className="size-12" />
          <p className="mt-3 text-xl font-bold tracking-tight text-slate-900">{es.app.name}</p>
          <p className="text-sm text-slate-500">{es.app.tagline}</p>
        </div>
        <div className="rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
          <h1 className="text-lg font-semibold text-slate-900">{title}</h1>
          {subtitle && <p className="mt-1 text-sm text-slate-600">{subtitle}</p>}
          <div className="mt-6">{children}</div>
        </div>
      </div>
    </main>
  );
}
