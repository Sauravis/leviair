import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it, vi } from 'vitest';

import type { Ticket } from '@/features/tickets/api';
import { renderApp } from '@/test/render';
import { mockSession, server } from '@/test/server';

import type { Asset, AssetCatalog, AssetSummary, CatalogItem, MyAsset } from './api';

const catalog: AssetCatalog = {
  types: ['laptop', 'desktop', 'monitor', 'printer', 'phone', 'server', 'peripheral', 'other'],
  statuses: ['available', 'assigned', 'in_repair', 'retired'],
  categories: [{ id: 1, name: 'Movilidad' }],
  locations: [
    { id: 5, name: 'Planta 2' },
    { id: 6, name: 'Almacén' },
  ],
};

function makeSummary(overrides: Partial<AssetSummary> = {}): AssetSummary {
  return {
    id: 7,
    code: 'POR-0001',
    serialNumber: 'PF4XK2L9',
    type: 'laptop',
    category: { id: 1, name: 'Movilidad' },
    manufacturer: 'Lenovo',
    model: 'ThinkPad T14',
    status: 'available',
    location: { id: 5, name: 'Planta 2' },
    assignee: null,
    warrantyEnd: '2029-03-12',
    updatedAt: '2026-12-20T10:00:00Z',
    ...overrides,
  };
}

function makeAsset(overrides: Partial<Asset> = {}): Asset {
  return {
    ...makeSummary(),
    description: null,
    purchaseDate: '2026-03-12',
    supplier: 'Distribuciones del Norte',
    cost: 1249.5,
    notes: null,
    assignedAt: null,
    createdBy: { id: 4, name: 'Ana Administradora' },
    createdAt: '2026-12-20T10:00:00Z',
    retiredAt: null,
    assignments: [],
    history: [{ id: 1, author: { id: 4, name: 'Ana Administradora' }, field: 'created', oldValue: null, newValue: 'available', createdAt: '2026-12-20T10:00:00Z' }],
    tickets: [],
    allowed: { edit: true, assign: true, return: false, statuses: ['in_repair', 'retired'] },
    ...overrides,
  };
}

function serveAsset(asset: Asset) {
  server.use(
    http.get('/api/v1/assets/catalog', () => HttpResponse.json({ data: catalog })),
    http.get(`/api/v1/assets/${asset.id}`, () => HttpResponse.json({ data: asset })),
  );
}

