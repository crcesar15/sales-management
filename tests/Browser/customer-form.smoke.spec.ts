import { expect, test, type Page } from '@playwright/test';
import { signIn } from './helpers';

const saveButton = (page: Page) => page.getByRole('button', { name: 'Guardar', exact: true });
const taxIdField = (page: Page) => page.getByRole('textbox', { name: 'NIT/CI', exact: true });
const taxNameField = (page: Page) => page.getByRole('textbox', { name: 'Razon Social', exact: true });

for (const { channel, list, taxId: taxIdPrefix } of [
  { channel: 'Admin', list: '/customers', taxId: '620011' },
  { channel: 'POS', list: '/pos/customers', taxId: '620012' },
]) {
  for (const rule of ['Save follows the last section', 'sections stack in one column'] as const) {
    test(`${channel} customer create and edit: ${rule}`, async ({ page }) => {
      const taxId = `${taxIdPrefix}${rule === 'Save follows the last section' ? '1' : '2'}`;
      await page.setViewportSize({ width: 1440, height: 1100 });
      await signIn(page);
      await page.goto(`${list}/create`);

      const checkLayout = async () => {
        const save = saveButton(page);
        const titles = ['Información del Cliente', 'Configuración', 'Información de facturación'];
        for (const title of titles) await expect(page.getByText(title, { exact: true })).toBeVisible();
        await expect(save).toHaveCount(1);
        if (rule === 'Save follows the last section') {
          await taxNameField(page).focus();
          await page.keyboard.press('Tab');
          await expect.soft(save).toBeFocused();
          await expect(save).not.toHaveCSS('position', /^(fixed|sticky)$/);
        } else {
          const [info, configuration, tax] = await Promise.all(titles.map(title => page.getByText(title, { exact: true }).boundingBox()));
          if (!info || !configuration || !tax) throw new Error('The customer form section titles must have measurable bounds');
          expect.soft([configuration.x, tax.x]).toEqual([info.x, info.x]);
          expect.soft(configuration.y).toBeGreaterThan(info.y);
          expect.soft(tax.y).toBeGreaterThan(configuration.y);
        }
      };

      await checkLayout();
      await taxIdField(page).fill(taxId);
      await saveButton(page).click();
      await expect(taxNameField(page)).toHaveClass(/p-invalid/);
      await expect(taxIdField(page)).toHaveValue(taxId);
      await taxNameField(page).fill('Browser Layout Customer');
      await saveButton(page).click();
      await page.waitForURL(url => url.pathname === list);

      const row = page.getByRole('row').filter({ hasText: taxId });
      await row.locator('button').filter({ has: page.locator('.fa-edit') }).click();
      await expect(page.getByRole('heading', { name: 'Editar Cliente' })).toBeVisible();
      await checkLayout();
      await expect(taxNameField(page)).toHaveValue('Browser Layout Customer');
      await taxNameField(page).fill('Browser Layout Updated');
      await saveButton(page).click();
      await page.waitForURL(url => url.pathname === list);
      await expect(row.getByText('Browser Layout Updated', { exact: true })).toBeVisible();
    });
  }
}
