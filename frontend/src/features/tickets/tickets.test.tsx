import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it, vi } from 'vitest';

import { renderApp } from '@/test/render';
import { mockSession, server } from '@/test/server';

import type { Ticket, TicketCatalog, TicketSummary } from './api';

const catalog: TicketCatalog = {
  categories: [
    { id: 3, name: 'Hardware', description: 'Equipos e impresoras' },
    { id: 4, name: 'Software', description: null },
  ],
  priorities: [
    { code: 'P1', name: 'Crítica', responseMinutes: 15, resolutionMinutes: 240 },
    { code: 'P2', name: 'Alta', responseMinutes: 60, resolutionMinutes: 480 },
    { code: 'P3', name: 'Media', responseMinutes: 240, resolutionMinutes: 1440 },
    { code: 'P4', name: 'Baja', responseMinutes: 480, resolutionMinutes: 4320 },
  ],
  groups: [{ id: 10, name: 'Soporte N1' }],
  matrix: {
    high: { high: 'P1', medium: 'P2', low: 'P3' },
    medium: { high: 'P2', medium: 'P3', low: 'P4' },
    low: { high: 'P3', medium: 'P4', low: 'P4' },
  },
};

function makeSummary(overrides: Partial<TicketSummary> = {}): TicketSummary {
  return {
    id: 42,
    code: 'INC-000042',
    type: 'incident',
    title: 'La impresora no imprime',
    status: 'new',
    priority: { code: 'P3', name: 'Media' },
    impact: 'medium',
    urgency: 'medium',
    category: { id: 3, name: 'Hardware' },
    group: { id: 10, name: 'Soporte N1' },
    assignee: null,
    requester: { id: 1, name: 'Persona Usuario' },
    createdAt: '2026-12-21T09:00:00Z',
    updatedAt: '2026-12-21T09:30:00Z',
    resolvedAt: null,
    closedAt: null,
    ...overrides,
  };
}

function makeTicket(overrides: Partial<Ticket> = {}): Ticket {
  return {
    ...makeSummary(),
    description: 'Los trabajos se quedan en cola.',
    requester: { id: 1, name: 'Persona Usuario', email: 'user@leviair.local' },
    createdBy: { id: 1, name: 'Persona Usuario' },
    attachments: [],
    assets: [],
    activity: [
      { kind: 'change', id: 1, author: { id: 1, name: 'Persona Usuario' }, field: 'created', oldValue: null, newValue: 'new', createdAt: '2026-12-21T09:00:00Z' },
    ],
    allowed: { edit: true, classify: false, changeGroup: false, statuses: [], comment: true, internalNotes: false, upload: true, linkAssets: false },
    ...overrides,
  };
}

function listResponse(tickets: TicketSummary[]) {
  return HttpResponse.json({ data: tickets, meta: { page: 1, perPage: 20, total: tickets.length, totalPages: 1 } });
}

function serveTicket(ticket: Ticket) {
  server.use(http.get(`/api/v1/tickets/${ticket.id}`, () => HttpResponse.json({ data: ticket })));
}

