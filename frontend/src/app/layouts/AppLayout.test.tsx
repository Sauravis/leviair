import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';

import type { RoleCode } from '@/lib/permissions';
import { renderApp } from '@/test/render';
import { CSRF_TOKEN, mockSession, server } from '@/test/server';

async function navLinks() {
  const nav = await screen.findByRole('navigation', { name: 'Principal' });
  return within(nav)
    .getAllByRole('link')
    .map((link) => link.textContent);
}

describe('Layout de la aplicación', () => {
  it('abre y cierra el menú móvil', async () => {
    mockSession('admin');
    const user = userEvent.setup();
    renderApp('/');

    const toggle = await screen.findByRole('button', { name: 'Abrir menú' });
    expect(toggle).toHaveAttribute('aria-expanded', 'false');

    await user.click(toggle);

    expect(screen.getByRole('button', { name: 'Cerrar menú' })).toHaveAttribute('aria-expanded', 'true');
    expect(document.getElementById('mobile-menu')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Cerrar menú' }));

    expect(document.getElementById('mobile-menu')).not.toBeInTheDocument();
  });

  it.each<[RoleCode, string[]]>([
    ['user', ['Inicio', 'Tickets', 'Mis equipos', 'Notificaciones', 'Mi cuenta']],
    ['technician', ['Inicio', 'Tickets', 'Mis equipos', 'Inventario', 'Políticas SLA', 'Notificaciones', 'Mi cuenta']],
    ['supervisor', ['Inicio', 'Tickets', 'Mis equipos', 'Inventario', 'Usuarios', 'Políticas SLA', 'Notificaciones', 'Mi cuenta']],
    [
      'admin',
      [
        'Inicio',
        'Tickets',
        'Mis equipos',
        'Inventario',
        'Usuarios',
        'Departamentos',
        'Grupos de soporte',
        'Categorías',
        'Categorías de activos',
        'Ubicaciones',
        'Políticas SLA',
        'Auditoría',
        'Notificaciones',
        'Mi cuenta',
      ],
    ],
  ])('muestra al rol %s solo las secciones permitidas', async (role, expected) => {
    mockSession(role);
    renderApp('/');

    expect(await navLinks()).toEqual(expected);
  });

  it('muestra el usuario conectado y cierra la sesión', async () => {
    mockSession('supervisor');
    let csrf: string | null = null;
    server.use(
      http.post('/api/v1/auth/logout', ({ request }) => {
        csrf = request.headers.get('X-CSRF-Token');
        return new HttpResponse(null, { status: 204 });
      }),
    );
    const user = userEvent.setup();
    const { router } = renderApp('/cuenta');
    await screen.findByRole('heading', { level: 1, name: 'Mi cuenta' });

    const aside = within(document.querySelector('aside') as HTMLElement);
    expect(await aside.findByText('Persona Supervisor')).toBeInTheDocument();
    expect(aside.getByText('Supervisor')).toBeInTheDocument();

    await user.click(aside.getByRole('button', { name: 'Cerrar sesión' }));

    expect(await screen.findByText('Has cerrado la sesión.')).toBeInTheDocument();
    expect(router.state.location.pathname).toBe('/login');
    expect(router.state.location.search).toBe('?motivo=salida');
    expect(csrf).toBe(CSRF_TOKEN);
  });

  it('muestra la página 404 en rutas desconocidas', async () => {
    mockSession('user');
    renderApp('/ruta-que-no-existe');

    expect(await screen.findByRole('heading', { name: 'Página no encontrada' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Volver al inicio' })).toHaveAttribute('href', '/');
  });
});
