import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn } from '../helpers';

for (const theme of ['light', 'dark']) {
  for (const width of [390, 768, 1024, 1440]) {
    test(`settings reflow and accessibility at ${width} in ${theme}`, async ({ page }, testInfo) => {
      await page.setViewportSize({ width, height: width === 768 ? 1024 : 900 });
      await signIn(page);
      await page.goto('/settings');
      await page.locator('html').evaluate((root, dark) => root.classList.toggle('app-dark', dark), theme === 'dark');
      await expect.soft(page.getByRole('heading', { level: 1, name: 'Configuraciones' })).toBeVisible();
      const save = page.getByRole('button', { name: 'Guardar', exact: true });
      const audit = async (state: string) => {
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        if (width !== 390 && width !== 1440) return;
        await page.screenshot({ path: testInfo.outputPath(`${state}.png`), fullPage: true, animations: 'disabled' });
        const { violations } = await new AxeBuilder({ page }).include(state === 'dialog' ? '[role="dialog"]' : '[role="tablist"], [role="tabpanel"]:not([hidden])').analyze();
        expect.soft(violations.filter(v => ['serious', 'critical'].includes(v.impact ?? '')).map(v => [v.id, v.nodes.map(n => n.target)])).toEqual([]);
      };

      for (const name of ['General', 'Impuestos', 'Finanzas']) {
        const tab = page.getByRole('tab', { name, exact: true });
        await tab.click();
        await expect(tab).toHaveAttribute('aria-selected', 'true');
        await expect(save).toBeVisible();
        const dimensions = await save.evaluate(button => ({
          height: button.clientHeight + button.clientTop * 2,
          width: button.getBoundingClientRect().width,
          row: button.parentElement?.clientWidth ?? Number.NaN,
        }));
        expect.soft(dimensions.height).toBeGreaterThanOrEqual(48);
        const columns = dimensions.row >= 896 ? 3 : dimensions.row >= 576 ? 2 : 1;
        expect.soft(Math.abs(dimensions.width - dimensions.row / columns)).toBeLessThan(1);
        if (name === 'Impuestos') {
          await expect(page.getByRole('spinbutton', { name: 'Tasa de Impuesto (%)' })).toHaveAccessibleDescription('Se aplica a las ventas nuevas.');
        }
        await audit(name);
      }

      if (width === 1440) {
        await page.getByRole('button', { name: 'Contraer barra lateral' }).click();
        await expect(page.getByRole('button', { name: 'Expandir barra lateral' })).toBeVisible();
        await expect(save).toHaveCSS('min-height', '48px');
        expect(await save.evaluate(button => Math.abs(button.getBoundingClientRect().width * 3 - (button.parentElement?.clientWidth ?? Number.NaN)))).toBeLessThan(1);
      }
      await page.getByRole('tab', { name: 'General' }).click();
      const zone = page.getByRole('combobox', { name: 'Zona Horaria', exact: true });
      await zone.click();
      await page.getByRole('option', { name: 'Europe/Madrid', exact: true }).click();
      await save.click();
      const dialog = page.getByRole('dialog');
      await expect(dialog).toHaveCSS('opacity', '1');
      await expect(dialog.getByRole('button', { name: 'Cancelar' })).toBeFocused();
      await audit('dialog');
      await page.keyboard.press('Escape');
      await expect(save).toBeFocused();
      await expect(zone).toContainText('Europe/Madrid');
    });
  }
}

for (const [tab, path, payload] of [
  ['Impuestos', '/settings/tax', { tax_rate: 0 }],
  ['Finanzas', '/settings/finance', { currency: 'USD', currency_symbol: '$', decimal_precision: 2 }],
] as const) {
  test(`settings saves only the ${tab} form`, async ({ page }) => {
    await signIn(page);
    await page.goto('/settings');
    await page.getByRole('tab', { name: tab }).click();
    const update = page.waitForResponse(response => response.request().method() === 'PUT');
    await page.getByRole('button', { name: 'Guardar', exact: true }).click();
    const response = await update;
    expect(new URL(response.url()).pathname).toBe(path);
    expect(response.request().postDataJSON()).toEqual(payload);
    expect(response.status()).toBe(303);
    await expect(page.getByText('Configuraciones guardadas exitosamente', { exact: true })).toBeVisible();
  });
}

test('settings keeps the compact heading visible when scrolling to Save', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 640 });
  await signIn(page);
  await page.goto('/settings');
  const heading = page.getByRole('heading', { level: 1, name: 'Configuraciones' });
  await expect(heading).toHaveCount(1);
  await page.getByRole('button', { name: 'Guardar', exact: true }).scrollIntoViewIfNeeded();
  await expect.soft(heading).toBeInViewport();
  await expect(heading).toHaveCSS('font-size', '20px');
});

test('settings returns focus to the rejected currency symbol after switching tabs', async ({ page }) => {
  await signIn(page);
  await page.goto('/settings');
  await page.getByRole('tab', { name: 'Finanzas' }).click();
  const symbol = page.getByRole('textbox', { name: 'Símbolo de Moneda' });
  await symbol.fill('   ');
  const general = page.getByRole('tab', { name: 'General' });
  await page.route('**/settings/finance', async route => {
    await general.click();
    await expect(general).toHaveAttribute('aria-selected', 'true');
    await route.fallback();
  });
  const update = page.waitForResponse(response => response.request().method() === 'PUT');
  await page.getByRole('button', { name: 'Guardar', exact: true }).click();
  expect((await update).status()).toBe(303);
  await expect(page.getByRole('tab', { name: 'Finanzas' })).toHaveAttribute('aria-selected', 'true');
  await expect(symbol).toBeFocused();
  await expect(symbol).toHaveValue('   ');
  await expect(symbol).toHaveAttribute('aria-invalid', 'true');
  await expect(symbol).toHaveAccessibleDescription(/\S/);
  await expect(page.getByText('Hay 1 campo pendiente de completar', { exact: true })).toHaveCount(1);
  await page.reload();
  await page.getByRole('tab', { name: 'Finanzas' }).click();
  await expect(symbol).toHaveValue('$');
});

for (const [tab, field, role] of [
  ['General', 'Nombre del Negocio', 'textbox'],
  ['Impuestos', 'Tasa de Impuesto (%)', 'spinbutton'],
  ['Finanzas', 'Símbolo de Moneda', 'textbox'],
] as const) {
  test(`settings focuses the invalid field in ${tab} and keeps its draft`, async ({ page }) => {
    await signIn(page);
    await page.goto('/settings');
    await page.getByRole('tab', { name: tab, exact: true }).click();
    const input = page.getByRole(role, { name: field, exact: true });
    await expect(input).toHaveAttribute('aria-required', 'true');
    await input.press('ControlOrMeta+a');
    await input.press('Backspace');
    await page.getByRole('button', { name: 'Guardar', exact: true }).click();
    await expect(input).toBeFocused();
    await expect(input).toHaveAttribute('aria-invalid', 'true');
    await expect(input).toHaveAttribute('aria-describedby', /-error/);
    await expect(page.getByText('Hay 1 campo pendiente de completar', { exact: true })).toHaveCount(1);
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(input).toHaveValue('');
    await expect(input).toBeFocused();
  });
}
