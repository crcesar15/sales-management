import { expect, test } from '@playwright/test';
import { login } from './helpers';

test('desktop filters active units and opens the editor', async ({ page }) => {
  await login(page);
  await expect(page.getByText('Browser Archived', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Filtros' }).click();
  await page.getByRole('combobox').click();
  await page.getByRole('option', { name: 'Activo', exact: true }).click();
  await expect(page).toHaveURL(/status=active/);
  await expect(page.getByText('Browser Metre', { exact: true })).toBeVisible();
  await expect(page.getByText('Browser Archived', { exact: true })).toHaveCount(0);
  await page.locator('.p-button-raised').click();
  await expect(page.locator('[role=dialog] input#name')).toBeVisible();
});

test.describe('touch', () => {
  test.use({ isMobile: true, hasTouch: true, viewport: { width: 375, height: 812 } });

  test('mobile dark mode renders the list and editor', async ({ page }) => {
    await login(page);
    await expect(page.locator('html')).toHaveClass(/app-dark/);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
    await page.locator('.p-button-raised').tap();
    await expect(page.locator('[role=dialog] input#name')).toBeVisible();
  });
});
