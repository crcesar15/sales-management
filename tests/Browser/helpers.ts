import { expect, type Page } from '@playwright/test';

export async function login(page: Page) {
  await page.route('**/*', async (route) => {
    const url = new URL(route.request().url());
    if (url.origin === 'http://127.0.0.1:31847') await route.continue();
    else await route.abort();
  });
  await page.goto('/login');
  await page.getByRole('textbox', { name: 'Nombre de Usuario' }).fill('browser-admin');
  await page.locator('input[type=password]').fill('password');
  await page.getByRole('button', { name: 'Iniciar Sesión' }).click();
  await page.waitForURL(url => url.pathname !== '/login');
  await page.goto('/measurement-units');
  await expect(page.getByText('Browser Metre', { exact: true })).toBeVisible();
}
