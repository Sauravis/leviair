import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { renderApp } from '@/test/render';
import { mockSession, server } from '@/test/server';

import type { Department, SupportGroup } from './api';

describe('Departamentos', () => {
  let departments: Department[];

  beforeEach(() => {
    mockSession('admin');
    departments = [
      { id: 1, name: 'Sistemas', userCount: 2 },
      { id: 2, name: 'Compras', userCount: 0 },
    ];
    server.use(http.get('/api/v1/departments', () => HttpResponse.json({ data: departments })));
  });

  it('crea un departamento y refresca la lista', async () => {
    server.use(
      http.post('/api/v1/departments', async ({ request }) => {
        const { name } = (await request.json()) as { name: string };
        const department = { id: 3, name, userCount: 0 };
        departments = [...departments, department];
        return HttpResponse.json({ data: department }, { status: 201 });
      }),
    );
    const user = userEvent.setup();
    renderApp('/departamentos');

    await user.type(await screen.findByLabelText('Nombre'), '  Logística ');
    await user.click(screen.getByRole('button', { name: 'Crear' }));

    expect(await screen.findByText('Departamento creado.')).toBeInTheDocument();
    expect(await screen.findByText('Logística')).toBeInTheDocument();
  });

  it('renombra un departamento en línea', async () => {
    let sent: unknown = null;
    server.use(
      http.patch('/api/v1/departments/2', async ({ request }) => {
        sent = await request.json();
        departments = departments.map((d) => (d.id === 2 ? { ...d, name: 'Compras y Logística' } : d));
        return HttpResponse.json({ data: departments[1] });
      }),
    );
    const user = userEvent.setup();
    renderApp('/departamentos');

    await user.click(await screen.findByRole('button', { name: 'Editar Compras' }));
    const list = within(screen.getByRole('list'));
    const input = list.getByLabelText('Nombre');
    await user.clear(input);
    await user.type(input, 'Compras y Logística');
    await user.click(list.getByRole('button', { name: 'Guardar' }));

    expect(await screen.findByText('Departamento actualizado.')).toBeInTheDocument();
    expect(await screen.findByText('Compras y Logística')).toBeInTheDocument();
    expect(sent).toEqual({ name: 'Compras y Logística' });
  });

  it('pide confirmación antes de eliminar y muestra el motivo si no se puede', async () => {
    server.use(
      http.delete('/api/v1/departments/1', () =>
        HttpResponse.json(
          { error: { code: 'department_in_use', message: 'El departamento tiene usuarios asignados.' } },
          { status: 409 },
        ),
      ),
    );
    const confirm = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
    const user = userEvent.setup();
    renderApp('/departamentos');

    const remove = await screen.findByRole('button', { name: 'Eliminar Sistemas' });
    await user.click(remove);
    expect(confirm).toHaveBeenCalledWith('¿Eliminar el departamento «Sistemas»?');
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();

    await user.click(remove);
    expect(await screen.findByRole('alert')).toHaveTextContent('El departamento tiene usuarios asignados.');
  });
});

describe('Grupos de soporte', () => {
  it('lista, crea y elimina grupos', async () => {
    mockSession('admin');
    let groups: SupportGroup[] = [{ id: 1, name: 'Soporte N1', description: 'Primer nivel', autoAssign: false, memberCount: 3 }];
    let created: unknown = null;
    server.use(
      http.get('/api/v1/support-groups', () => HttpResponse.json({ data: groups })),
      http.post('/api/v1/support-groups', async ({ request }) => {
        created = await request.json();
        groups = [...groups, { id: 2, name: 'Redes', description: null, autoAssign: true, memberCount: 0 }];
        return HttpResponse.json({ data: groups[1] }, { status: 201 });
      }),
      http.delete('/api/v1/support-groups/2', () => {
        groups = groups.filter((g) => g.id !== 2);
        return new HttpResponse(null, { status: 204 });
      }),
    );
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    const user = userEvent.setup();
    renderApp('/grupos');

    expect(await screen.findByText('Primer nivel')).toBeInTheDocument();
    expect(screen.getByText('Miembros: 3')).toBeInTheDocument();

    await user.type(screen.getByLabelText('Nombre'), 'Redes');
    await user.click(screen.getByLabelText('Reparto automático'));
    await user.click(screen.getByRole('button', { name: 'Crear' }));
    expect(await screen.findByText('Grupo creado.')).toBeInTheDocument();
    expect(created).toEqual({ name: 'Redes', description: null, autoAssign: true });
    expect(screen.getAllByText('Reparto automático').length).toBeGreaterThan(1);

    await user.click(await screen.findByRole('button', { name: 'Eliminar Redes' }));
    expect(await screen.findByText('Grupo eliminado.')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Eliminar Redes' })).not.toBeInTheDocument();
  });

  it('no es accesible sin el permiso de gestión de grupos', async () => {
    mockSession('supervisor');
    renderApp('/grupos');

    expect(await screen.findByRole('heading', { name: 'Acceso denegado' })).toBeInTheDocument();
  });
});
