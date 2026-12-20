import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { useSearchParams } from 'react-router';
import { z } from 'zod';

import { Button } from '@/components/ui/Button';
import { TextField } from '@/components/ui/fields';
import { Alert } from '@/components/ui/layout';
import { es } from '@/i18n/es';
import { applyServerErrors, newPasswordSchema } from '@/lib/forms';

import { resetPassword } from '../api';
import { AuthLayout } from '../components/AuthLayout';
import { BackToLogin } from './ForgotPasswordPage';

const schema = z
  .object({ password: newPasswordSchema, confirmation: z.string() })
  .refine((values) => values.password === values.confirmation, {
    error: es.validation.passwordsDontMatch,
    path: ['confirmation'],
  });
type FormValues = z.infer<typeof schema>;

export function ResetPasswordPage() {
  const [params] = useSearchParams();
  const token = params.get('token') ?? '';
  const [done, setDone] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const {
    register,
    handleSubmit,
    setError: setFieldError,
    formState: { errors, isSubmitting },
  } = useForm<FormValues>({ resolver: zodResolver(schema) });

  const onSubmit = handleSubmit(async ({ password }) => {
    setError(null);
    try {
      await resetPassword(token, password);
      setDone(true);
    } catch (e) {
      setError(applyServerErrors(e, setFieldError, ['password']));
    }
  });

  if (!/^[a-f0-9]{64}$/.test(token)) {
    return (
      <AuthLayout title={es.auth.resetTitle}>
        <div className="space-y-5">
          <Alert tone="error">{es.auth.resetMissingToken}</Alert>
          <BackToLogin />
        </div>
      </AuthLayout>
    );
  }

  return (
    <AuthLayout title={es.auth.resetTitle}>
      {done ? (
        <div className="space-y-5">
          <Alert tone="success">{es.auth.resetDone}</Alert>
          <BackToLogin />
        </div>
      ) : (
        <form noValidate onSubmit={(event) => void onSubmit(event)} className="space-y-5">
          {error && <Alert tone="error">{error}</Alert>}
          <TextField
            label={es.auth.newPassword}
            type="password"
            autoComplete="new-password"
            hint={es.auth.passwordHint}
            error={errors.password?.message}
            {...register('password')}
          />
          <TextField
            label={es.auth.confirmPassword}
            type="password"
            autoComplete="new-password"
            error={errors.confirmation?.message}
            {...register('confirmation')}
          />
          <Button type="submit" className="w-full" disabled={isSubmitting}>
            {es.auth.resetSubmit}
          </Button>
        </form>
      )}
    </AuthLayout>
  );
}
