import { expect, test, type Page } from '@playwright/test';

import { ACCOUNTS, login } from './support';

const ticketPath = (page: Page) => new URL(page.url()).pathname;

test('ciclo completo: el usuario abre un ticket, la técnica lo resuelve y el usuario lo cierra', async ({ page, browser }) => {
  const title = `Monitor sin imagen ${Date.now()}`;

  // --- Usuario: abre el ticket y adjunta un archivo ---------------------------
  await login(page, ACCOUNTS.user);
  await page.getByRole('complementary').getByRole('link', { name: 'Tickets' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Mis tickets' })).toBeVisible();
  await page.getByRole('link', { name: 'Nuevo ticket' }).click();

  await page.getByLabel('Categoría').selectOption({ label: 'Hardware — Equipos, periféricos e impresoras' });
  await page.getByLabel('Título').fill(title);
  await page.getByLabel('Descripción').fill('El monitor se queda en negro al encender el equipo.');
  await page.getByRole('button', { name: 'Abrir ticket' }).click();

  await expect(page.getByText('Ticket abierto. Te avisaremos aquí de cualquier novedad.')).toBeVisible();
  await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
  await expect(page.getByText('Nuevo', { exact: true })).toBeVisible();
  const path = ticketPath(page);

  await page.getByLabel('Adjuntar archivo').setInputFiles({ name: 'diagnóstico.txt', mimeType: 'text/plain', buffer: Buffer.from('Sin señal de vídeo\n') });
  const attachment = page.getByRole('link', { name: 'diagnóstico.txt' });
  await expect(attachment).toBeVisible();
  const download = await page.request.get((await attachment.getAttribute('href')) ?? '');
  expect(download.status()).toBe(200);
  expect(download.headers()['content-disposition']).toContain("filename*=UTF-8''diagn%C3%B3stico.txt");
  expect(await download.text()).toBe('Sin señal de vídeo\n');

  // --- Técnica de N1: lo encuentra sin asignar, se lo asigna y lo resuelve ----
  const technicianContext = await browser.newContext();
  const technician = await technicianContext.newPage();
  await login(technician, ACCOUNTS.technician);
  await technician.goto('/tickets');
  await technician.getByRole('button', { name: /^Sin asignar/ }).click();
  await technician.getByRole('link', { name: title }).click();
  await expect(technician.getByRole('heading', { level: 1, name: title })).toBeVisible();

  // El primero es el del panel de acciones, justo bajo la cabecera; el otro está junto al responsable.
  await technician.getByRole('button', { name: 'Asignármelo' }).first().click();
  await expect(technician.getByText('Te has asignado el ticket.')).toBeVisible();
  await technician.getByRole('button', { name: 'Empezar a trabajar' }).click();
  await expect(technician.getByText('Estado actualizado.')).toBeVisible();

  await technician.getByRole('textbox', { name: 'Comentario' }).fill('Probable fallo del cable DisplayPort.');
  await technician.getByLabel('Nota interna (solo la ve el soporte)').check();
  await technician.getByRole('button', { name: 'Enviar' }).click();
  await expect(technician.getByRole('article', { name: 'Nota interna' })).toContainText('Probable fallo del cable DisplayPort.');

  await technician.getByRole('textbox', { name: 'Comentario' }).fill('Voy a tu puesto a revisarlo.');
  await technician.getByRole('button', { name: 'Enviar' }).click();
  await expect(technician.getByText('Comentario añadido.')).toBeVisible();

  await technician.getByRole('button', { name: 'Resolver' }).click();
  await technician.getByLabel('Cómo se ha resuelto').fill('Sustituido el cable de vídeo.');
  await technician.getByRole('button', { name: 'Resolver' }).click();
  await expect(technician.getByText('Resuelto', { exact: true }).first()).toBeVisible();
  await technicianContext.close();

  // --- Usuario: ve la respuesta pública (no la nota interna) y cierra ----------
  await page.goto(path);
  const activity = page.getByRole('region', { name: 'Actividad' });
  await expect(activity).toContainText('Voy a tu puesto a revisarlo.');
  await expect(activity).toContainText('Sustituido el cable de vídeo.');
  await expect(activity).not.toContainText('DisplayPort');
  await expect(page.getByText(/¿Se ha solucionado\?/)).toBeVisible();

  await page.getByRole('button', { name: 'Cerrar ticket' }).click();
  await expect(page.getByText('Este ticket está cerrado y ya no admite cambios.')).toBeVisible();
  await expect(page.getByRole('textbox', { name: 'Comentario' })).toHaveCount(0);

  // La API tampoco devuelve la nota interna al solicitante.
  const api = await page.request.get(`/api/v1${path}`);
  expect(JSON.stringify(await api.json())).not.toContain('DisplayPort');
});

test('un usuario solo accede a sus tickets y no a la configuración', async ({ page }) => {
  await login(page, ACCOUNTS.user);

  const list = await page.request.get('/api/v1/tickets?perPage=100');
  expect(list.status()).toBe(200);
  const { data } = (await list.json()) as { data: { requester: { name: string } }[] };
  expect(data.length).toBeGreaterThan(0);
  expect(new Set(data.map((ticket) => ticket.requester.name))).toEqual(new Set(['Ulises Usuario']));

  // El ticket de wifi lo abrió la técnica: el usuario no puede verlo (404, sin revelar que existe).
  const admin = await page.context().browser()?.newContext();
  const adminPage = await admin?.newPage();
  if (!adminPage || !admin) throw new Error('No se pudo abrir otro contexto');
  await login(adminPage, ACCOUNTS.admin);
  const all = (await (await adminPage.request.get('/api/v1/tickets?search=Cortes%20de%20wifi')).json()) as { data: { id: number }[] };
  const foreignId = all.data[0]?.id;
  expect(foreignId).toBeDefined();
  await admin.close();

  expect((await page.request.get(`/api/v1/tickets/${String(foreignId)}`)).status()).toBe(404);

  await page.goto('/categorias');
  await expect(page.getByRole('heading', { name: 'Acceso denegado' })).toBeVisible();
  expect((await page.request.get('/api/v1/ticket-categories')).status()).toBe(403);
});
