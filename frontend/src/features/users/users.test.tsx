import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it, vi } from 'vitest';

import { renderApp } from '@/test/render';
import { mockSession, server } from '@/test/server';

import type { User } from './api';

function makeUser(overrides: Partial<User> = {}): User {
  return {
    id: 7,
    name: 'Ana Pérez',
    email: 'ana@leviair.local',
    phone: null,
    isActive: true,
    role: { code: 'technician', name: 'Técnico' },
    department: { id: 1, name: 'Sistemas' },
    groups: [{ id: 1, name: 'Soporte N1' }],
    lastLoginAt: null,
    createdAt: '2026-12-01T09:00:00Z',
    updatedAt: '2026-12-01T09:00:00Z',
    ...overrides,
  };
}

const catalogHandlers = [
  http.get('/api/v1/departments', () => HttpResponse.json({ data: [{ id: 1, name: 'Sistemas', userCount: 3 }] })),
  http.get('/api/v1/support-groups', () =>
    HttpResponse.json({
      data: [
        { id: 1, name: 'Soporte N1', description: null, memberCount: 2 },
        { id: 2, name: 'Soporte N2', description: null, memberCount: 1 },
      ],
    }),
  ),
];

function listResponse(users: User[], total = users.length, page = 1) {
  return HttpResponse.json({ data: users, meta: { page, perPage: 20, total, totalPages: Math.max(1, Math.ceil(total / 20)) } });
}

