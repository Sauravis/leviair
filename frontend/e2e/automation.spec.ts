import { expect, test } from '@playwright/test';

import { ACCOUNTS, login } from './support';

/** Correos que el worker ha entregado a Mailpit (mismo entorno Docker). */
async function mailpitSubjects(request: import('@playwright/test').APIRequestContext, to: string): Promise<string[]> {
  const response = await request.get(`http://mailpit:8025/api/v1/search?query=${encodeURIComponent(`to:${to}`)}`);
  if (!response.ok()) return [];
  const body = (await response.json()) as { messages: { Subject: string }[] };
  return body.messages.map((message) => message.Subject);
}

const ACCOUNT_BY_NAME: Record<string, string> = {
  'Sergio Supervisor': ACCOUNTS.supervisor,
  'Teresa Técnica': ACCOUNTS.technician,
};

test('reparto automático, notificación interna y correo enviado por el worker', async ({ page, browser }) => {
  const title = `Sin cobertura wifi ${Date.now()}`;

  await login(page, ACCOUNTS.user);
  await page.goto('/tickets/nuevo');
  await page.getByLabel('Categoría').selectOption({ label: 'Red y conectividad — Wifi, VPN, cableado e Internet' });
  await page.getByLabel('Título').fill(title);
  await page.getByLabel('Descripción').fill('En la sala 3 no llega la wifi desde esta mañana.');
  await page.getByRole('button', { name: 'Abrir ticket' }).click();

  // «Redes y Comunicaciones» reparte automáticamente: el ticket llega ya asignado.
  await expect(page.getByText('Asignado', { exact: true }).first()).toBeVisible();
  const assigneeCell = page.locator('dd').filter({ hasText: /^(Sergio Supervisor|Teresa Técnica)$/ });
  await expect(assigneeCell).toBeVisible();
  const account = ACCOUNT_BY_NAME[(await assigneeCell.textContent()) ?? ''];
  expect(account).toBeDefined();
  if (!account) return;

  // El responsable lo ve en su campana y en la página de notificaciones.
  const context = await browser.newContext();
  const staff = await context.newPage();
  await login(staff, account);
  await expect(staff.getByRole('complementary').getByRole('link', { name: /^Notificaciones: \d+ sin leer$/ })).toBeVisible();
  await staff.goto('/notificaciones');
  const item = staff.getByRole('listitem').filter({ hasText: 'te ha sido asignado' }).filter({ hasText: title });
  await expect(item).toBeVisible();
  await item.getByRole('button', { name: 'Marcar como leída' }).click();
  await expect(item.getByRole('button', { name: 'Marcar como leída' })).toHaveCount(0);

  // El worker de Docker envía el correo en segundo plano.
  await expect
    .poll(async () => (await mailpitSubjects(staff.request, account)).some((subject) => subject.includes('te ha sido asignado')), { timeout: 20_000 })
    .toBe(true);
  await context.close();
});

test('la respuesta del solicitante reactiva un ticket pendiente', async ({ page, browser }) => {
  const title = `Pantalla parpadea ${Date.now()}`;

  await login(page, ACCOUNTS.user);
  await page.goto('/tickets/nuevo');
  await page.getByLabel('Categoría').selectOption({ label: 'Hardware — Equipos, periféricos e impresoras' });
  await page.getByLabel('Título').fill(title);
  await page.getByLabel('Descripción').fill('La pantalla parpadea al mover ventanas.');
  await page.getByRole('button', { name: 'Abrir ticket' }).click();
  await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
  const path = new URL(page.url()).pathname;

  const context = await browser.newContext();
  const technician = await context.newPage();
  await login(technician, ACCOUNTS.technician);
  await technician.goto(path);
  // El primero es el del panel de acciones, justo bajo la cabecera; el otro está junto al responsable.
  await technician.getByRole('button', { name: 'Asignármelo' }).first().click();
  await expect(technician.getByText('Te has asignado el ticket.')).toBeVisible();
  await technician.getByRole('textbox', { name: 'Comentario' }).fill('¿Ocurre también con otro monitor?');
  await technician.getByRole('button', { name: 'Enviar' }).click();
  await expect(technician.getByText('Comentario añadido.')).toBeVisible();
  await technician.getByRole('button', { name: 'Marcar pendiente' }).click();
  await expect(technician.getByText('Pendiente', { exact: true }).first()).toBeVisible();
  await expect(technician.getByRole('region', { name: 'SLA' })).toContainText('En pausa');

  await page.goto(path);
  await page.getByRole('textbox', { name: 'Comentario' }).fill('Sí, también con otro monitor.');
  await page.getByRole('button', { name: 'Enviar' }).click();
  await expect(page.getByText('En curso', { exact: true }).first()).toBeVisible();

  await technician.reload();
  await expect(technician.getByText('En curso', { exact: true }).first()).toBeVisible();
  await expect(technician.getByRole('region', { name: 'SLA' })).not.toContainText('En pausa desde');
  await context.close();
});

test('la supervisión ve las bandejas SLA y la administración las políticas', async ({ page }) => {
  await login(page, ACCOUNTS.supervisor);
  await page.goto('/tickets');

  // Los datos de demostración incluyen un ticket con el SLA de resolución incumplido.
  const breached = page.getByRole('button', { name: /^SLA incumplido/ });
  await expect(breached).toContainText(/[1-9]/);
  await breached.click();
  const row = page.getByRole('row').filter({ hasText: 'Acceso a la carpeta compartida de Cierre contable' });
  await expect(row).toContainText('Incumplido');
  await row.getByRole('link').click();
  await expect(page.getByRole('region', { name: 'SLA' })).toContainText('Incumplido');

  await page.goto('/sla');
  await expect(page.getByText('Solo la administración puede cambiar los objetivos.')).toBeVisible();
  // Con sesión y token CSRF válidos, la API rechaza el cambio por falta de permiso.
  const { data } = (await (await page.request.get('/api/v1/auth/me')).json()) as { data: { csrfToken: string } };
  const denied = await page.request.patch('/api/v1/sla/policies/P3', {
    data: { responseMinutes: 60, resolutionMinutes: 600 },
    headers: { 'X-CSRF-Token': data.csrfToken },
  });
  expect(denied.status()).toBe(403);
  expect(((await denied.json()) as { error: { code: string } }).error.code).toBe('forbidden');
});