describe('Listado de tickets', () => {
  it('el usuario ve «Mis tickets», sin vistas del soporte, y filtra', async () => {
    mockSession('user');
    const requests: string[] = [];
    server.use(
      http.get('/api/v1/tickets', ({ request }) => {
        requests.push(new URL(request.url).search);
        return listResponse([makeSummary()]);
      }),
    );
    const user = userEvent.setup();
    renderApp('/tickets');

    expect(await screen.findByRole('heading', { name: 'Mis tickets' })).toBeInTheDocument();
    const table = await screen.findByRole('table');
    expect(within(table).getByRole('link', { name: 'La impresora no imprime' })).toHaveAttribute('href', '/tickets/42');
    expect(within(table).getByText('Nuevo')).toBeInTheDocument();
    expect(screen.queryByRole('navigation', { name: 'Vistas' })).not.toBeInTheDocument();
    expect(requests[0]).toBe('?page=1');

    await user.selectOptions(screen.getByLabelText('Estado'), 'resolved');
    await user.selectOptions(screen.getByLabelText('Prioridad'), 'P1');

    await waitFor(() => {
      expect(requests.at(-1)).toBe('?status=resolved&priority=P1&page=1');
    });
  });

  it('el soporte ve los abiertos por defecto y cambia de vista', async () => {
    mockSession('technician');
    const requests: string[] = [];
    server.use(
      http.get('/api/v1/tickets', ({ request }) => {
        requests.push(new URL(request.url).search);
        return listResponse([makeSummary({ assignee: { id: 5, name: 'Teresa' } })]);
      }),
    );
    const user = userEvent.setup();
    renderApp('/tickets');

    expect(await screen.findByRole('heading', { name: 'Tickets' })).toBeInTheDocument();
    expect(await screen.findByText('Teresa')).toBeInTheDocument();
    expect(requests[0]).toBe('?status=open&page=1');

    await user.click(screen.getByRole('button', { name: /^Sin asignar/ }));

    // Sin ver todos los tickets, «Sin asignar» se limita a los grupos propios.
    await waitFor(() => {
      expect(requests.at(-1)).toBe('?assignee=none&groups=mine&status=open&page=1');
    });
    expect(screen.getByRole('button', { name: /^Sin asignar/ })).toHaveAttribute('aria-pressed', 'true');
  });
});

describe('Alta de tickets', () => {
  it('valida y abre un ticket como usuario', async () => {
    mockSession('user');
    let sent: unknown = null;
    server.use(
      http.get('/api/v1/tickets/catalog', () => HttpResponse.json({ data: { ...catalog, priorities: catalog.priorities.map(({ code, name }) => ({ code, name })), groups: [], matrix: null } })),
      http.post('/api/v1/tickets', async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({ data: makeTicket({ id: 77, title: 'No funciona el escáner' }) }, { status: 201 });
      }),
    );
    serveTicket(makeTicket({ id: 77, title: 'No funciona el escáner' }));
    const user = userEvent.setup();
    renderApp('/tickets/nuevo');

    await user.click(await screen.findByRole('button', { name: 'Abrir ticket' }));
    expect(await screen.findAllByText('Este campo es obligatorio.')).toHaveLength(3);
    expect(screen.queryByText('Opciones del soporte')).not.toBeInTheDocument();
    expect(screen.queryByLabelText(/Impacto/)).not.toBeInTheDocument();

    await user.click(screen.getByLabelText(/Solicitud/));
    await user.selectOptions(screen.getByLabelText('Categoría'), '3');
    await user.type(screen.getByLabelText('Título'), 'No funciona el escáner');
    await user.type(screen.getByLabelText('Descripción'), 'Da error al escanear a PDF.');
    await user.click(screen.getByRole('button', { name: 'Abrir ticket' }));

    expect(await screen.findByRole('heading', { name: 'No funciona el escáner' })).toBeInTheDocument();
    expect(screen.getByText('Ticket abierto. Te avisaremos aquí de cualquier novedad.')).toBeInTheDocument();
    expect(sent).toEqual({ type: 'request', title: 'No funciona el escáner', description: 'Da error al escanear a PDF.', categoryId: 3 });
  });

  it('el soporte abre un ticket en nombre de otra persona y lo asigna', async () => {
    mockSession('technician');
    let sent: unknown = null;
    server.use(
      http.get('/api/v1/tickets/catalog', () => HttpResponse.json({ data: catalog })),
      http.get('/api/v1/tickets/assignees', () => HttpResponse.json({ data: [{ id: 1, name: 'Persona Técnico' }] })),
      http.get('/api/v1/tickets/requesters', () => HttpResponse.json({ data: [{ id: 9, name: 'Ulises Usuario', email: 'usuario@leviair.local' }] })),
      http.post('/api/v1/tickets', async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({ data: makeTicket() }, { status: 201 });
      }),
    );
    serveTicket(makeTicket());
    const user = userEvent.setup();
    renderApp('/tickets/nuevo');

    await user.selectOptions(await screen.findByLabelText('Categoría'), '3');
    await user.type(screen.getByLabelText('Título'), 'Pantalla rota');
    await user.type(screen.getByLabelText('Descripción'), 'Se cayó al suelo.');
    await user.type(screen.getByLabelText('Buscar solicitante'), 'Uli');
    await user.click(await screen.findByRole('button', { name: /Ulises Usuario/ }));
    // La prioridad no se elige: se calcula con la matriz (impacto alto × urgencia media = Alta).
    expect(screen.getByText('Prioridad resultante').nextElementSibling).toHaveTextContent('Media');
    await user.selectOptions(screen.getByLabelText(/Impacto/), 'high');
    expect(screen.getByText('Prioridad resultante').nextElementSibling).toHaveTextContent('Alta');
    await user.selectOptions(screen.getByLabelText(/Grupo/), '10');
    await user.selectOptions(await screen.findByLabelText(/Responsable/), '1');
    await user.click(screen.getByRole('button', { name: 'Abrir ticket' }));

    await waitFor(() => {
      expect(sent).toEqual({
        type: 'incident',
        title: 'Pantalla rota',
        description: 'Se cayó al suelo.',
        categoryId: 3,
        requesterId: 9,
        impact: 'high',
        urgency: 'medium',
        groupId: 10,
        assigneeId: 1,
      });
    });
  });
});

