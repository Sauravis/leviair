import { expect, test } from '@playwright/test';

import { ACCOUNTS, DEMO_PASSWORD, login } from './support';

test('la administración encuentra un inicio de sesión fallido en la auditoría y abre su detalle', async ({ page, browser }) => {
  // Un intento fallido, sin sesión, sobre una cuenta existente.
  const context = await browser.newContext();
  const anonymous = await context.newPage();
  await anonymous.goto('/login');
  await anonymous.getByLabel('Correo electrónico').fill(ACCOUNTS.user);
  await anonymous.getByLabel('Contraseña').fill(`${DEMO_PASSWORD}-mal`);
  await anonymous.getByRole('button', { name: 'Entrar' }).click();
  await expect(anonymous.getByRole('alert')).toBeVisible();
  await context.close();

  await login(page, ACCOUNTS.admin);
  await page.getByRole('complementary').getByRole('link', { name: 'Auditoría' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Auditoría' })).toBeVisible();

  await page.getByLabel('Módulo').selectOption({ label: 'Acceso' });
  await page.getByLabel('Acción').selectOption({ label: 'Inicio de sesión fallido' });
  await page.getByLabel('Origen').selectOption({ label: 'Anónimo' });
  await expect(page).toHaveURL(/modulo=auth&accion=auth\.login_failed&origen=anonymous/);

  const row = page.getByRole('row').filter({ hasText: 'Ulises Usuario' }).first();
  await expect(row).toBeVisible();
  await row.getByRole('link', { name: 'Inicio de sesión fallido' }).click();

  await expect(page.getByRole('heading', { level: 1, name: 'Inicio de sesión fallido' })).toBeVisible();
  await expect(page.getByRole('row', { name: /reason\s*wrong_password/ })).toBeVisible();
  // Nunca se guarda lo que se escribió en el formulario.
  await expect(page.getByText(ACCOUNTS.user)).toHaveCount(0);
  await expect(page.getByText(/-mal/)).toHaveCount(0);

  // Volver conserva los filtros.
  await page.getByRole('link', { name: /Volver/ }).click();
  await expect(page).toHaveURL(/accion=auth\.login_failed/);
  await expect(page.getByLabel('Acción')).toHaveValue('auth.login_failed');
});

test('la supervisión no ve la auditoría', async ({ page }) => {
  await login(page, ACCOUNTS.supervisor);
  await expect(page.getByRole('complementary').getByRole('link', { name: 'Auditoría' })).toHaveCount(0);
  await page.goto('/auditoria');
  await expect(page.getByRole('heading', { name: 'Acceso denegado' })).toBeVisible();
});
