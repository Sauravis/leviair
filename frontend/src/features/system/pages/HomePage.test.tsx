import { screen, within } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';

import { renderApp } from '@/test/render';
import { healthyResponse, server } from '@/test/server';

function statusRow(label: string) {
  const card = screen.getByRole('region', { name: 'Estado del sistema' });
  const term = within(card).getByText(label);
  const row = term.parentElement;
  if (!row) throw new Error(`Fila "${label}" no encontrada`);
  return within(row);
}

describe('Página de inicio', () => {
  it('muestra la API y la base de datos operativas', async () => {
    renderApp('/');

    expect(screen.getByRole('heading', { level: 1, name: 'Bienvenido a LEVIAIR' })).toBeInTheDocument();
    expect(await screen.findByText('0.1.0')).toBeInTheDocument();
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