describe('Listado de usuarios', () => {
  it('muestra los usuarios y filtra por búsqueda, rol y estado', async () => {
    mockSession('admin');
    const requests: string[] = [];
    server.use(
      http.get('/api/v1/users', ({ request }) => {
        requests.push(new URL(request.url).search);
        return listResponse([makeUser()]);
      }),
    );
    const user = userEvent.setup();
    renderApp('/usuarios');

    const table = await screen.findByRole('table');
    expect(within(table).getByRole('link', { name: 'Ana Pérez' })).toHaveAttribute('href', '/usuarios/7');
    expect(within(table).getByText('Técnico')).toBeInTheDocument();
    expect(within(table).getByText('Activo')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Nuevo usuario' })).toHaveAttribute('href', '/usuarios/nuevo');

    await user.type(screen.getByLabelText('Buscar'), 'ana');
    await user.selectOptions(screen.getByLabelText('Rol'), 'technician');
    await user.selectOptions(screen.getByLabelText('Estado'), 'false');

    await waitFor(() => {
      expect(requests.at(-1)).toBe('?search=ana&role=technician&active=false&page=1');
    });
  });

  it('pagina los resultados', async () => {
    mockSession('admin');
    const pages: (string | null)[] = [];
    server.use(
      http.get('/api/v1/users', ({ request }) => {
        const page = new URL(request.url).searchParams.get('page');
        pages.push(page);
        return listResponse([makeUser({ name: `Página ${page ?? ''}` })], 45, Number(page));
      }),
    );
    const user = userEvent.setup();
    renderApp('/usuarios');

    expect(await screen.findByText('Página 1 de 3')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Siguiente' }));

    expect(await screen.findByText('Página 2 de 3')).toBeInTheDocument();
    expect(screen.getByText('45 resultados')).toBeInTheDocument();
  });

  it('un supervisor no ve la opción de crear usuarios', async () => {
    mockSession('supervisor');
    server.use(http.get('/api/v1/users', () => listResponse([])));
    renderApp('/usuarios');

    expect(await screen.findByText('No hay usuarios que coincidan con la búsqueda.')).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Nuevo usuario' })).not.toBeInTheDocument();
  });
});

describe('Alta de usuarios', () => {
  it('crea un usuario con sus grupos y abre su ficha', async () => {
    mockSession('admin');
    let sent: unknown = null;
    const created = makeUser({ id: 9, name: 'Luis Gómez', email: 'luis@leviair.local' });
    server.use(
      ...catalogHandlers,
      http.post('/api/v1/users', async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({ data: created }, { status: 201 });
      }),
      http.get('/api/v1/users/9', () => HttpResponse.json({ data: created })),
    );
    const user = userEvent.setup();
    const { router } = renderApp('/usuarios/nuevo');

    await user.type(await screen.findByLabelText('Nombre completo'), 'Luis Gómez');
    await user.type(screen.getByLabelText('Correo electrónico'), 'luis@leviair.local');
    await user.selectOptions(screen.getByLabelText('Rol'), 'technician');
    await user.selectOptions(screen.getByLabelText(/Departamento/), await screen.findByRole('option', { name: 'Sistemas' }));
    await user.click(await screen.findByLabelText('Soporte N2'));
    await user.type(screen.getByLabelText('Contraseña inicial'), 'Contrasena.Inicial.2026');
    await user.click(screen.getByRole('button', { name: 'Crear' }));

    expect(await screen.findByText('Usuario creado correctamente.')).toBeInTheDocument();
    expect(router.state.location.pathname).toBe('/usuarios/9');
    expect(sent).toEqual({
      name: 'Luis Gómez',
      email: 'luis@leviair.local',
      role: 'technician',
      departmentId: 1,
      phone: null,
      isActive: true,
      groupIds: [2],
      password: 'Contrasena.Inicial.2026',
    });
  });

  it('oculta los grupos de soporte para el rol Usuario', async () => {
    mockSession('admin');
    server.use(...catalogHandlers);
    const user = userEvent.setup();
    renderApp('/usuarios/nuevo');

    await user.selectOptions(await screen.findByLabelText('Rol'), 'technician');
    expect(await screen.findByLabelText('Soporte N1')).toBeInTheDocument();

    await user.selectOptions(screen.getByLabelText('Rol'), 'user');
    expect(screen.queryByLabelText('Soporte N1')).not.toBeInTheDocument();
  });

  it('valida en el cliente y muestra los errores del servidor en su campo', async () => {
    mockSession('admin');
    server.use(
      ...catalogHandlers,
      http.post('/api/v1/users', () =>
        HttpResponse.json(
          {
            error: {
              code: 'validation_error',
              message: 'Revisa los datos.',
              details: { fields: { email: 'Ya existe un usuario con este correo.' } },
            },
          },
          { status: 422 },
        ),
      ),
    );
    const user = userEvent.setup();
    renderApp('/usuarios/nuevo');

    await user.type(await screen.findByLabelText('Contraseña inicial'), 'corta');
    await user.click(screen.getByRole('button', { name: 'Crear' }));
    expect(await screen.findByText('Debe tener al menos 12 caracteres.')).toBeInTheDocument();
    expect(screen.getAllByText('Este campo es obligatorio.')).not.toHaveLength(0);

    await user.type(screen.getByLabelText('Nombre completo'), 'Ana Pérez');
    await user.type(screen.getByLabelText('Correo electrónico'), 'ana@leviair.local');
    await user.clear(screen.getByLabelText('Contraseña inicial'));
    await user.type(screen.getByLabelText('Contraseña inicial'), 'Contrasena.Inicial.2026');
    await user.click(screen.getByRole('button', { name: 'Crear' }));

    expect(await screen.findByText('Ya existe un usuario con este correo.')).toBeInTheDocument();
  });
});

describe('Ficha de usuario', () => {
  it('un supervisor la ve en modo lectura', async () => {
    mockSession('supervisor');
    server.use(http.get('/api/v1/users/7', () => HttpResponse.json({ data: makeUser() })));
    renderApp('/usuarios/7');

    expect(await screen.findByRole('heading', { level: 1, name: 'Ana Pérez' })).toBeInTheDocument();
    expect(screen.getByText('Soporte N1')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Guardar' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Cerrar todas sus sesiones' })).not.toBeInTheDocument();
  });

  it('un administrador edita los datos y solo envía lo que tiene el formulario', async () => {
    mockSession('admin');
    let sent: Record<string, unknown> | null = null;
    server.use(
      ...catalogHandlers,
      http.get('/api/v1/users/7', () => HttpResponse.json({ data: makeUser() })),
      http.patch('/api/v1/users/7', async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>;
        return HttpResponse.json({ data: makeUser({ name: 'Ana Pérez López', updatedAt: '2026-12-20T10:00:00Z' }) });
      }),
      http.get('/api/v1/users', () => listResponse([])),
    );
    const user = userEvent.setup();
    renderApp('/usuarios/7');

    const name = await screen.findByLabelText('Nombre completo');
    // Los valores actuales se ven en pantalla (no solo en el estado del formulario).
    expect(screen.getByLabelText(/Departamento/)).toHaveDisplayValue('Sistemas');
    expect(screen.getByLabelText('Soporte N1')).toBeChecked();
    expect(screen.getByLabelText('Soporte N2')).not.toBeChecked();
    await user.clear(name);
    await user.type(name, 'Ana Pérez López');
    await user.click(screen.getByLabelText('Cuenta activa'));
    await user.click(screen.getByRole('button', { name: 'Guardar' }));

    expect(await screen.findByText('Cambios guardados.')).toBeInTheDocument();
    expect(sent).toMatchObject({ name: 'Ana Pérez López', isActive: false, role: 'technician', groupIds: [1], departmentId: 1 });
    expect(sent).not.toHaveProperty('password');
  });

  it('establece una contraseña y cierra las sesiones de otro usuario', async () => {
    mockSession('admin');
    const calls: string[] = [];
    server.use(
      ...catalogHandlers,
      http.get('/api/v1/users/7', () => HttpResponse.json({ data: makeUser() })),
      http.put('/api/v1/users/7/password', async ({ request }) => {
        calls.push(`password:${((await request.json()) as { password: string }).password}`);
        return new HttpResponse(null, { status: 204 });
      }),
      http.post('/api/v1/users/7/sessions/revoke', () => {
        calls.push('revoke');
        return new HttpResponse(null, { status: 204 });
      }),
    );
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    const user = userEvent.setup();
    renderApp('/usuarios/7');

    await user.type(await screen.findByLabelText('Establecer contraseña'), 'Nueva.Contrasena.2026');
    await user.click(screen.getByRole('button', { name: 'Establecer contraseña' }));
    expect(await screen.findByText('Contraseña actualizada y sesiones cerradas.')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Cerrar todas sus sesiones' }));
    expect(await screen.findByText('Sesiones cerradas.')).toBeInTheDocument();
    expect(calls).toEqual(['password:Nueva.Contrasena.2026', 'revoke']);
  });

  it('en la propia cuenta bloquea rol y estado y oculta las acciones de seguridad', async () => {
    mockSession('admin', { id: 7 });
    server.use(
      ...catalogHandlers,
      http.get('/api/v1/users/7', () => HttpResponse.json({ data: makeUser({ role: { code: 'admin', name: 'Administrador' }, groups: [] }) })),
    );
    renderApp('/usuarios/7');

    expect(await screen.findByText(/Esta es tu cuenta/)).toBeInTheDocument();
    expect(await screen.findByLabelText('Rol')).toBeDisabled();
    expect(screen.getByLabelText('Cuenta activa')).toBeDisabled();
    expect(screen.queryByRole('button', { name: 'Cerrar todas sus sesiones' })).not.toBeInTheDocument();
  });

  it('avisa si el usuario no existe', async () => {
    mockSession('admin');
    server.use(
      http.get('/api/v1/users/99', () =>
        HttpResponse.json({ error: { code: 'not_found', message: 'No encontrado.' } }, { status: 404 }),
      ),
    );
    renderApp('/usuarios/99');

    expect(await screen.findByText('El usuario no existe.')).toBeInTheDocument();
  });
});
