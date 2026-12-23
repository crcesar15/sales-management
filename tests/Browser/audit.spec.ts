import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { login } from './helpers';

for (const theme of ['light', 'dark'] as const) {
  test(`report accessibility findings on the ${theme} list and editor`, async ({ page }, testInfo) => {
    await page.setViewportSize(theme === 'light' ? { width: 1280, height: 900 } : { width: 390, height: 844 });
    await login(page);
    const root = page.locator('html');
    await expect(root).toHaveClass(/\bapp-dark\b/);
    if (theme === 'light') {
      await root.evaluate(element => element.classList.remove('app-dark'));
      await expect(root).not.toHaveClass(/\bapp-dark\b/);
    }

    const list = await new AxeBuilder({ page }).analyze();
    await page.getByRole('button', { name: /^Agregar unidad de medida$/i }).click();
    await expect(page.getByRole('dialog').getByRole('textbox', { name: /Nombre/ })).toBeVisible();
    // PrimeVue makes the editor visible before its opacity transition finishes.
    await expect(page.getByRole('dialog')).toHaveCSS('opacity', '1');
    const dialog = await new AxeBuilder({ page }).analyze();
    const findings = { list: list.violations, dialog: dialog.violations };
    await testInfo.attach('axe-violations.json', { body: JSON.stringify(findings, null, 2), contentType: 'application/json' });
    console.log(JSON.stringify(findings, null, 2));
    const serious = [...list.violations, ...dialog.violations].filter(violation => ['serious', 'critical'].includes(violation.impact ?? ''));
    expect(serious, 'Serious and critical accessibility findings remain visible; no waivers.').toEqual([]);
  });
}
