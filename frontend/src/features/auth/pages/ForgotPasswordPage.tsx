import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { Link } from 'react-router';
import { z } from 'zod';

import { ApiError } from '@/api/client';
import { Button } from '@/components/ui/Button';
import { TextField } from '@/components/ui/fields';
import { Alert } from '@/components/ui/layout';
import { es } from '@/i18n/es';
import { emailSchema } from '@/lib/forms';

import { requestPasswordReset } from '../api';
import { AuthLayout } from '../components/AuthLayout';

const schema = z.object({ email: emailSchema });
type FormValues = z.infer<typeof schema>;

export function ForgotPasswordPage() {
  const [sent, setSent] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
  } = useForm<FormValues>({ resolver: zodResolver(schema) });

  const onSubmit = handleSubmit(async ({ email }) => {
    setError(null);
    try {
      await requestPasswordReset(email);
      setSent(true);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : es.errors.unexpected);
    }
  });

  return (
    <AuthLayout title={es.auth.forgotTitle} subtitle={sent ? undefined : es.auth.forgotIntro}>
      {sent ? (
        <div className="space-y-5">
          <Alert tone="success">{es.auth.forgotSent}</Alert>
          <BackToLogin />
        </div>
      ) : (
        <form noValidate onSubmit={(event) => void onSubmit(event)} className="space-y-5">
          {error && <Alert tone="error">{error}</Alert>}
          <TextField label={es.auth.email} type="email" autoComplete="email" error={errors.email?.message} {...register('email')} />
          <Button type="submit" className="w-full" disabled={isSubmitting}>
            {es.auth.forgotSubmit}
          </Button>
          <BackToLogin />
        </form>
      )}
    </AuthLayout>
  );
}

export function BackToLogin() {
  return (
    <p className="text-center text-sm">
      <Link to="/login" className="font-medium text-blue-700 hover:underline">
        {es.auth.backToLogin}
      </Link>
    </p>
  );
}
