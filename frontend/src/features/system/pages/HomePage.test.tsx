import { screen, within } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';

import type { TicketSummary, TicketWorkload } from '@/features/tickets/api';
import { renderApp } from '@/test/render';
import { healthyResponse, mockSession, server } from '@/test/server';

function summary(overrides: Partial<TicketSummary> = {}): TicketSummary {
  return {
    id: 7,
    code: 'INC-000007',
    type: 'incident',
    title: 'La impresora no imprime',
    status: 'in_progress',
    priority: { code: 'P3', name: 'Media' },
    impact: 'medium',
    urgency: 'medium',
    category: { id: 3, name: 'Hardware' },
    group: { id: 1, name: 'Soporte N1' },
    assignee: null,
    requester: { id: 1, name: 'Persona Usuario' },
    createdAt: '2026-12-20T09:00:00Z',
    updatedAt: '2026-12-21T10:00:00Z',
    resolvedAt: null,
    closedAt: null,
    ...overrides,
  };
}

/** Responde al listado según los parámetros: así cada contador recibe su total. */
function serveTickets(byQuery: Record<string, { items?: TicketSummary[]; total: number }>) {
  const requests: string[] = [];
  server.use(
    http.get('/api/v1/tickets', ({ request }) => {
      const query = new URL(request.url).searchParams;
      query.delete('page');
      const key = query.toString();
      requests.push(key);
      const match = byQuery[key] ?? { total: 0 };
      return HttpResponse.json({ data: match.items ?? [], meta: { page: 1, perPage: 20, total: match.total, totalPages: 1 } });
    }),
  );
  return requests;
}

function stat(label: string) {
  return screen.getByRole('link', { name: new RegExp(`^${label}`) });
}

function statusRow(label: string) {
  const card = screen.getByRole('region', { name: 'Estado del sistema' });
  const row = within(card).getByText(label).parentElement;
  if (!row) throw new Error(`Fila "${label}" no encontrada`);
  return within(row);
}

const workload: TicketWorkload = {
  unassigned: { open: 2, pending: 0, breached: 1 },
  assignees: [
    { user: { id: 3, name: 'Teresa Técnica' }, open: 5, pending: 1, breached: 0 },
    { user: { id: 4, name: 'Nicolás Redes' }, open: 3, pending: 0, breached: 2 },
  ],
};

