import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';

import { renderApp } from '@/test/render';
import { mockSession, server } from '@/test/server';

import type { Notification } from './api';

function makeNotification(overrides: Partial<Notification> = {}): Notification {
  return {
    id: 1,
    ticketId: 42,
    type: 'ticket.assigned',
    title: 'INC-000042 te ha sido asignado',
    body: 'La impresora no imprime',
    readAt: null,
    createdAt: '2026-12-21T09:00:00Z',
    ...overrides,
  };
}

describe('Notificaciones', () => {
  it('la campana muestra el número de avisos sin leer', async () => {
    mockSession('technician');
    server.use(http.get('/api/v1/notifications/unread-count', () => HttpResponse.json({ data: { unread: 3 } })));
    renderApp('/');

    // Una en la barra lateral (escritorio) y otra en la cabecera (móvil).
    const bells = await screen.findAllByRole('link', { name: 'Notificaciones: 3 sin leer' });
    expect(bells).toHaveLength(2);
    expect(bells[0]).toHaveAttribute('href', '/notificaciones');
  });

  it('lista las notificaciones, marca una como leída y luego todas', async () => {
    mockSession('technician');
    let items = [makeNotification(), makeNotification({ id: 2, ticketId: 43, title: 'INC-000043 · SLA de resolución en riesgo', type: 'sla.at_risk' })];
    const unreadCount = () => items.filter((item) => item.readAt === null).length;
    const requests: string[] = [];
    server.use(
      http.get('/api/v1/notifications', ({ request }) => {
        requests.push(new URL(request.url).search);
        return HttpResponse.json({ data: items, meta: { page: 1, perPage: 20, total: items.length, totalPages: 1, unread: unreadCount() } });
      }),
      http.post('/api/v1/notifications/1/read', () => {
        items = items.map((item) => (item.id === 1 ? { ...item, readAt: '2026-12-21T10:00:00Z' } : item));
        return HttpResponse.json({ data: { unread: unreadCount() } });
      }),
      http.post('/api/v1/notifications/read-all', () => {
        items = items.map((item) => ({ ...item, readAt: '2026-12-21T10:00:00Z' }));
        return HttpResponse.json({ data: { unread: 0 } });
      }),
    );
    const user = userEvent.setup();
    renderApp('/notificaciones');

    expect(await screen.findByText('INC-000042 te ha sido asignado')).toBeInTheDocument();
    expect(screen.getAllByRole('link', { name: 'Ver ticket' })[0]).toHaveAttribute('href', '/tickets/42');
    expect(screen.getAllByRole('button', { name: 'Marcar como leída' })).toHaveLength(2);

    await user.click(screen.getAllByRole('button', { name: 'Marcar como leída' })[0] as HTMLElement);
    await waitFor(() => {
      expect(screen.getAllByRole('button', { name: 'Marcar como leída' })).toHaveLength(1);
    });

    await user.click(screen.getByRole('button', { name: 'Marcar todas como leídas' }));
    await waitFor(() => {
      expect(screen.queryByRole('button', { name: 'Marcar como leída' })).not.toBeInTheDocument();
    });
    expect(screen.getByRole('button', { name: 'Marcar todas como leídas' })).toBeDisabled();

    await user.click(screen.getByLabelText('Solo sin leer'));
    await waitFor(() => {
      expect(requests.at(-1)).toBe('?unread=1&page=1');
    });
  });

  it('avisa cuando no hay notificaciones', async () => {
    mockSession('user');
    server.use(
      http.get('/api/v1/notifications', () => HttpResponse.json({ data: [], meta: { page: 1, perPage: 20, total: 0, totalPages: 1, unread: 0 } })),
    );
    renderApp('/notificaciones');

    expect(await screen.findByText('No tienes notificaciones.')).toBeInTheDocument();
  });
});
