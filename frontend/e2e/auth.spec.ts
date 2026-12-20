import { expect, test } from '@playwright/test';

import { ACCOUNTS, login } from './support';

test.describe('Autenticación', () => {
  test('inicia sesión, recarga la página sin perderla y cierra la sesión', async ({ page, context }) => {
    await login(page, ACCOUNTS.admin);
    await expect(page.getByText('Has iniciado sesión como Administrador.')).toBeVisible();

    const cookies = await context.cookies();
    const session = cookies.find((cookie) => cookie.name === 'leviair_dev_sid');
    expect(session?.httpOnly).toBe(true);
    expect(session?.sameSite).toBe('Lax');

    await page.reload();
    await expect(page.getByRole('heading', { level: 1, name: 'Hola, Ana Administradora' })).toBeVisible();

    await page.getByRole('complementary').getByRole('button', { name: 'Cerrar sesión' }).click();
    await expect(page.getByText('Has cerrado la sesión.')).toBeVisible();

    await page.goto('/usuarios');
    await expect(page).toHaveURL(/\/login\?redirect=%2Fusuarios/);
  });

  test('rechaza credenciales incorrectas sin revelar si la cuenta existe', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('Correo electrónico').fill(ACCOUNTS.technician);
    await page.getByLabel('Contraseña').fill('no-es-la-contraseña');
    await page.getByRole('button', { name: 'Entrar' }).click();

    await expect(page.getByRole('alert')).toContainText('no son correctos');
    await expect(page).toHaveURL(/\/login$/);
  });

  test('vuelve a la página pedida tras iniciar sesión', async ({ page }) => {
    await page.goto('/cuenta');
    await expect(page).toHaveURL(/\/login\?redirect=%2Fcuenta/);

    await page.getByLabel('Correo electrónico').fill(ACCOUNTS.user);
    await page.getByLabel('Contraseña').fill('Leviair.Demo.2026');
    await page.getByRole('button', { name: 'Entrar' }).click();

    await expect(page.getByRole('heading', { level: 1, name: 'Mi cuenta' })).toBeVisible();
    await expect(page.getByText(ACCOUNTS.user)).toBeVisible();
  });
});
