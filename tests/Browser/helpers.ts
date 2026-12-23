import { expect, type Page } from '@playwright/test';
import { browserOrigin } from './origin';

export async function restrictToBrowserOrigin(page: Page) {
  await page.route('**/*', async (route) => {
    const url = new URL(route.request().url());
    if (url.origin === browserOrigin) await route.continue();
    else await route.abort();
  });
}

export async function signIn(page: Page) {
  await restrictToBrowserOrigin(page);
  await page.goto('/login');
  await page.getByRole('textbox', { name: 'Nombre de Usuario' }).fill('browser-admin');
  await page.locator('input[type=password]').fill('password');
  await page.getByRole('button', { name: 'Iniciar Sesión' }).click();
  await page.waitForURL(url => url.pathname !== '/login');
}

export async function login(page: Page) {
  await signIn(page);
  await page.goto('/measurement-units');
  await expect(page.getByText('Browser Metre', { exact: true })).toBeVisible();
}
