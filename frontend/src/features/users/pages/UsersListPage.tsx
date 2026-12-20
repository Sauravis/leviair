import { useDeferredValue, useState } from 'react';
import { Link } from 'react-router';

import { Pagination } from '@/components/ui/Pagination';
import { StatusBadge } from '@/components/ui/StatusBadge';
import { SelectField, TextField } from '@/components/ui/fields';
import { Alert, PageHeader, Spinner } from '@/components/ui/layout';
import { useAuth } from '@/features/auth/api';
import { es } from '@/i18n/es';
import { formatDateTime } from '@/lib/forms';
import { Permission, ROLE_CODES, type RoleCode } from '@/lib/permissions';

import { useUsers, type UserFilters } from '../api';

export function UsersListPage() {
  const { can } = useAuth();
  const [filters, setFilters] = useState<UserFilters>({ search: '', role: '', active: '', page: 1 });
  const deferredFilters = useDeferredValue(filters);
  const { data, isPending, isError, refetch } = useUsers(deferredFilters);

  const update = (changes: Partial<UserFilters>) => {
    setFilters((current) => ({ ...current, page: 1, ...changes }));
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title={es.users.title}
        subtitle={es.users.subtitle}
        actions={
          can(Permission.UsersManage) && (
            <Link
              to="/usuarios/nuevo"
              className="rounded-md bg-blue-700 px-3.5 py-2 text-sm font-medium text-white hover:bg-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
            >
              {es.users.new}
            </Link>
          )
        }
      />

      <div className="grid gap-4 sm:grid-cols-3">
        <TextField
          label={es.common.search}
          type="search"
          placeholder={es.users.searchPlaceholder}
          value={filters.search}
          onChange={(event) => {
            update({ search: event.target.value });
          }}
        />
        <SelectField
          label={es.users.filterRole}
          value={filters.role}
          onChange={(event) => {
            update({ role: event.target.value as RoleCode | '' });
          }}
        >
          <option value="">{es.common.all}</option>
          {ROLE_CODES.map((code) => (
            <option key={code} value={code}>
              {es.roles[code]}
            </option>
          ))}
        </SelectField>
        <SelectField
          label={es.users.filterStatus}
          value={filters.active}
          onChange={(event) => {
            update({ active: event.target.value as UserFilters['active'] });
          }}
        >
          <option value="">{es.common.all}</option>
          <option value="true">{es.users.activeFilter}</option>
          <option value="false">{es.users.inactiveFilter}</option>
        </SelectField>
      </div>

      {isPending && <Spinner label={es.common.loading} />}
      {isError && (
        <Alert tone="error">
          {es.common.loadError}{' '}
          <button type="button" className="font-medium underline" onClick={() => void refetch()}>
            {es.common.retry}
          </button>
        </Alert>
      )}

      {data && (
        <>
          <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
            <table className="min-w-full divide-y divide-slate-200 text-sm">
              <thead className="bg-slate-50 text-left text-xs font-semibold tracking-wide text-slate-600 uppercase">
                <tr>
                  <th scope="col" className="px-4 py-3">{es.users.name}</th>
                  <th scope="col" className="px-4 py-3">{es.users.role}</th>
                  <th scope="col" className="hidden px-4 py-3 md:table-cell">{es.users.department}</th>
                  <th scope="col" className="px-4 py-3">{es.users.status}</th>
                  <th scope="col" className="hidden px-4 py-3 lg:table-cell">{es.users.lastLogin}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {data.data.map((user) => (
                  <tr key={user.id} className="hover:bg-slate-50">
                    <td className="px-4 py-3">
                      <Link to={`/usuarios/${user.id}`} className="font-medium text-blue-700 hover:underline">
                        {user.name}
                      </Link>
                      <p className="text-slate-500">{user.email}</p>
                    </td>
                    <td className="px-4 py-3 text-slate-700">{user.role.name}</td>
                    <td className="hidden px-4 py-3 text-slate-700 md:table-cell">{user.department?.name ?? '—'}</td>
                    <td className="px-4 py-3">
                      {user.isActive ? (
                        <StatusBadge tone="success">{es.users.active}</StatusBadge>
                      ) : (
                        <StatusBadge tone="neutral">{es.users.inactive}</StatusBadge>
                      )}
                    </td>
                    <td className="hidden px-4 py-3 text-slate-600 lg:table-cell">
                      {formatDateTime(user.lastLoginAt) ?? es.users.never}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
            {data.data.length === 0 && <p className="px-4 py-8 text-center text-sm text-slate-500">{es.users.empty}</p>}
          </div>

          <Pagination
            page={data.meta.page}
            totalPages={data.meta.totalPages}
            total={data.meta.total}
            onChange={(page) => {
              setFilters((current) => ({ ...current, page }));
            }}
          />
        </>
      )}
    </div>
  );
}
