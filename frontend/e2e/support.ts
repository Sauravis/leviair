import { expect, type Page } from '@playwright/test';

/** Contraseña de las cuentas creadas por `php bin/console app:demo-reset`. */
export const DEMO_PASSWORD = 'Leviair.Demo.2026';

export const ACCOUNTS = {
  admin: 'admin@leviair.local',
  supervisor: 'supervisor@leviair.local',
  technician: 'tecnico@leviair.local',
  user: 'usuario@leviair.local',
} as const;

export async function login(page: Page, email: string, password = DEMO_PASSWORD): Promise<void> {
  await page.goto('/login');
  await page.getByLabel('Correo electrónico').fill(email);
  await page.getByLabel('Contraseña').fill(password);
  await page.getByRole('button', { name: 'Entrar' }).click();
  await expect(page.getByRole('heading', { level: 1, name: /^Hola, / })).toBeVisible();
}