describe('Ficha del ticket', () => {
  it('el solicitante confirma o reabre un ticket resuelto (reabrir exige motivo)', async () => {
    mockSession('user');
    serveTicket(
      makeTicket({
        status: 'resolved',
        assignee: { id: 5, name: 'Teresa' },
        resolvedAt: '2026-12-21T10:00:00Z',
        allowed: { edit: false, classify: false, changeGroup: false, statuses: ['closed', 'reopened'], comment: true, internalNotes: false, upload: true, linkAssets: false },
      }),
    );
    let sent: unknown = null;
    server.use(
      http.post('/api/v1/tickets/42/status', async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({ data: makeTicket({ status: 'reopened', assignee: { id: 5, name: 'Teresa' } }) });
      }),
    );
    const user = userEvent.setup();
    renderApp('/tickets/42');

    expect(await screen.findByText(/¿Se ha solucionado\?/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Cerrar ticket' })).toBeInTheDocument();
    expect(screen.queryByLabelText('Nota interna (solo la ve el soporte)')).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Editar' })).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Reabrir' }));
    const confirm = screen.getByRole('button', { name: 'Reabrir' });
    expect(confirm).toBeDisabled();
    await user.type(screen.getByLabelText('Por qué no está resuelto'), 'Vuelve a fallar.');
    await user.click(confirm);

    await waitFor(() => {
      expect(sent).toEqual({ status: 'reopened', comment: 'Vuelve a fallar.' });
    });
    expect(await screen.findByText('Estado actualizado.')).toBeInTheDocument();
    expect(screen.getAllByText('Reabierto').length).toBeGreaterThan(0);
  });

  it('el técnico se lo asigna y escribe una nota interna', async () => {
    mockSession('technician');
    const staffAllowed = { edit: true, classify: true, changeGroup: false, statuses: [], comment: true, internalNotes: true, upload: true, linkAssets: false };
    serveTicket(makeTicket({ allowed: staffAllowed }));
    const patches: unknown[] = [];
    let comment: unknown = null;
    server.use(
      http.get('/api/v1/tickets/catalog', () => HttpResponse.json({ data: catalog })),
      http.get('/api/v1/tickets/assignees', () => HttpResponse.json({ data: [{ id: 1, name: 'Persona Técnico' }] })),
      http.patch('/api/v1/tickets/42', async ({ request }) => {
        patches.push(await request.json());
        return HttpResponse.json({
          data: makeTicket({
            status: 'assigned',
            assignee: { id: 1, name: 'Persona Técnico' },
            allowed: { ...staffAllowed, statuses: ['in_progress', 'pending', 'resolved'] },
          }),
        });
      }),
      http.post('/api/v1/tickets/42/comments', async ({ request }) => {
        comment = await request.json();
        return HttpResponse.json(
          {
            data: makeTicket({
              allowed: staffAllowed,
              activity: [
                { kind: 'comment', id: 8, author: { id: 1, name: 'Persona Técnico' }, body: 'Revisar el fusor.', internal: true, createdAt: '2026-12-21T11:00:00Z' },
              ],
            }),
          },
          { status: 201 },
        );
      }),
    );
    const user = userEvent.setup();
    renderApp('/tickets/42');

    // «Asignármelo» aparece en el panel de acciones (primero, sobre la ficha) y junto al responsable.
    await waitFor(() => {
      expect(screen.getAllByRole('button', { name: 'Asignármelo' })).toHaveLength(2);
    });
    expect(screen.queryByText('No hay acciones disponibles en este estado.')).not.toBeInTheDocument();
    const [fromActions] = screen.getAllByRole('button', { name: 'Asignármelo' });
    if (fromActions) await user.click(fromActions);
    await waitFor(() => {
      expect(patches).toEqual([{ assigneeId: 1 }]);
    });
    expect(await screen.findByText('Te has asignado el ticket.')).toBeInTheDocument();
    expect(await screen.findByRole('button', { name: 'Empezar a trabajar' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Asignármelo' })).not.toBeInTheDocument();

    await user.type(screen.getByLabelText('Comentario'), 'Revisar el fusor.');
    await user.click(screen.getByLabelText('Nota interna (solo la ve el soporte)'));
    await user.click(screen.getByRole('button', { name: 'Enviar' }));

    await waitFor(() => {
      expect(comment).toEqual({ body: 'Revisar el fusor.', internal: true });
    });
    const note = await screen.findByRole('article', { name: 'Nota interna' });
    expect(within(note).getByText('Revisar el fusor.')).toBeInTheDocument();
  });

  it('muestra la línea de tiempo con los cambios traducidos', async () => {
    mockSession('user');
    serveTicket(
      makeTicket({
        activity: [
          { kind: 'change', id: 1, author: { id: 1, name: 'Persona Usuario' }, field: 'created', oldValue: null, newValue: 'new', createdAt: '2026-12-21T09:00:00Z' },
          { kind: 'change', id: 2, author: { id: 5, name: 'Teresa' }, field: 'status', oldValue: 'assigned', newValue: 'in_progress', createdAt: '2026-12-21T09:10:00Z' },
          { kind: 'change', id: 3, author: { id: 5, name: 'Teresa' }, field: 'priority', oldValue: 'P3', newValue: 'P1', createdAt: '2026-12-21T09:11:00Z' },
          { kind: 'comment', id: 4, author: { id: 5, name: 'Teresa' }, body: '¿Puedes reiniciarla?', internal: false, createdAt: '2026-12-21T09:12:00Z' },
        ],
      }),
    );
    renderApp('/tickets/42');

    const activity = await screen.findByRole('region', { name: 'Actividad' });
    expect(within(activity).getByText(/abrió el ticket/)).toBeInTheDocument();
    expect(within(activity).getByText(/cambió el estado: Asignado →/)).toBeInTheDocument();
    expect(within(activity).getByText('En curso')).toBeInTheDocument();
    expect(within(activity).getByText(/cambió la prioridad: Media →/)).toBeInTheDocument();
    expect(within(activity).getByRole('article', { name: 'Comentario' })).toHaveTextContent('¿Puedes reiniciarla?');
  });

  it('sube un adjunto y rechaza en el navegador los que superan 10 MB o no tienen un tipo admitido', async () => {
    mockSession('user');
    serveTicket(makeTicket());
    const uploads: string[] = [];
    server.use(
      http.post('/api/v1/tickets/42/attachments', async ({ request }) => {
        const file = (await request.formData()).get('file');
        // jsdom no conserva el nombre al serializar FormData hacia MSW (undici); el nombre
        // real lo comprueban las pruebas end-to-end. Aquí basta con que llegue un archivo.
        uploads.push(typeof file === 'object' && file !== null ? 'archivo' : 'sin archivo');
        return HttpResponse.json(
          {
            data: makeTicket({
              attachments: [{ id: 3, name: 'captura.png', mime: 'image/png', size: 2048, uploadedBy: { id: 1, name: 'Persona Usuario' }, createdAt: '2026-12-21T11:00:00Z' }],
            }),
          },
          { status: 201 },
        );
      }),
    );
    renderApp('/tickets/42');

    const input = await screen.findByLabelText('Adjuntar archivo');
    const big = new File(['x'], 'enorme.zip');
    Object.defineProperty(big, 'size', { value: 10 * 1024 * 1024 + 1 });
    fireEvent.change(input, { target: { files: [big] } });
    expect(await screen.findByText('El archivo supera el tamaño máximo de 10 MB.')).toBeInTheDocument();
    expect(uploads).toEqual([]);

    expect(input).toHaveAttribute('accept', expect.stringContaining('.pdf') as string);
    expect(input.getAttribute('accept')).not.toContain('.exe');
    fireEvent.change(input, { target: { files: [new File(['MZ'], 'programa.exe')] } });
    expect(await screen.findByText(/^Tipo de archivo no permitido/)).toBeInTheDocument();
    fireEvent.change(input, { target: { files: [new File(['x'], 'sin-extension')] } });
    expect(uploads).toEqual([]);

    fireEvent.change(input, { target: { files: [new File(['png'], 'captura.png', { type: 'image/png' })] } });

    const link = await screen.findByRole('link', { name: 'captura.png' });
    expect(link).toHaveAttribute('href', '/api/v1/tickets/42/attachments/3');
    expect(uploads).toEqual(['archivo']);
    expect(screen.getByText(/2 KB/)).toBeInTheDocument();
  });

  it('informa si el ticket no existe o no es accesible', async () => {
    mockSession('user');
    server.use(
      http.get('/api/v1/tickets/99', () => HttpResponse.json({ error: { code: 'not_found', message: 'Ticket no encontrado.' } }, { status: 404 })),
    );
    renderApp('/tickets/99');

    expect(await screen.findByRole('heading', { level: 1, name: 'Ticket no disponible' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Ir a los tickets' })).toHaveAttribute('href', '/tickets');
    await waitFor(() => {
      expect(document.title).toBe('Ticket no disponible · LEVIAIR');
    });
  });
});

describe('Categorías', () => {
  it('el administrador crea una categoría con grupo por defecto', async () => {
    mockSession('admin');
    let sent: unknown = null;
    server.use(
      http.get('/api/v1/support-groups', () => HttpResponse.json({ data: [{ id: 10, name: 'Soporte N1', description: null, memberCount: 2 }] })),
      http.get('/api/v1/ticket-categories', () =>
        HttpResponse.json({ data: [{ id: 3, name: 'Hardware', description: null, defaultGroup: null, isActive: true, ticketCount: 4 }] }),
      ),
      http.post('/api/v1/ticket-categories', async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({ data: { id: 5 } }, { status: 201 });
      }),
    );
    const user = userEvent.setup();
    renderApp('/categorias');

    expect(await screen.findByText(/Tickets: 4/)).toBeInTheDocument();
    await user.type(screen.getAllByLabelText('Nombre')[0] as HTMLElement, 'Telefonía');
    await user.selectOptions(screen.getAllByLabelText('Grupo por defecto')[0] as HTMLElement, '10');
    await user.click(screen.getByRole('button', { name: 'Crear' }));

    await waitFor(() => {
      expect(sent).toEqual({ name: 'Telefonía', description: null, defaultGroupId: 10, isActive: true });
    });
    expect(await screen.findByText('Categoría creada.')).toBeInTheDocument();
  });

  it('pide confirmación antes de eliminar', async () => {
    mockSession('admin');
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
    server.use(
      http.get('/api/v1/support-groups', () => HttpResponse.json({ data: [] })),
      http.get('/api/v1/ticket-categories', () =>
        HttpResponse.json({ data: [{ id: 3, name: 'Hardware', description: null, defaultGroup: null, isActive: true, ticketCount: 0 }] }),
      ),
    );
    const user = userEvent.setup();
    renderApp('/categorias');

    await user.click(await screen.findByRole('button', { name: 'Eliminar Hardware' }));

    expect(confirm).toHaveBeenCalledWith('¿Eliminar la categoría «Hardware»?');
  });

  it('un usuario sin permiso ve la página de acceso denegado', async () => {
    mockSession('technician');
    renderApp('/categorias');

    expect(await screen.findByRole('heading', { name: 'Acceso denegado' })).toBeInTheDocument();
  });
});

describe('SLA y bandejas', () => {
  it('las bandejas muestran sus contadores y filtran por SLA', async () => {
    mockSession('supervisor');
    const requests: string[] = [];
    server.use(
      http.get('/api/v1/tickets/queues', () => HttpResponse.json({ data: { mine: 2, unassigned: 5, atRisk: 1, breached: 3 } })),
      http.get('/api/v1/tickets', ({ request }) => {
        requests.push(new URL(request.url).search);
        return listResponse([
          makeSummary({
            sla: {
              state: 'breached',
              response: { dueAt: '2026-12-21T13:00:00Z', state: 'breached', respondedAt: null },
              resolution: { dueAt: '2026-12-22T09:00:00Z', state: 'on_track', pausedSince: null },
              targets: { responseMinutes: 240, resolutionMinutes: 1440 },
            },
          }),
        ]);
      }),
    );
    const user = userEvent.setup();
    renderApp('/tickets');

    const breached = await screen.findByRole('button', { name: /^SLA incumplido\W+3 tickets$/ });
    expect(screen.getByRole('button', { name: /^Asignados a mí\W+2 tickets$/ })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /^SLA en riesgo\W+1 ticket$/ })).toBeInTheDocument();
    expect(await screen.findByText('Incumplido')).toBeInTheDocument();

    await user.click(breached);
    await waitFor(() => {
      expect(requests.at(-1)).toBe('?sla=breached&status=open&page=1');
    });

    // Quien ve todos los tickets no limita «Sin asignar» a sus grupos.
    await user.click(screen.getByRole('button', { name: /^Sin asignar/ }));
    await waitFor(() => {
      expect(requests.at(-1)).toBe('?assignee=none&status=open&page=1');
    });

    await user.selectOptions(screen.getByLabelText('Orden'), 'due');
    await waitFor(() => {
      expect(requests.at(-1)).toBe('?assignee=none&status=open&sort=due&page=1');
    });
  });

  it('la ficha muestra al soporte el seguimiento SLA y permite cambiar impacto y urgencia', async () => {
    mockSession('technician');
    const staffAllowed = { edit: true, classify: true, changeGroup: false, statuses: [], comment: true, internalNotes: true, upload: true, linkAssets: false };
    serveTicket(
      makeTicket({
        allowed: staffAllowed,
        sla: {
          state: 'paused',
          response: { dueAt: '2026-12-21T13:00:00Z', state: 'met', respondedAt: '2026-12-21T09:30:00Z' },
          resolution: { dueAt: '2026-12-22T09:00:00Z', state: 'paused', pausedSince: '2026-12-21T10:00:00Z' },
          targets: { responseMinutes: 240, resolutionMinutes: 1440 },
        },
      }),
    );
    const patches: unknown[] = [];
    server.use(
      http.get('/api/v1/tickets/catalog', () => HttpResponse.json({ data: catalog })),
      http.get('/api/v1/tickets/assignees', () => HttpResponse.json({ data: [] })),
      http.patch('/api/v1/tickets/42', async ({ request }) => {
        patches.push(await request.json());
        return HttpResponse.json({ data: makeTicket({ allowed: staffAllowed, impact: 'high', priority: { code: 'P2', name: 'Alta' } }) });
      }),
    );
    const user = userEvent.setup();
    renderApp('/tickets/42');

    const panel = await screen.findByRole('region', { name: 'SLA' });
    expect(within(panel).getByText('Primera respuesta')).toBeInTheDocument();
    expect(within(panel).getAllByText('En pausa').length).toBeGreaterThan(0);
    expect(within(panel).getByText('Cumplido')).toBeInTheDocument();
    expect(within(panel).getByText(/Objetivo: respuesta en 4 h y resolución en 1 día/)).toBeInTheDocument();

    await user.selectOptions(screen.getByLabelText('Impacto'), 'high');
    await waitFor(() => {
      expect(patches).toEqual([{ impact: 'high' }]);
    });
  });

  it('el solicitante no ve el SLA ni las bandejas', async () => {
    mockSession('user');
    serveTicket(makeTicket());
    renderApp('/tickets/42');

    expect(await screen.findByRole('heading', { name: 'La impresora no imprime' })).toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'SLA' })).not.toBeInTheDocument();
    expect(screen.queryByLabelText('Impacto')).not.toBeInTheDocument();
  });
});
