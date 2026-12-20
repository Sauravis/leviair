import { Link } from 'react-router';

import { Alert, Card, PageHeader, Spinner } from '@/components/ui/layout';
import { useAuth } from '@/features/auth/api';
import { es } from '@/i18n/es';
import { formatDateTime } from '@/lib/forms';
import { Permission } from '@/lib/permissions';

import { formatDate, useMyAssets } from '../api';
import { AssetStatusBadge } from '../components/badges';

export function MyAssetsPage() {
  const { can } = useAuth();
  const { data, isPending, isError } = useMyAssets();

  return (
    <div className="mx-auto max-w-4xl space-y-6">
      <PageHeader
        title={es.assets.mine.title}
        subtitle={es.assets.mine.subtitle}
        actions={
          can(Permission.TicketsCreate) && (
            <Link
              to="/tickets/nuevo"
              className="rounded-md bg-blue-700 px-3.5 py-2 text-sm font-medium text-white hover:bg-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
            >
              {es.assets.mine.openTicket}
            </Link>
          )
        }
      />
      {isError && <Alert tone="error">{es.common.loadError}</Alert>}
      {isPending && <Spinner label={es.common.loading} />}
      {data && data.length === 0 && (
        <Card>
          <p className="text-sm text-slate-500">{es.assets.mine.empty}</p>
        </Card>
      )}
      {data && data.length > 0 && (
        <ul className="grid gap-4 sm:grid-cols-2">
          {data.map((asset) => (
            <li key={asset.id} className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
              <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                  <p className="font-mono text-xs text-slate-500">{asset.code}</p>
                  <h2 className="font-semibold break-words text-slate-900">
                    {asset.manufacturer} {asset.model}
                  </h2>
                  <p className="text-sm text-slate-600">
                    {es.assets.types[asset.type]} · {asset.category}
                  </p>
                </div>
                <AssetStatusBadge status={asset.status} />
              </div>
              <dl className="mt-4 grid grid-cols-2 gap-3 text-sm">
                <div>
                  <dt className="text-slate-500">{es.assets.serialNumber}</dt>
                  <dd className="break-words text-slate-900">{asset.serialNumber ?? '—'}</dd>
                </div>
                <div>
                  <dt className="text-slate-500">{es.assets.location}</dt>
                  <dd className="text-slate-900">{asset.location?.name ?? '—'}</dd>
                </div>
                <div>
                  <dt className="text-slate-500">{es.assets.assignedAt}</dt>
                  <dd className="text-slate-900">{formatDateTime(asset.assignedAt) ?? '—'}</dd>
                </div>
                <div>
                  <dt className="text-slate-500">{es.assets.warrantyEnd}</dt>
                  <dd className="text-slate-900">{formatDate(asset.warrantyEnd) ?? '—'}</dd>
                </div>
              </dl>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
