import { expect, test } from '@playwright/test';
import { login } from './helpers';

test('desktop list screenshot', async ({ page }) => {
  await login(page);
  await expect(page).toHaveScreenshot('measurement-units.png', {
    animations: 'disabled',
  });
});

test.describe('touch', () => {
  test.use({ isMobile: true, hasTouch: true, viewport: { width: 375, height: 812 } });

  test('mobile dark dialog screenshot', async ({ page }) => {
    await login(page);
    await page.getByRole('button', { name: /^Agregar unidad de medida$/i }).tap();
    await expect(page.getByRole('dialog').getByRole('textbox', { name: /Nombre/ })).toBeVisible();
    await expect(page).toHaveScreenshot('measurement-units-mobile-dialog.png', {
      animations: 'disabled',
    });
  });
});
