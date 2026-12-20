import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';

import { renderApp } from '@/test/render';
import { mockSession, server } from '@/test/server';

import type { SlaPolicies } from './api';

const policies: SlaPolicies = {
  priorities: [
    { code: 'P1', name: 'Crítica', responseMinutes: 15, resolutionMinutes: 240 },
    { code: 'P2', name: 'Alta', responseMinutes: 60, resolutionMinutes: 480 },
    { code: 'P3', name: 'Media', responseMinutes: 240, resolutionMinutes: 1440 },
    { code: 'P4', name: 'Baja', responseMinutes: 480, resolutionMinutes: 4320 },
  ],
  matrix: {
    high: { high: 'P1', medium: 'P2', low: 'P3' },
    medium: { high: 'P2', medium: 'P3', low: 'P4' },
    low: { high: 'P3', medium: 'P4', low: 'P4' },
  },
};

describe('Políticas SLA', () => {
  it('la administración ve la matriz y cambia los objetivos de una prioridad', async () => {
    mockSession('admin');
    let sent: unknown = null;
    server.use(
      http.get('/api/v1/sla/policies', () => HttpResponse.json({ data: policies })),
      http.patch('/api/v1/sla/policies/P3', async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({ data: policies });
      }),
    );
    const user = userEvent.setup();
    renderApp('/sla');

    const matrix = await screen.findByRole('table', { name: 'Matriz de prioridad' });
    const highImpact = within(matrix).getByRole('row', { name: /^Alto/ });
    expect(within(highImpact).getAllByRole('cell').map((cell) => cell.textContent)).toEqual([
      'Prioridad: Crítica',
      'Prioridad: Alta',
      'Prioridad: Media',
    ]);
    expect(screen.getByText('Objetivo: respuesta en 4 h y resolución en 1 día.')).toBeInTheDocument();

    const form = screen.getByRole('form', { name: 'Prioridad Media' });
    const save = within(form).getByRole('button', { name: 'Guardar' });
    expect(save).toBeDisabled();
    await user.clear(within(form).getByLabelText('Respuesta (minutos)'));
    await user.type(within(form).getByLabelText('Respuesta (minutos)'), '120');
    await user.click(save);

    await waitFor(() => {
      expect(sent).toEqual({ responseMinutes: 120, resolutionMinutes: 1440 });
    });
    expect(await screen.findByText('Objetivos de la prioridad «Media» guardados.')).toBeInTheDocument();
  });

  it('muestra los errores de validación de la API junto al campo', async () => {
    mockSession('admin');
    server.use(
      http.get('/api/v1/sla/policies', () => HttpResponse.json({ data: policies })),
      http.patch('/api/v1/sla/policies/P1', () =>
        HttpResponse.json(
          {
            error: {
              code: 'validation_error',
              message: 'Revisa los datos.',
              details: { fields: { responseMinutes: 'La respuesta no puede tardar más que la resolución.' } },
            },
          },
          { status: 422 },
        ),
      ),
    );
    const user = userEvent.setup();
    renderApp('/sla');

    const form = await screen.findByRole('form', { name: 'Prioridad Crítica' });
    await user.clear(within(form).getByLabelText('Respuesta (minutos)'));
    await user.type(within(form).getByLabelText('Respuesta (minutos)'), '500');
    await user.click(within(form).getByRole('button', { name: 'Guardar' }));

    expect(await within(form).findByText('La respuesta no puede tardar más que la resolución.')).toBeInTheDocument();
  });

  it('el soporte consulta las políticas sin poder cambiarlas', async () => {
    mockSession('technician');
    server.use(http.get('/api/v1/sla/policies', () => HttpResponse.json({ data: policies })));
    renderApp('/sla');

    expect(await screen.findByText('Solo la administración puede cambiar los objetivos.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Guardar' })).not.toBeInTheDocument();
  });

  it('un usuario sin permisos de soporte ve la página de acceso denegado', async () => {
    mockSession('user');
    renderApp('/sla');

    expect(await screen.findByRole('heading', { name: 'Acceso denegado' })).toBeInTheDocument();
  });
});
