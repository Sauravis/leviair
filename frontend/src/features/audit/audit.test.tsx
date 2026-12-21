import { act, fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { describe, expect, it } from 'vitest';

import { renderApp } from '@/test/render';
import { mockSession, server } from '@/test/server';

import type { AuditCatalog, AuditEntry, AuditEntrySummary } from './api';

const catalog: AuditCatalog = {
  modules: ['auth', 'ticket', 'asset'],
  actions: [
    { code: 'auth.login', module: 'auth', entityType: 'user' },
    { code: 'auth.login_failed', module: 'auth', entityType: 'user' },
    { code: 'ticket.auto_closed', module: 'ticket', entityType: 'ticket' },
    { code: 'asset.assigned', module: 'asset', entityType: 'asset' },
  ],
  entityTypes: ['user', 'ticket', 'asset'],
  actorTypes: ['user', 'system', 'anonymous'],
};

function makeSummary(overrides: Partial<AuditEntrySummary> = {}): AuditEntrySummary {
  return {
    id: 41,
    createdAt: '2026-12-20T10:00:00Z',
    action: 'asset.assigned',
    module: 'asset',
    actorType: 'user',
    actor: { id: 4, name: 'Ana Administradora' },
    entity: { type: 'asset', id: 7, label: 'POR-0001' },
    ip: '203.0.113.9',
    ...overrides,
  };
}

const meta = (total: number) => ({ page: 1, perPage: 20, total, totalPages: Math.max(1, Math.ceil(total / 20)) });

function serveList(entries: AuditEntrySummary[], queries: string[] = []) {
  server.use(
    http.get('/api/v1/audit/catalog', () => HttpResponse.json({ data: catalog })),
    http.get('/api/v1/audit', ({ request }) => {
      queries.push(new URL(request.url).search);
      return HttpResponse.json({ data: entries, meta: meta(entries.length) });
    }),
  );
}

describe('Auditoría', () => {
  it('lista las entradas con su origen y enlaza la entidad', async () => {
    mockSession('admin');
    serveList([
      makeSummary(),
      makeSummary({ id: 40, action: 'ticket.auto_closed', module: 'ticket', actorType: 'system', actor: null, entity: { type: 'ticket', id: 3, label: 'INC-000003' }, ip: '127.0.0.1' }),
      makeSummary({ id: 39, action: 'auth.login_failed', module: 'auth', actorType: 'anonymous', actor: null, entity: null, ip: '198.51.100.2' }),
    ]);
    renderApp('/auditoria');

    const table = await screen.findByRole('table');
    const rows = within(table).getAllByRole('row').slice(1);
    expect(rows).toHaveLength(3);
    const row = (index: number) => within(rows[index] ?? table);
    expect(row(0).getByRole('link', { name: 'Activo entregado' })).toHaveAttribute('href', '/auditoria/41');
    expect(row(0).getByRole('link', { name: 'POR-0001' })).toHaveAttribute('href', '/activos/7');
    expect(row(1).getByText('Sistema')).toBeInTheDocument();
    expect(row(1).getByRole('link', { name: 'INC-000003' })).toHaveAttribute('href', '/tickets/3');
    expect(row(2).getByText('Anónimo')).toBeInTheDocument();
    expect(screen.getByText('3 resultados')).toBeInTheDocument();
  });

  it('filtra desde la URL y limita las acciones al módulo elegido', async () => {
    mockSession('admin');
    const queries: string[] = [];
    serveList([makeSummary()], queries);
    const user = userEvent.setup();
    renderApp('/auditoria?entidad=asset&id=7');

    await screen.findByRole('table');
    expect(queries.at(-1)).toBe('?entityType=asset&entityId=7&page=1');

    await user.selectOptions(screen.getByLabelText('Módulo'), 'auth');
    const actions = within(screen.getByLabelText('Acción')).getAllByRole('option').map((option) => option.textContent);
    expect(actions).toEqual(['Todas las acciones', 'Inicio de sesión', 'Inicio de sesión fallido']);

    await user.selectOptions(screen.getByLabelText('Acción'), 'auth.login_failed');
    await user.selectOptions(screen.getByLabelText('Origen'), 'anonymous');
    await waitFor(() => {
      expect(queries.at(-1)).toBe('?module=auth&action=auth.login_failed&actorType=anonymous&entityType=asset&entityId=7&page=1');
    });

    await user.click(screen.getByRole('button', { name: 'Quitar filtros' }));
    await waitFor(() => {
      expect(queries.at(-1)).toBe('?page=1');
    });
  });

  it('no pierde un filtro si cambian dos antes de volver a renderizar', async () => {
    mockSession('admin');
    const queries: string[] = [];
    serveList([makeSummary()], queries);
    renderApp('/auditoria');
    await screen.findByRole('table');

    // Como dos selecciones rápidas: el segundo cambio llega antes del nuevo render.
    act(() => {
      fireEvent.change(screen.getByLabelText('Acción'), { target: { value: 'auth.login_failed' } });
      fireEvent.change(screen.getByLabelText('Origen'), { target: { value: 'anonymous' } });
    });

    await waitFor(() => {
      expect(queries.at(-1)).toBe('?action=auth.login_failed&actorType=anonymous&page=1');
    });
  });

  it('muestra junto a cada filtro el error de validación del servidor', async () => {
    mockSession('admin');
    server.use(
      http.get('/api/v1/audit/catalog', () => HttpResponse.json({ data: catalog })),
      http.get('/api/v1/audit', () =>
        HttpResponse.json(
          { error: { code: 'validation_failed', message: 'Datos no válidos.', details: { fields: { ip: 'No es una dirección IP válida.' } } } },
          { status: 422 },
        ),
      ),
    );
    renderApp('/auditoria?ip=10.0');

    expect(await screen.findByRole('alert')).toHaveTextContent('Revisa los filtros: No es una dirección IP válida.');
    expect(screen.getByLabelText('Dirección IP')).toHaveAttribute('aria-invalid', 'true');
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
  });

  it('muestra el detalle con los valores antes y después como texto', async () => {
    mockSession('admin');
    const entry: AuditEntry = {
      ...makeSummary({ action: 'support_group.updated', module: 'support_group', entity: { type: 'support_group', id: 2, label: 'Redes' } }),
      userAgent: 'Mozilla/5.0',
      oldValues: { name: 'Sistemas', isActive: true },
      newValues: { name: '<b>Redes</b>', isActive: false, token: '[oculto]' },
      legacyAction: 'group.updated',
    };
    server.use(http.get('/api/v1/audit/41', () => HttpResponse.json({ data: entry })));
    renderApp('/auditoria/41');

    expect(await screen.findByRole('heading', { name: 'Grupo modificado' })).toBeInTheDocument();
    const rows = within(screen.getByRole('table')).getAllByRole('row');
    expect(rows.map((row) => row.textContent)).toEqual(['CampoAntesDespués', 'nameSistemas<b>Redes</b>', 'isActivetruefalse', 'token—[oculto]']);
    expect(screen.getByText('group.updated')).toBeInTheDocument();
    expect(screen.getByText('Mozilla/5.0')).toBeInTheDocument();
    // Sin ficha propia en la interfaz: el nombre no es un enlace.
    expect(screen.queryByRole('link', { name: 'Redes' })).not.toBeInTheDocument();
  });

  it('avisa si la entrada no existe', async () => {
    mockSession('admin');
    server.use(http.get('/api/v1/audit/99', () => HttpResponse.json({ error: { code: 'not_found', message: 'No encontrada.' } }, { status: 404 })));
    renderApp('/auditoria/99');

    expect(await screen.findByRole('alert')).toHaveTextContent('La entrada de auditoría no existe');
  });

  it.each(['user', 'technician', 'supervisor'] as const)('deniega el acceso al rol %s', async (role) => {
    mockSession(role);
    renderApp('/auditoria');

    expect(await screen.findByRole('heading', { name: 'Acceso denegado' })).toBeInTheDocument();
  });
});