describe('Inventario', () => {
  it('lista los activos y filtra por estado desde la URL', async () => {
    mockSession('technician');
    const queries: string[] = [];
    server.use(
      http.get('/api/v1/assets/catalog', () => HttpResponse.json({ data: catalog })),
      http.get('/api/v1/assets', ({ request }) => {
        queries.push(new URL(request.url).search);
        return HttpResponse.json({ data: [makeSummary({ status: 'assigned', assignee: { id: 1, name: 'Ulises' } })], meta: { page: 1, perPage: 20, total: 1, totalPages: 1 } });
      }),
    );
    const user = userEvent.setup();
    renderApp('/activos');

    const row = (await screen.findByRole('link', { name: 'Lenovo ThinkPad T14' })).closest('tr');
    expect(row).not.toBeNull();
    expect(within(row as HTMLElement).getByText('Asignado')).toBeInTheDocument();
    expect(within(row as HTMLElement).getByText('Ulises')).toBeInTheDocument();
    // El técnico no da de alta activos.
    expect(screen.queryByRole('link', { name: 'Nuevo activo' })).not.toBeInTheDocument();

    await user.selectOptions(screen.getByLabelText('Estado'), 'in_repair');
    await waitFor(() => {
      expect(queries.at(-1)).toBe('?status=in_repair&page=1');
    });
  });

  it('da de alta un activo con los datos normalizados y abre su ficha', async () => {
    mockSession('supervisor');
    let sent: unknown = null;
    serveAsset(makeAsset({ id: 9, code: 'POR-0009' }));
    server.use(
      http.post('/api/v1/assets', async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({ data: makeAsset({ id: 9, code: 'POR-0009' }) }, { status: 201 });
      }),
    );
    const user = userEvent.setup();
    renderApp('/activos/nuevo');

    await user.type(await screen.findByLabelText(/^Código de inventario/), 'por-0009');
    await user.selectOptions(screen.getByLabelText('Categoría'), '1');
    await user.type(screen.getByLabelText('Fabricante'), 'Lenovo');
    await user.type(screen.getByLabelText('Modelo'), 'ThinkPad T14');
    await user.selectOptions(screen.getByLabelText(/^Ubicación/), '6');
    await user.type(screen.getByLabelText(/^Coste/), '1249,5');
    await user.click(screen.getByRole('button', { name: 'Dar de alta' }));

    await waitFor(() => {
      expect(sent).toEqual({
        code: 'POR-0009',
        serialNumber: null,
        type: 'laptop',
        categoryId: 1,
        manufacturer: 'Lenovo',
        model: 'ThinkPad T14',
        description: null,
        locationId: 6,
        purchaseDate: null,
        supplier: null,
        cost: 1249.5,
        warrantyEnd: null,
        notes: null,
      });
    });
    expect(await screen.findByText('Activo dado de alta.')).toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 1, name: 'Lenovo ThinkPad T14' })).toBeInTheDocument();
  });

  it('valida el formulario y muestra junto al campo los errores de la API', async () => {
    mockSession('supervisor');
    server.use(
      http.get('/api/v1/assets/catalog', () => HttpResponse.json({ data: catalog })),
      http.post('/api/v1/assets', () =>
        HttpResponse.json(
          { error: { code: 'validation_error', message: 'Revisa los datos.', details: { fields: { code: 'Ya existe un activo con este código de inventario.' } } } },
          { status: 422 },
        ),
      ),
    );
    const user = userEvent.setup();
    renderApp('/activos/nuevo');

    await user.type(await screen.findByLabelText(/^Código de inventario/), 'POR 01');
    await user.click(screen.getByRole('button', { name: 'Dar de alta' }));
    expect(await screen.findByText('Usa letras, números, guiones, puntos o barras, sin espacios.')).toBeInTheDocument();
    expect(screen.getByLabelText('Fabricante')).toHaveAttribute('aria-invalid', 'true');

    await user.clear(screen.getByLabelText(/^Código de inventario/));
    await user.type(screen.getByLabelText(/^Código de inventario/), 'POR-0001');
    await user.selectOptions(screen.getByLabelText('Categoría'), '1');
    await user.type(screen.getByLabelText('Fabricante'), 'Lenovo');
    await user.type(screen.getByLabelText('Modelo'), 'T14');
    await user.click(screen.getByRole('button', { name: 'Dar de alta' }));
    expect(await screen.findByText('Ya existe un activo con este código de inventario.')).toBeInTheDocument();
  });

  it('la supervisión entrega un equipo buscando a la persona', async () => {
    mockSession('supervisor');
    let sent: unknown = null;
    serveAsset(makeAsset());
    server.use(
      http.get('/api/v1/assets/assignable-users', () => HttpResponse.json({ data: [{ id: 1, name: 'Ulises Usuario', email: 'usuario@leviair.local' }] })),
      http.post('/api/v1/assets/7/assign', async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({
          data: makeAsset({
            status: 'assigned',
            assignee: { id: 1, name: 'Ulises Usuario' },
            assignedAt: '2026-12-20T11:00:00Z',
            allowed: { edit: true, assign: true, return: true, statuses: ['in_repair'] },
          }),
        });
      }),
    );
    const user = userEvent.setup();
    renderApp('/activos/7');

    await user.click(await screen.findByRole('button', { name: 'Entregar a una persona' }));
    await user.type(screen.getByLabelText('Buscar persona'), 'Uli');
    await user.click(await screen.findByRole('button', { name: 'Elegir a Ulises Usuario' }));
    await user.type(screen.getByLabelText(/^Notas de la entrega/), 'Con cargador.');
    await user.click(screen.getByRole('button', { name: 'Registrar entrega' }));

    await waitFor(() => {
      expect(sent).toEqual({ userId: 1, notes: 'Con cargador.' });
    });
    expect(await screen.findByText('Activo entregado a Ulises Usuario.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Registrar devolución' })).toBeInTheDocument();
  });

  it('el técnico solo registra reparaciones y ve los tickets que puede consultar', async () => {
    mockSession('technician');
    let sent: unknown = null;
    // La API no entrega a un técnico el coste ni el proveedor, tampoco en el historial.
    const withoutPurchase: Asset = makeAsset({
      history: [{ id: 2, author: { id: 4, name: 'Ana Administradora' }, field: 'cost', oldValue: null, newValue: null, createdAt: '2026-12-20T11:00:00Z' }],
    });
    delete withoutPurchase.cost;
    delete withoutPurchase.supplier;
    serveAsset({
        ...withoutPurchase,
        status: 'assigned',
        assignee: { id: 1, name: 'Ulises' },
        allowed: { edit: false, assign: false, return: false, statuses: ['in_repair'] },
        tickets: [
          {
            id: 42,
            code: 'INC-000042',
            type: 'incident',
            title: 'El portátil no enciende',
            status: 'in_progress',
            priority: { code: 'P3', name: 'Media' },
            impact: 'medium',
            urgency: 'medium',
            category: { id: 3, name: 'Hardware' },
            group: null,
            assignee: null,
            requester: { id: 1, name: 'Ulises' },
            createdAt: '2026-12-20T09:00:00Z',
            updatedAt: '2026-12-20T09:00:00Z',
            resolvedAt: null,
            closedAt: null,
          },
        ],
    });
    server.use(
      http.post('/api/v1/assets/7/status', async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json({ data: makeAsset({ status: 'in_repair', allowed: { edit: false, assign: false, return: false, statuses: ['available'] } }) });
      }),
    );
    const user = userEvent.setup();
    renderApp('/activos/7');

    const tickets = await screen.findByRole('region', { name: 'Tickets relacionados' });
    expect(within(tickets).getByRole('link', { name: 'El portátil no enciende' })).toHaveAttribute('href', '/tickets/42');
    expect(screen.queryByRole('button', { name: 'Editar datos' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Entregar|Cambiar de responsable/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Retirar' })).not.toBeInTheDocument();
    expect(screen.queryByText('Proveedor')).not.toBeInTheDocument();
    expect(screen.queryByText(/Coste/)).not.toBeInTheDocument();
    expect(screen.queryByText(/→/)).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Enviar a reparación' }));
    await waitFor(() => {
      expect(sent).toEqual({ status: 'in_repair' });
    });
    expect(await screen.findByRole('button', { name: 'Dar por reparado' })).toBeInTheDocument();
  });

  it('retirar pide confirmación', async () => {
    mockSession('supervisor');
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
    let called = false;
    serveAsset(makeAsset());
    server.use(
      http.post('/api/v1/assets/7/status', () => {
        called = true;
        return HttpResponse.json({ data: makeAsset() });
      }),
    );
    const user = userEvent.setup();
    renderApp('/activos/7');

    await user.click(await screen.findByRole('button', { name: 'Retirar' }));
    expect(confirm).toHaveBeenCalledWith('¿Retirar definitivamente el activo POR-0001? Ya no admitirá cambios.');
    expect(called).toBe(false);
    confirm.mockRestore();
  });

  it('un usuario ve sus equipos pero no el inventario', async () => {
    mockSession('user');
    const mine: MyAsset[] = [
      {
        id: 7,
        code: 'POR-0001',
        serialNumber: 'PF4XK2L9',
        type: 'laptop',
        category: 'Movilidad',
        manufacturer: 'Lenovo',
        model: 'ThinkPad T14',
        status: 'assigned',
        location: { id: 5, name: 'Planta 2' },
        warrantyEnd: '2029-03-12',
        assignedAt: '2026-12-20T10:00:00Z',
      },
    ];
    server.use(http.get('/api/v1/assets/mine', () => HttpResponse.json({ data: mine })));
    renderApp('/mis-equipos');

    expect(await screen.findByRole('heading', { name: 'Lenovo ThinkPad T14' })).toBeInTheDocument();
    expect(screen.getByText('POR-0001')).toBeInTheDocument();
    expect(screen.queryByText(/Coste/)).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Inventario' })).not.toBeInTheDocument();
  });

  it('un usuario sin permiso no abre el inventario', async () => {
    mockSession('user');
    renderApp('/activos');

    expect(await screen.findByRole('heading', { name: 'Acceso denegado' })).toBeInTheDocument();
  });

  it.each([
    ['admin', true],
    ['supervisor', false],
  ] as const)('el enlace a la auditoría del activo solo aparece con audit.view (%s)', async (role, visible) => {
    mockSession(role);
    serveAsset(makeAsset());
    renderApp('/activos/7');

    await screen.findByRole('heading', { name: 'Lenovo ThinkPad T14' });
    const link = screen.queryByRole('link', { name: 'Ver auditoría' });
    if (visible) expect(link).toHaveAttribute('href', '/auditoria?entidad=asset&id=7');
    else expect(link).not.toBeInTheDocument();
  });

  it('la administración crea una ubicación', async () => {
    mockSession('admin');
    let sent: unknown = null;
    let items: CatalogItem[] = [{ id: 5, name: 'Planta 2', description: null, isActive: true, assetCount: 3 }];
    server.use(
      http.get('/api/v1/locations', () => HttpResponse.json({ data: items })),
      http.post('/api/v1/locations', async ({ request }) => {
        sent = await request.json();
        items = [...items, { id: 6, name: 'Almacén', description: 'Sótano', isActive: true, assetCount: 0 }];
        return HttpResponse.json({ data: items[1] }, { status: 201 });
      }),
    );
    const user = userEvent.setup();
    renderApp('/ubicaciones');

    expect(await screen.findByText('Activos: 3')).toBeInTheDocument();
    await user.type(screen.getAllByLabelText('Nombre')[0] as HTMLElement, 'Almacén');
    await user.type(screen.getAllByLabelText(/^Descripción/)[0] as HTMLElement, 'Sótano');
    await user.click(screen.getByRole('button', { name: 'Crear' }));

    await waitFor(() => {
      expect(sent).toEqual({ name: 'Almacén', description: 'Sótano', isActive: true });
    });
    expect(await screen.findByText('Ubicación creada.')).toBeInTheDocument();
    expect(await screen.findByText('Activos: 0')).toBeInTheDocument();
  });
});

