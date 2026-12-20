import { expect, test } from '@playwright/test';

import { ACCOUNTS, login } from './support';

test('la supervisión da de alta un equipo, lo entrega y el usuario lo ve en sus equipos', async ({ page, browser }) => {
  const code = `POR-E2E-${Date.now()}`;

  await login(page, ACCOUNTS.supervisor);
  await page.goto('/activos/nuevo');
  await page.getByLabel('Código de inventario').fill(code);
  await page.getByLabel('Tipo').selectOption({ label: 'Portátil' });
  await page.getByLabel('Categoría').selectOption({ label: 'Movilidad' });
  await page.getByLabel('Fabricante').fill('Dell');
  await page.getByLabel('Modelo').fill('Latitude 5450');
  await page.getByLabel('Ubicación').selectOption({ label: 'Almacén de Sistemas' });
  await page.getByLabel('Coste (€)').fill('1099,90');
  await page.getByRole('button', { name: 'Dar de alta' }).click();

  await expect(page.getByText('Activo dado de alta.')).toBeVisible();
  await expect(page.getByRole('heading', { level: 1, name: 'Dell Latitude 5450' })).toBeVisible();
  await expect(page.getByText('Disponible', { exact: true })).toBeVisible();

  // Entrega a Ulises, en su planta.
  await page.getByRole('button', { name: 'Entregar a una persona' }).click();
  await page.getByLabel('Buscar persona').fill('Ulises');
  await page.getByRole('button', { name: 'Elegir a Ulises Usuario' }).click();
  await page.getByLabel('Notas de la entrega').fill('Con cargador y funda.');
  await page.getByLabel('Nueva ubicación').selectOption({ label: 'Oficina central · Planta 2' });
  await page.getByRole('button', { name: 'Registrar entrega' }).click();
  await expect(page.getByText('Activo entregado a Ulises Usuario.')).toBeVisible();
  await expect(page.getByText('Asignado', { exact: true }).first()).toBeVisible();
  await expect(page.getByText('Con cargador y funda.')).toBeVisible();

  // Ulises lo ve en «Mis equipos», sin el coste.
  const context = await browser.newContext();
  const user = await context.newPage();
  await login(user, ACCOUNTS.user);
  await user.getByRole('complementary').getByRole('link', { name: 'Mis equipos' }).click();
  await expect(user.getByRole('heading', { name: 'Dell Latitude 5450' })).toBeVisible();
  await expect(user.getByText(code)).toBeVisible();
  await expect(user.getByText(/1099|1\.099/)).toHaveCount(0);
  // Y no puede abrir el inventario.
  await user.goto('/activos');
  await expect(user.getByRole('heading', { name: 'Acceso denegado' })).toBeVisible();
  await context.close();

  // Devolución: vuelve a estar disponible y el historial lo recoge.
  await page.getByRole('button', { name: 'Registrar devolución' }).click();
  await page.getByRole('button', { name: 'Confirmar devolución' }).click();
  await expect(page.getByText('Devolución registrada.')).toBeVisible();
  await expect(page.getByText('Disponible', { exact: true }).first()).toBeVisible();
  await expect(page.getByText(/Devuelto a Sergio Supervisor/)).toBeVisible();
});

test('el usuario indica su portátil al abrir un ticket y el técnico lo ve en ambas fichas', async ({ page, browser }) => {
  const title = `El portátil se apaga solo ${Date.now()}`;

  await login(page, ACCOUNTS.user);
  await page.goto('/tickets/nuevo');
  await page.getByLabel('Categoría').selectOption({ label: 'Hardware — Equipos, periféricos e impresoras' });
  await page.getByLabel('Título').fill(title);
  await page.getByLabel('Descripción').fill('Se apaga a los diez minutos de uso.');
  await page.getByLabel('Lenovo ThinkPad T14 Gen 4 (POR-0001)').check();
  await page.getByRole('button', { name: 'Abrir ticket' }).click();

  const panel = page.getByRole('region', { name: 'Activos vinculados' });
  await expect(panel.getByText('Lenovo ThinkPad T14 Gen 4')).toBeVisible();
  await expect(panel.getByRole('button')).toHaveCount(0);
  const ticketUrl = page.url();

  // La técnica de N1 vincula además el monitor desde la ficha del ticket.
  const context = await browser.newContext();
  const staff = await context.newPage();
  await login(staff, ACCOUNTS.technician);
  await staff.goto(ticketUrl);
  const staffPanel = staff.getByRole('region', { name: 'Activos vinculados' });
  await staffPanel.getByRole('button', { name: 'Vincular activo' }).click();
  await staffPanel.getByLabel('Buscar en el inventario').fill('MON-0001');
  await staffPanel.getByRole('button', { name: 'Vincular MON-0001' }).click();
  await expect(staff.getByText('Activo vinculado.')).toBeVisible();
  await expect(staffPanel.getByRole('link', { name: 'Dell P2423D' })).toBeVisible();

  // Desde la ficha del activo se ve el ticket relacionado.
  await staffPanel.getByRole('link', { name: 'Lenovo ThinkPad T14 Gen 4' }).click();
  await expect(staff.getByRole('heading', { level: 1, name: 'Lenovo ThinkPad T14 Gen 4' })).toBeVisible();
  await expect(staff.getByRole('region', { name: 'Tickets relacionados' }).getByRole('link', { name: title })).toBeVisible();
  await context.close();
});

test('la administración gestiona ubicaciones y no borra las que están en uso', async ({ page }) => {
  const name = `Sala E2E ${Date.now()}`;
  page.on('dialog', (dialog) => void dialog.accept());

  await login(page, ACCOUNTS.admin);
  await page.getByRole('complementary').getByRole('link', { name: 'Ubicaciones' }).click();
  await page.getByLabel('Nombre').first().fill(name);
  await page.getByRole('button', { name: 'Crear' }).click();
  await expect(page.getByText('Ubicación creada.')).toBeVisible();

  await page.getByRole('button', { name: `Eliminar ${name}` }).click();
  await expect(page.getByText('Ubicación eliminada.')).toBeVisible();

  // Con activos no se puede eliminar: hay que desactivarla.
  await page.getByRole('button', { name: 'Eliminar Almacén de Sistemas' }).click();
  await expect(page.getByText(/tiene activos y no se puede eliminar/)).toBeVisible();
});
