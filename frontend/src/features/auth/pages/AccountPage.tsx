import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { z } from 'zod';

import { Button } from '@/components/ui/Button';
import { TextField } from '@/components/ui/fields';
import { Alert, Card, PageHeader } from '@/components/ui/layout';
import { es } from '@/i18n/es';
import { applyServerErrors, newPasswordSchema } from '@/lib/forms';

import { changePassword, useAuth } from '../api';

const schema = z
  .object({
    currentPassword: z.string().min(1, es.validation.required),
    newPassword: newPasswordSchema,
    confirmation: z.string(),
  })
  .refine((values) => values.newPassword === values.confirmation, {
    error: es.validation.passwordsDontMatch,
    path: ['confirmation'],
  });
type FormValues = z.infer<typeof schema>;

export function AccountPage() {
  const { user } = useAuth();
  const [message, setMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);
  const {
    register,
    handleSubmit,
    reset,
    setError,
    formState: { errors, isSubmitting },
  } = useForm<FormValues>({ resolver: zodResolver(schema) });

  const onSubmit = handleSubmit(async ({ currentPassword, newPassword }) => {
    setMessage(null);
    try {
      await changePassword({ currentPassword, newPassword });
      reset();
      setMessage({ tone: 'success', text: es.account.passwordChanged });
    } catch (e) {
      const general = applyServerErrors(e, setError, ['currentPassword', 'newPassword']);
      if (general) setMessage({ tone: 'error', text: general });
    }
  });

  if (!user) return null;

  return (
    <div className="mx-auto max-w-2xl space-y-6">
      <PageHeader title={es.account.title} />

      <Card title={es.account.profile}>
        <dl className="grid gap-4 sm:grid-cols-3">
          <div>
            <dt className="text-sm text-slate-500">{es.account.name}</dt>
            <dd className="mt-1 text-sm font-medium text-slate-900">{user.name}</dd>
          </div>
          <div>
            <dt className="text-sm text-slate-500">{es.account.email}</dt>
            <dd className="mt-1 text-sm font-medium break-all text-slate-900">{user.email}</dd>
          </div>
          <div>
            <dt className="text-sm text-slate-500">{es.account.role}</dt>
            <dd className="mt-1 text-sm font-medium text-slate-900">{user.role.name}</dd>
          </div>
        </dl>
      </Card>

      <Card title={es.account.changePassword} description={es.account.changePasswordHelp}>
        <form noValidate onSubmit={(event) => void onSubmit(event)} className="space-y-5">
          {message && <Alert tone={message.tone}>{message.text}</Alert>}
          <TextField
            label={es.auth.currentPassword}
            type="password"
            autoComplete="current-password"
            error={errors.currentPassword?.message}
            {...register('currentPassword')}
          />
          <TextField
            label={es.auth.newPassword}
            type="password"
            autoComplete="new-password"
            hint={es.auth.passwordHint}
            error={errors.newPassword?.message}
            {...register('newPassword')}
          />
          <TextField
            label={es.auth.confirmPassword}
            type="password"
            autoComplete="new-password"
            error={errors.confirmation?.message}
            {...register('confirmation')}
          />
          <Button type="submit" disabled={isSubmitting}>
            {isSubmitting ? es.common.saving : es.account.changePassword}
          </Button>
        </form>
      </Card>
    </div>
  );
}
