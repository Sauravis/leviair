import { zodResolver } from '@hookform/resolvers/zod';
import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { Link, useLocation, useParams } from 'react-router';
import { z } from 'zod';

import { Button } from '@/components/ui/Button';
import { StatusBadge } from '@/components/ui/StatusBadge';
import { TextField } from '@/components/ui/fields';
import { Alert, Card, PageHeader, Spinner } from '@/components/ui/layout';
import { useAssets } from '@/features/assets/api';
import { AssetStatusBadge } from '@/features/assets/components/badges';
import { AuditTrailLink } from '@/features/audit/components/AuditTrailLink';
import { useAuth } from '@/features/auth/api';
import { es } from '@/i18n/es';
import { applyServerErrors, formatDateTime, newPasswordSchema } from '@/lib/forms';
import { Permission } from '@/lib/permissions';

import { useUser, usersApi, usersKeys, type User } from '../api';
import { UserForm } from '../components/UserForm';

export function UserDetailPage() {
  const id = Number(useParams().id);
  const { user: me, can } = useAuth();
  const location = useLocation();
  const queryClient = useQueryClient();
  const { data: user, isPending, isError } = useUser(id);
  const [flash, setFlash] = useState<string | null>((location.state as { flash?: string } | null)?.flash ?? null);

  if (isPending) return <Spinner label={es.common.loading} />;
  if (isError) return <Alert tone="error">{es.users.notFound}</Alert>;

  const canManage = can(Permission.UsersManage);
  const isSelf = me?.id === user.id;

  const refresh = async (updated?: User) => {
    if (updated) queryClient.setQueryData(usersKeys.detail(id), updated);
    await queryClient.invalidateQueries({ queryKey: usersKeys.all });
  };

  return (
    <div className="mx-auto max-w-3xl space-y-6">
      <Link to="/usuarios" className="text-sm font-medium text-blue-700 hover:underline">
        ← {es.common.back}
      </Link>
      <PageHeader title={user.name} subtitle={user.email} actions={<AuditTrailLink entityType="user" id={user.id} />} />
      {flash && <Alert tone="success">{flash}</Alert>}
      {isSelf && canManage && <Alert tone="info">{es.users.selfNotice}</Alert>}

      {canManage ? (
        <>
          <Card title={es.users.editTitle}>
            <UserForm
              key={user.updatedAt}
              user={user}
              isSelf={isSelf}
              submitLabel={es.common.save}
              onSubmit={async (input) => {
                const updated = await usersApi.update(user.id, input);
                await refresh(updated);
                setFlash(es.users.updated);
              }}
            />
          </Card>
          {!isSelf && <SecurityCard userId={user.id} />}
        </>
      ) : (
        <UserSummary user={user} />
      )}
      {can(Permission.AssetsView) && <UserAssets userId={user.id} />}
    </div>
  );
}

/** Equipos asignados ahora a la persona (para quien consulta el inventario). */
function UserAssets({ userId }: { userId: number }) {
  const { data, isPending, isError } = useAssets({ assigneeId: String(userId) });

  return (
    <Card title={es.assets.userSection.title}>
      {isPending && <Spinner label={es.common.loading} />}
      {isError && <Alert tone="error">{es.common.loadError}</Alert>}
      {data && data.data.length === 0 && <p className="text-sm text-slate-500">{es.assets.userSection.empty}</p>}
      {data && data.data.length > 0 && (
        <ul className="divide-y divide-slate-100">
          {data.data.map((asset) => (
            <li key={asset.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
              <span className="min-w-0">
                <Link to={`/activos/${asset.id}`} className="font-medium text-blue-700 hover:underline">
                  {asset.manufacturer} {asset.model}
                </Link>
                <span className="ml-2 font-mono text-xs text-slate-500">{asset.code}</span>
              </span>
              <AssetStatusBadge status={asset.status} />
            </li>
          ))}
        </ul>
      )}
    </Card>
  );
}

function UserSummary({ user }: { user: User }) {
  const rows: [string, React.ReactNode][] = [
    [es.users.role, user.role.name],
    [es.users.department, user.department?.name ?? es.users.noDepartment],
    [es.users.groups, user.groups.map((group) => group.name).join(', ') || es.users.noGroups],
    [es.users.phone, user.phone ?? '—'],
    [
      es.users.status,
      user.isActive ? <StatusBadge tone="success">{es.users.active}</StatusBadge> : <StatusBadge tone="neutral">{es.users.inactive}</StatusBadge>,
    ],
    [es.users.lastLogin, formatDateTime(user.lastLoginAt) ?? es.users.never],
  ];

  return (
    <Card title={es.users.detailTitle}>
      <dl className="divide-y divide-slate-100">
        {rows.map(([label, value]) => (
          <div key={label} className="grid gap-1 py-3 sm:grid-cols-3">
            <dt className="text-sm text-slate-500">{label}</dt>
            <dd className="text-sm text-slate-900 sm:col-span-2">{value}</dd>
          </div>
        ))}
      </dl>
    </Card>
  );
}

const passwordSchema = z.object({ password: newPasswordSchema });

function SecurityCard({ userId }: { userId: number }) {
  const [message, setMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);
  const [revoking, setRevoking] = useState(false);
  const {
    register,
    handleSubmit,
    reset,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<{ password: string }>({ resolver: zodResolver(passwordSchema) });

  const submit = handleSubmit(async ({ password }) => {
    setMessage(null);
    try {
      await usersApi.setPassword(userId, password);
      reset();
      setMessage({ tone: 'success', text: es.users.passwordSet });
    } catch (e) {
      const general = applyServerErrors(e, setError, ['password']);
      if (general) setMessage({ tone: 'error', text: general });
    }
  });

  const revoke = async () => {
    if (!window.confirm(es.users.revokeConfirm)) return;
    setRevoking(true);
    setMessage(null);
    try {
      await usersApi.revokeSessions(userId);
      setMessage({ tone: 'success', text: es.users.sessionsRevoked });
    } catch (e) {
      setMessage({ tone: 'error', text: e instanceof Error ? e.message : es.errors.unexpected });
    } finally {
      setRevoking(false);
    }
  };

  return (
    <Card title={es.users.security}>
      <div className="space-y-6">
        {message && <Alert tone={message.tone}>{message.text}</Alert>}
        <form noValidate onSubmit={(event) => void submit(event)} className="space-y-3">
          <TextField
            label={es.users.setPassword}
            type="password"
            autoComplete="new-password"
            hint={es.users.setPasswordHelp}
            error={errors.password?.message}
            {...register('password')}
          />
          <Button type="submit" variant="secondary" disabled={isSubmitting}>
            {es.users.setPassword}
          </Button>
        </form>
        <div className="border-t border-slate-100 pt-6">
          <p className="text-sm text-slate-600">{es.users.revokeSessionsHelp}</p>
          <Button variant="danger" className="mt-3" disabled={revoking} onClick={() => void revoke()}>
            {es.users.revokeSessions}
          </Button>
        </div>
      </div>
    </Card>
  );
}
