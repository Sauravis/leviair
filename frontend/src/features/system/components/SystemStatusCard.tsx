import type { ReactNode } from 'react';

import { StatusBadge } from '@/components/ui/StatusBadge';
import { es } from '@/i18n/es';

import { useHealth } from '../api/health';

const t = es.health;

export function SystemStatusCard() {
  const { data, isPending, isError, refetch, isFetching } = useHealth();

  let apiBadge: ReactNode;
  let databaseBadge: ReactNode;

  if (isPending) {
    apiBadge = <StatusBadge tone="neutral">{t.checking}</StatusBadge>;
    databaseBadge = <StatusBadge tone="neutral">{t.checking}</StatusBadge>;
  } else if (isError) {
    apiBadge = <StatusBadge tone="danger">{t.error}</StatusBadge>;
    databaseBadge = <StatusBadge tone="neutral">—</StatusBadge>;
  } else {
    apiBadge =
      data.status === 'ok' ? (
        <StatusBadge tone="success">{t.ok}</StatusBadge>
      ) : (
        <StatusBadge tone="warning">{t.degraded}</StatusBadge>
      );
    databaseBadge =
      data.checks.database === 'ok' ? (
        <StatusBadge tone="success">{t.ok}</StatusBadge>
      ) : (
        <StatusBadge tone="danger">{t.error}</StatusBadge>
      );
  }

  return (
    <section
      aria-labelledby="system-status-title"
      className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6"
    >
      <div className="flex items-center justify-between gap-4">
        <h2 id="system-status-title" className="text-base font-semibold text-slate-900">
          {es.home.systemStatus}
        </h2>
        <button
          type="button"
          onClick={() => void refetch()}
          disabled={isFetching}
          className="rounded-md px-3 py-1.5 text-sm font-medium text-blue-700 hover:bg-blue-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 disabled:opacity-50"
        >
          {t.retry}
        </button>
      </div>

      <dl className="mt-4 divide-y divide-slate-100">
        <div className="flex items-center justify-between py-3">
          <dt className="text-sm text-slate-600">{t.api}</dt>
          <dd>{apiBadge}</dd>
        </div>
        <div className="flex items-center justify-between py-3">
          <dt className="text-sm text-slate-600">{t.database}</dt>
          <dd>{databaseBadge}</dd>
        </div>
        {data && (
          <div className="flex items-center justify-between py-3">
            <dt className="text-sm text-slate-600">{t.version}</dt>
            <dd className="font-mono text-sm text-slate-900">{data.version}</dd>
          </div>
        )}
      </dl>

      {isError && (
        <p role="alert" className="mt-3 text-sm text-red-700">
          {t.unreachable}
        </p>
      )}
    </section>
  );
}