describe('Activos en tickets', () => {
  const baseTicket: Ticket = {
    id: 42,
    code: 'INC-000042',
    type: 'incident',
    title: 'La impresora no imprime',
    status: 'in_progress',
    priority: { code: 'P3', name: 'Media' },
    impact: 'medium',
    urgency: 'medium',
    category: { id: 3, name: 'Hardware' },
    group: { id: 10, name: 'Soporte N1' },
    assignee: null,
    requester: { id: 1, name: 'Ulises', email: 'usuario@leviair.local' },
    createdBy: { id: 1, name: 'Ulises' },
    createdAt: '2026-12-20T09:00:00Z',
    updatedAt: '2026-12-20T09:00:00Z',
    resolvedAt: null,
    closedAt: null,
    description: 'Error 50.4',
    attachments: [],
    assets: [],
    activity: [],
    allowed: { edit: false, classify: true, changeGroup: false, statuses: [], comment: true, internalNotes: true, upload: true, linkAssets: true },
  };

  it('el soporte busca un activo en servicio y lo vincula al ticket', async () => {
    mockSession('technician');
    let sent: unknown = null;
    let searched = '';
    server.use(
      http.get('/api/v1/tickets/42', () => HttpResponse.json({ data: baseTicket })),
      http.get('/api/v1/tickets/catalog', () => HttpResponse.json({ data: { categories: [], priorities: [], groups: [], matrix: null } })),
      http.get('/api/v1/assets', ({ request }) => {
        searched = new URL(request.url).search;
        return HttpResponse.json({ data: [makeSummary({ id: 8, code: 'IMP-0001', type: 'printer', manufacturer: 'HP', model: 'LaserJet M507' })], meta: { page: 1, perPage: 20, total: 1, totalPages: 1 } });
      }),
      http.post('/api/v1/tickets/42/assets', async ({ request }) => {
        sent = await request.json();
        return HttpResponse.json(
          { data: { ...baseTicket, assets: [{ id: 8, code: 'IMP-0001', type: 'printer', manufacturer: 'HP', model: 'LaserJet M507', status: 'in_repair', assignee: null }] } },
          { status: 201 },
        );
      }),
    );
    const user = userEvent.setup();
    renderApp('/tickets/42');

    const panel = await screen.findByRole('region', { name: 'Activos vinculados' });
    await user.click(within(panel).getByRole('button', { name: 'Vincular activo' }));
    await user.type(within(panel).getByLabelText('Buscar en el inventario'), 'IMP');
    await user.click(await within(panel).findByRole('button', { name: 'Vincular IMP-0001' }));

    await waitFor(() => {
      expect(sent).toEqual({ assetId: 8 });
    });
    expect(searched).toBe('?search=IMP&status=in_service');
    expect(await within(panel).findByRole('link', { name: 'HP LaserJet M507' })).toHaveAttribute('href', '/activos/8');
    expect(within(panel).getByText('En reparación')).toBeInTheDocument();
    expect(within(panel).getByRole('button', { name: 'Desvincular IMP-0001' })).toBeInTheDocument();
  });

  it('el solicitante ve qué equipos tiene su ticket sin poder cambiarlos', async () => {
    mockSession('user');
    server.use(
      http.get('/api/v1/tickets/42', () =>
        HttpResponse.json({
          data: {
            ...baseTicket,
            assets: [{ id: 8, code: 'IMP-0001', type: 'printer', manufacturer: 'HP', model: 'LaserJet M507' }],
            allowed: { ...baseTicket.allowed, classify: false, internalNotes: false, linkAssets: false },
          },
        }),
      ),
    );
    renderApp('/tickets/42');

    const panel = await screen.findByRole('region', { name: 'Activos vinculados' });
    expect(within(panel).getByText('HP LaserJet M507')).toBeInTheDocument();
    expect(within(panel).queryByRole('link')).not.toBeInTheDocument();
    expect(within(panel).queryByRole('button')).not.toBeInTheDocument();
  });

  it('al abrir un ticket el usuario puede marcar sus equipos afectados', async () => {
    mockSession('user');
    let sent: Record<string, unknown> | null = null;
    server.use(
      http.get('/api/v1/tickets/catalog', () =>
        HttpResponse.json({ data: { categories: [{ id: 3, name: 'Hardware', description: null }], priorities: [], groups: [], matrix: null } }),
      ),
      http.get('/api/v1/assets/mine', () =>
        HttpResponse.json({
          data: [
            {
              id: 7,
              code: 'POR-0001',
              serialNumber: null,
              type: 'laptop',
              category: 'Movilidad',
              manufacturer: 'Lenovo',
              model: 'ThinkPad T14',
              status: 'assigned',
              location: null,
              warrantyEnd: null,
              assignedAt: null,
            },
          ],
        }),
      ),
      http.post('/api/v1/tickets', async ({ request }) => {
        sent = (await request.json()) as Record<string, unknown>;
        return HttpResponse.json({ data: { ...baseTicket, allowed: { ...baseTicket.allowed, linkAssets: false } } }, { status: 201 });
      }),
      http.get('/api/v1/tickets/42', () => HttpResponse.json({ data: baseTicket })),
    );
    const user = userEvent.setup();
    renderApp('/tickets/nuevo');

    await user.selectOptions(await screen.findByLabelText('Categoría'), '3');
    await user.type(screen.getByLabelText(/^Título/), 'No enciende');
    await user.type(screen.getByLabelText(/^Descripción/), 'Pantalla en negro.');
    await user.click(screen.getByLabelText('Lenovo ThinkPad T14 (POR-0001)'));
    await user.click(screen.getByRole('button', { name: 'Abrir ticket' }));

    await waitFor(() => {
      expect(sent?.assetIds).toEqual([7]);
    });
  });
});
