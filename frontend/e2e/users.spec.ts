import { expect, test } from '@playwright/test';

import { ACCOUNTS, login } from './support';

test.describe('Permisos por rol', () => {
  test('un usuario final no ve ni puede abrir la gestión de usuarios', async ({ page }) => {
    await login(page, ACCOUNTS.user);
    const nav = page.getByRole('complementary').getByRole('navigation', { name: 'Principal' });
    await expect(nav.getByRole('link')).toHaveText(['Inicio', 'Tickets', 'Mis equipos', 'Notificaciones', 'Mi cuenta']);

    await page.goto('/usuarios');
    await expect(page.getByRole('heading', { name: 'Acceso denegado' })).toBeVisible();

    // La API también lo impide, no solo la interfaz.
    const response = await page.request.get('/api/v1/users');
    expect(response.status()).toBe(403);
  });

  test('un supervisor consulta usuarios en modo lectura', async ({ page }) => {
    await login(page, ACCOUNTS.supervisor);
    await page.getByRole('complementary').getByRole('link', { name: 'Usuarios' }).click();

    await expect(page.getByRole('heading', { level: 1, name: 'Usuarios' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Nuevo usuario' })).toHaveCount(0);

    await page.getByRole('link', { name: 'Teresa Técnica' }).click();
    await expect(page.getByRole('heading', { name: 'Detalle del usuario' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Guardar' })).toHaveCount(0);
  });
});

test('un administrador da de alta un técnico que después puede iniciar sesión', async ({ page, browser }) => {
  const email = `e2e.${Date.now()}@leviair.local`;
  const password = 'Contrasena.E2E.Segura';

  await login(page, ACCOUNTS.admin);
  await page.goto('/usuarios/nuevo');
  await page.getByLabel('Nombre completo').fill('Técnica E2E');
  await page.getByLabel('Correo electrónico').fill(email);
  await page.getByLabel('Rol').selectOption('technician');
  await page.getByLabel(/Departamento/).selectOption({ label: 'Sistemas' });
  await page.getByLabel('Soporte N2').check();
  await page.getByLabel('Contraseña inicial').fill(password);
  await page.getByRole('button', { name: 'Crear' }).click();

  await expect(page.getByText('Usuario creado correctamente.')).toBeVisible();
  await expect(page.getByRole('heading', { level: 1, name: 'Técnica E2E' })).toBeVisible();

  // Nueva sesión independiente (otro contexto, sin cookies del administrador).
  const context = await browser.newContext();
  const newcomer = await context.newPage();
  await login(newcomer, email, password);
  await expect(newcomer.getByText('Has iniciado sesión como Técnico.')).toBeVisible();
  // El inicio carga su resumen en paralelo. Se espera a que termine: una de esas peticiones,
  // atendida justo después de la desactivación, cerraría la sesión antes de la comprobación de abajo.
  await expect(newcomer.getByText('No tienes tickets asignados abiertos.')).toBeVisible();
  await newcomer.waitForLoadState('networkidle');

  // Si el administrador la desactiva, su sesión deja de ser válida.
  await page.getByLabel('Cuenta activa').uncheck();
  await page.getByRole('button', { name: 'Guardar' }).click();
  await expect(page.getByText('Cambios guardados.')).toBeVisible();

  const me = await newcomer.request.get('/api/v1/auth/me');
  expect(me.status()).toBe(401);
  expect((await me.json()) as unknown).toMatchObject({ error: { code: 'session_expired' } });

  await newcomer.reload();
  await expect(newcomer.getByRole('heading', { name: 'Inicia sesión' })).toBeVisible();
  await context.close();
});
