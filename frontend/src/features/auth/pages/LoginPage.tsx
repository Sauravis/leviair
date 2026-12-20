import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { Link, useSearchParams } from 'react-router';
import { z } from 'zod';

import { ApiError } from '@/api/client';
import { Button } from '@/components/ui/Button';
import { TextField } from '@/components/ui/fields';
import { Alert } from '@/components/ui/layout';
import { es } from '@/i18n/es';
import { emailSchema } from '@/lib/forms';

import { useLogin } from '../api';
import { AuthLayout } from '../components/AuthLayout';

const schema = z.object({
  email: emailSchema,
  password: z.string().min(1, es.validation.required),
});

type FormValues = z.infer<typeof schema>;

export function LoginPage() {
  const [params] = useSearchParams();
  const login = useLogin();
  const [error, setError] = useState<string | null>(null);

  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<FormValues>({ resolver: zodResolver(schema) });

  const onSubmit = handleSubmit(async (values) => {
    setError(null);
    try {
      // Al guardarse la sesión, GuestOnly lleva a la página pedida.
      await login.mutateAsync(values);
    } catch (e) {
      setError(e instanceof ApiError ? e.message : es.errors.unexpected);
    }
  });

  const reason = params.get('motivo');

  return (
    <AuthLayout title={es.auth.loginTitle} subtitle={es.auth.loginSubtitle}>
      <form noValidate onSubmit={(event) => void onSubmit(event)} className="space-y-5">
        {reason === 'caducada' && !error && <Alert tone="info">{es.auth.sessionExpired}</Alert>}
        {reason === 'salida' && !error && <Alert tone="success">{es.auth.loggedOut}</Alert>}
        {error && <Alert tone="error">{error}</Alert>}

        <TextField
          label={es.auth.email}
          type="email"
          autoComplete="username"
          autoFocus
          error={errors.email?.message}
          {...register('email')}
        />
        <TextField
          label={es.auth.password}
          type="password"
          autoComplete="current-password"
          error={errors.password?.message}
          {...register('password')}
        />

        <Button type="submit" className="w-full" disabled={login.isPending}>
          {login.isPending ? es.auth.submitting : es.auth.submit}
        </Button>

        <p className="text-center text-sm">
          <Link to="/recuperar-contrasena" className="font-medium text-blue-700 hover:underline">
            {es.auth.forgotLink}
          </Link>
        </p>
      </form>
    </AuthLayout>
  );
}