describe('Página de inicio', () => {
  it('el usuario ve sus tickets abiertos y los que esperan su confirmación', async () => {
    mockSession('user');
    const requests = serveTickets({
      'status=open': { items: [summary()], total: 1 },
      'status=resolved': { total: 2 },
    });
    renderApp('/');

    expect(await screen.findByRole('heading', { level: 1, name: 'Hola, Persona Usuario' })).toBeInTheDocument();
    expect(screen.getByText('Has iniciado sesión como Usuario.')).toBeInTheDocument();
    expect(await screen.findByRole('link', { name: 'La impresora no imprime' })).toHaveAttribute('href', '/tickets/7');
    expect(stat('Abiertos')).toHaveTextContent('1');
    expect(stat('Abiertos')).toHaveAttribute('href', '/tickets?estado=open');
    expect(stat('Esperan tu confirmación')).toHaveTextContent('2');
    expect(screen.getByRole('link', { name: 'Abrir un ticket' })).toHaveAttribute('href', '/tickets/nuevo');
    expect(requests).toEqual(expect.arrayContaining(['status=open', 'status=resolved']));

    // Nada del soporte ni de la administración.
    expect(screen.queryByText('Carga de trabajo')).not.toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'Estado del sistema' })).not.toBeInTheDocument();
    expect(document.title).toBe('Inicio · LEVIAIR');
  });

  it('sin tickets abiertos, el usuario ve un mensaje que invita a abrir uno', async () => {
    mockSession('user');
    serveTickets({});
    renderApp('/');

    expect(await screen.findByText(/No tienes tickets abiertos/)).toBeInTheDocument();
  });

  it('el técnico ve sus asignados, los pendientes, el SLA y los próximos vencimientos', async () => {
    mockSession('technician');
    server.use(http.get('/api/v1/tickets/queues', () => HttpResponse.json({ data: { mine: 4, unassigned: 1, atRisk: 2, breached: 1 } })));
    serveTickets({
      'assignee=me&status=pending': { total: 1 },
      'assignee=me&status=open&sort=due': { items: [summary({ assignee: { id: 1, name: 'Persona Técnico' } })], total: 4 },
    });
    renderApp('/');

    const work = await screen.findByRole('region', { name: 'Tu trabajo' });
    expect(await within(work).findByRole('link', { name: 'La impresora no imprime' })).toBeInTheDocument();
    expect(stat('Asignados a ti')).toHaveTextContent('4');
    expect(stat('Pendientes del solicitante')).toHaveTextContent('1');
    expect(stat('SLA en riesgo')).toHaveTextContent('2');
    expect(stat('SLA incumplido')).toHaveAttribute('href', '/tickets?vista=breached');
    expect(within(work).getByRole('link', { name: 'Ver todos (4)' })).toHaveAttribute('href', '/tickets?vista=assignedToMe&orden=due');
    expect(screen.queryByText('Carga de trabajo')).not.toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'Estado del sistema' })).not.toBeInTheDocument();
  });

  it('la supervisión ve la visión general y la carga por responsable, sin el estado técnico', async () => {
    mockSession('supervisor');
    server.use(
      http.get('/api/v1/tickets/queues', () => HttpResponse.json({ data: { mine: 0, unassigned: 2, atRisk: 1, breached: 3 } })),
      http.get('/api/v1/tickets/workload', () => HttpResponse.json({ data: workload })),
    );
    serveTickets({ 'status=open': { total: 10 } });
    renderApp('/');

    const table = await screen.findByRole('table');
    expect(stat('Tickets abiertos')).toHaveTextContent('10');
    expect(stat('Sin asignar')).toHaveTextContent('2');
    const rows = within(table).getAllByRole('row').map((row) => row.textContent);
    expect(rows).toEqual(['ResponsableAbiertosPendientesIncumplidos', 'Teresa Técnica510', 'Nicolás Redes302', 'Sin responsable201']);
    expect(screen.queryByRole('region', { name: 'Estado del sistema' })).not.toBeInTheDocument();
  });

  it('la administración ve además la API y la base de datos operativas', async () => {
    mockSession('admin');
    server.use(http.get('/api/v1/tickets/workload', () => HttpResponse.json({ data: workload })));
    serveTickets({});
    renderApp('/');

    expect(await screen.findByText('0.6.0')).toBeInTheDocument();
    expect(statusRow('API').getByText('Operativa')).toBeInTheDocument();
    expect(statusRow('Base de datos').getByText('Operativa')).toBeInTheDocument();
    expect(await screen.findByRole('table')).toBeInTheDocument();
  });

  it('indica incidencias cuando la base de datos no responde (503)', async () => {
    mockSession('admin');
    server.use(
      http.get('/api/v1/tickets/workload', () => HttpResponse.json({ data: workload })),
      http.get('/api/v1/health', () =>
        HttpResponse.json({ data: { ...healthyResponse, status: 'degraded', checks: { database: 'error' } } }, { status: 503 }),
      ),
    );
    serveTickets({});
    renderApp('/');

    expect(await screen.findByText('Con incidencias')).toBeInTheDocument();
    expect(statusRow('Base de datos').getByText('Sin conexión')).toBeInTheDocument();
  });

  it('avisa cuando no se puede contactar con la API', async () => {
    mockSession('admin');
    server.use(
      http.get('/api/v1/tickets/workload', () => HttpResponse.json({ data: workload })),
      http.get('/api/v1/health', () => HttpResponse.error()),
    );
    serveTickets({});
    renderApp('/');

    expect(await screen.findByText('No se ha podido contactar con la API.')).toBeInTheDocument();
  });
});
