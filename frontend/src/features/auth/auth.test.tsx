import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';

import { renderApp } from '@/test/render';
import { CSRF_TOKEN, mockSession, server, sessionUser } from '@/test/server';

describe('Inicio de sesión', () => {
  it('lleva al login a quien entra sin sesión, recordando la página pedida', async () => {
    const { router } = renderApp('/usuarios?page=2');

    expect(await screen.findByRole('heading', { name: 'Inicia sesión' })).toBeInTheDocument();
    expect(router.state.location.pathname).toBe('/login');
    expect(new URLSearchParams(router.state.location.search).get('redirect')).toBe('/usuarios?page=2');
  });

  it('entra con credenciales correctas y vuelve a la página pedida', async () => {
    const admin = sessionUser('admin');
    let sent: unknown = null;
    server.use(
      http.post('/api/v1/auth/login', async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({ data: { user: admin, csrfToken: CSRF_TOKEN } });
      }),
      http.get('/api/v1/departments', () => HttpResponse.json({ data: [] })),
    );
    const user = userEvent.setup();
    const { router } = renderApp('/login?redirect=%2Fdepartamentos');

    await user.type(await screen.findByLabelText('Correo electrónico'), 'Admin@Leviair.local');
    await user.type(screen.getByLabelText('Contraseña'), 'Contrasena.Segura.2026');
    await user.click(screen.getByRole('button', { name: 'Entrar' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Departamentos' })).toBeInTheDocument();
    expect(router.state.location.pathname).toBe('/departamentos');
    expect(sent).toEqual({ email: 'Admin@Leviair.local', password: 'Contrasena.Segura.2026' });
  });

  it('no sigue redirecciones a otros sitios', async () => {
    server.use(
      http.post('/api/v1/auth/login', () => HttpResponse.json({ data: { user: sessionUser('user'), csrfToken: CSRF_TOKEN } })),
    );
    const user = userEvent.setup();
    const { router } = renderApp('/login?redirect=%2F%2Fevil.example');

    await user.type(await screen.findByLabelText('Correo electrónico'), 'usuario@leviair.local');
    await user.type(screen.getByLabelText('Contraseña'), 'Contrasena.Segura.2026');
    await user.click(screen.getByRole('button', { name: 'Entrar' }));

    expect(await screen.findByRole('heading', { level: 1, name: 'Hola, Persona Usuario' })).toBeInTheDocument();
    expect(router.state.location.pathname).toBe('/');
  });

  it('muestra el error de la API si las credenciales no son válidas', async () => {
    server.use(
      http.post('/api/v1/auth/login', () =>
        HttpResponse.json(
          { error: { code: 'invalid_credentials', message: 'El correo o la contraseña no son correctos.' } },
          { status: 401 },
        ),
      ),
    );
    const user = userEvent.setup();
    renderApp('/login');

    await user.type(await screen.findByLabelText('Correo electrónico'), 'admin@leviair.local');
    await user.type(screen.getByLabelText('Contraseña'), 'incorrecta');
    await user.click(screen.getByRole('button', { name: 'Entrar' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('El correo o la contraseña no son correctos.');
  });

  it('valida el formulario antes de enviarlo', async () => {
    const user = userEvent.setup();
    renderApp('/login');

    await user.click(await screen.findByRole('button', { name: 'Entrar' }));

    expect(await screen.findAllByText('Este campo es obligatorio.')).toHaveLength(2);
    expect(screen.getByLabelText('Correo electrónico')).toHaveAttribute('aria-invalid', 'true');
  });

  it('envía al inicio a quien ya tiene sesión y abre el login', async () => {
    mockSession('user');
    const { router } = renderApp('/login');

    expect(await screen.findByRole('heading', { level: 1, name: 'Hola, Persona Usuario' })).toBeInTheDocument();
    expect(router.state.location.pathname).toBe('/');
  });
});

describe('Sesión y permisos', () => {
  it('muestra «Acceso denegado» en secciones sin permiso', async () => {
    mockSession('technician');
    renderApp('/usuarios');

    expect(await screen.findByRole('heading', { name: 'Acceso denegado' })).toBeInTheDocument();
  });

  it('un supervisor puede ver usuarios pero no crear', async () => {
    mockSession('supervisor');
    renderApp('/usuarios/nuevo');

    expect(await screen.findByRole('heading', { name: 'Acceso denegado' })).toBeInTheDocument();
  });

  it('vuelve al login explicando que la sesión ha caducado', async () => {
    mockSession('admin');
    server.use(
      http.get('/api/v1/users', () =>
        HttpResponse.json({ error: { code: 'session_expired', message: 'Tu sesión ha caducado.' } }, { status: 401 }),
      ),
    );
    const { router } = renderApp('/usuarios');

    expect(await screen.findByText('Tu sesión ha caducado. Vuelve a iniciar sesión.')).toBeInTheDocument();
    expect(router.state.location.pathname).toBe('/login');
    expect(new URLSearchParams(router.state.location.search).get('redirect')).toBe('/usuarios');
  });
});

describe('Recuperación de contraseña', () => {
  it('muestra siempre el mismo mensaje tras pedir el enlace', async () => {
    let sent: unknown = null;
    server.use(
      http.post('/api/v1/auth/password/forgot', async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({ data: { message: 'ok' } }, { status: 202 });
      }),
    );
    const user = userEvent.setup();
    renderApp('/recuperar-contrasena');

    await user.type(await screen.findByLabelText('Correo electrónico'), 'nadie@leviair.local');
    await user.click(screen.getByRole('button', { name: 'Enviar enlace' }));

    expect(await screen.findByText(/Si el correo pertenece a una cuenta activa/)).toBeInTheDocument();
    expect(sent).toEqual({ email: 'nadie@leviair.local' });
  });

  it('rechaza enlaces sin token válido', async () => {
    renderApp('/restablecer-contrasena?token=abc');

    expect(await screen.findByRole('alert')).toHaveTextContent('El enlace no es válido. Solicita uno nuevo.');
  });

  it('guarda la contraseña nueva con el token del enlace', async () => {
    const token = 'b'.repeat(64);
    let sent: unknown = null;
    server.use(
      http.post('/api/v1/auth/password/reset', async ({ request }) => {
        sent = await request.json();
        return new HttpResponse(null, { status: 204 });
      }),
    );
    const user = userEvent.setup();
    renderApp(`/restablecer-contrasena?token=${token}`);

    await user.type(await screen.findByLabelText('Contraseña nueva'), 'Una frase bastante larga');
    await user.type(screen.getByLabelText('Repite la contraseña'), 'Una frase bastante larga');
    await user.click(screen.getByRole('button', { name: 'Guardar contraseña' }));

    expect(await screen.findByText('Contraseña actualizada. Ya puedes iniciar sesión.')).toBeInTheDocument();
    expect(sent).toEqual({ token, password: 'Una frase bastante larga' });
  });

  it('comprueba que las contraseñas coinciden', async () => {
    const user = userEvent.setup();
    renderApp(`/restablecer-contrasena?token=${'c'.repeat(64)}`);

    await user.type(await screen.findByLabelText('Contraseña nueva'), 'Una frase bastante larga');
    await user.type(screen.getByLabelText('Repite la contraseña'), 'Otra frase bastante larga');
    await user.click(screen.getByRole('button', { name: 'Guardar contraseña' }));

    expect(await screen.findByText('Las contraseñas no coinciden.')).toBeInTheDocument();
  });
});

describe('Mi cuenta', () => {
  it('cambia la contraseña y muestra la confirmación', async () => {
    mockSession('technician');
    let sent: unknown = null;
    server.use(
      http.put('/api/v1/auth/password', async ({ request }) => {
        sent = await request.json();
        return new HttpResponse(null, { status: 204 });
      }),
    );
    const user = userEvent.setup();
    renderApp('/cuenta');

    expect(await screen.findByText('technician@leviair.local')).toBeInTheDocument();
    await user.type(screen.getByLabelText('Contraseña actual'), 'Contrasena.Segura.2026');
    await user.type(screen.getByLabelText('Contraseña nueva'), 'Otra frase muy segura');
    await user.type(screen.getByLabelText('Repite la contraseña'), 'Otra frase muy segura');
    await user.click(screen.getByRole('button', { name: 'Cambiar contraseña' }));

    expect(await screen.findByText('Contraseña actualizada correctamente.')).toBeInTheDocument();
    expect(sent).toEqual({ currentPassword: 'Contrasena.Segura.2026', newPassword: 'Otra frase muy segura' });
  });

  it('muestra en el campo el error de contraseña actual incorrecta', async () => {
    mockSession('technician');
    server.use(
      http.put('/api/v1/auth/password', () =>
        HttpResponse.json(
          {
            error: {
              code: 'validation_error',
              message: 'Revisa los datos.',
              details: { fields: { currentPassword: 'La contraseña actual no es correcta.' } },
            },
          },
          { status: 422 },
        ),
      ),
    );
    const user = userEvent.setup();
    renderApp('/cuenta');

    await user.type(await screen.findByLabelText('Contraseña actual'), 'mal');
    await user.type(screen.getByLabelText('Contraseña nueva'), 'Otra frase muy segura');
    await user.type(screen.getByLabelText('Repite la contraseña'), 'Otra frase muy segura');
    await user.click(screen.getByRole('button', { name: 'Cambiar contraseña' }));

    expect(await screen.findByText('La contraseña actual no es correcta.')).toBeInTheDocument();
  });
});
