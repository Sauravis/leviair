import { screen, within } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { beforeEach, describe, expect, it } from 'vitest';

import { renderApp } from '@/test/render';
import { healthyResponse, mockSession, server } from '@/test/server';

function statusRow(label: string) {
  const card = screen.getByRole('region', { name: 'Estado del sistema' });
  const term = within(card).getByText(label);
  const row = term.parentElement;
  if (!row) throw new Error(`Fila "${label}" no encontrada`);
  return within(row);
}

describe('Página de inicio', () => {
  beforeEach(() => {
    mockSession('technician');
  });

  it('saluda al usuario con su rol y muestra los accesos permitidos', async () => {
    renderApp('/');

    expect(await screen.findByRole('heading', { level: 1, name: 'Hola, Persona Técnico' })).toBeInTheDocument();
    expect(screen.getByText('Has iniciado sesión como Técnico.')).toBeInTheDocument();

    const shortcuts = within(screen.getByRole('region', { name: 'Accesos directos' }));
    expect(shortcuts.getByRole('link', { name: 'Mi cuenta' })).toBeInTheDocument();
    expect(shortcuts.queryByRole('link', { name: 'Usuarios' })).not.toBeInTheDocument();
  });

  it('muestra la API y la base de datos operativas', async () => {
    renderApp('/');

    expect(await screen.findByText('0.3.0')).toBeInTheDocument();
    expect(statusRow('API').getByText('Operativa')).toBeInTheDocument();
    expect(statusRow('Base de datos').getByText('Operativa')).toBeInTheDocument();
  });

  it('indica incidencias cuando la base de datos no responde (503)', async () => {
    server.use(
      http.get('/api/v1/health', () =>
        HttpResponse.json(
          { data: { ...healthyResponse, status: 'degraded', checks: { database: 'error' } } },
          { status: 503 },
        ),
      ),
    );

    renderApp('/');

    expect(await screen.findByText('Con incidencias')).toBeInTheDocument();
    expect(statusRow('Base de datos').getByText('Sin conexión')).toBeInTheDocument();
  });

  it('avisa cuando no se puede contactar con la API', async () => {
    server.use(http.get('/api/v1/health', () => HttpResponse.error()));

    renderApp('/');

    expect(await screen.findByRole('alert')).toHaveTextContent('No se ha podido contactar con la API.');
  });
});
