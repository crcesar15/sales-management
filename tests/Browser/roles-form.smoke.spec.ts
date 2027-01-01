import { expect, test, type Page } from '@playwright/test';
import { signIn } from './helpers';

const save = (page: Page) => page.getByRole('button', { name: 'Guardar', exact: true });
const name = (page: Page) => page.getByRole('textbox', { name: 'Nombre', exact: true });
const filter = (page: Page) => page.getByRole('textbox', { name: 'Filtrar permisos' });
const countToast = (page: Page) => page.getByText('Hay 1 campo pendiente de completar', { exact: true });

async function openCreate(page: Page) {
  await signIn(page);
  await page.goto('/roles/create');
}

test('create keeps Save below the sections and focuses the persistent required error', async ({ page }) => {
  await openCreate(page);
  await expect(page.getByRole('heading', { level: 1, name: 'Agregar rol' })).toBeVisible();
  const members = page.getByRole('heading', { level: 2, name: 'Usuarios Asignados' });
  for (const dark of [false, true]) {
    await page.locator('html').evaluate((root, dark) => root.classList.toggle('app-dark', dark), dark);
    for (const width of [1440, 960, 390]) {
      await page.setViewportSize({ width, height: 900 });
      await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
      const footer = save(page);
      const box = (await footer.boundingBox())!;
      expect(box.y).toBeGreaterThan((await members.boundingBox())!.y);
      expect(box.height).toBeGreaterThanOrEqual(48);
      const rowWidth = await footer.evaluate(button => button.parentElement!.getBoundingClientRect().width);
      expect(Math.abs(box.width - rowWidth / (rowWidth < 576 ? 1 : rowWidth < 896 ? 2 : 3))).toBeLessThan(1);
    }
  }
  await expect(page.getByRole('button', { name: 'Volver', exact: true })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Ver listado', exact: true })).toBeVisible();
  await save(page).click();
  await expect(name(page)).toBeFocused();
  await expect(name(page)).toHaveAttribute('required', '');
  await expect(name(page)).toHaveAttribute('aria-invalid', 'true');
  await expect(name(page)).toHaveAccessibleDescription('El nombre es requerido');
  await expect(countToast(page)).toHaveCount(1);
  await expect(page).toHaveURL(/\/roles\/create$/);
});

test('filtered permission actions affect only visible grants and product management is explained', async ({ page }) => {
  await openCreate(page);
  await filter(page).fill('product.manage');
  const manage = page.getByRole('checkbox', { name: 'Gestionar catálogo de productos' });
  await expect(manage).toHaveAccessibleDescription(/Este permiso permite consultar.*permisos anteriores/i);
  const visible = page.getByRole('checkbox', { name: 'Seleccionar permisos visibles', exact: true });
  await visible.focus();
  await visible.press('Space');
  await expect(manage).toBeChecked();
  await expect(page.getByText('1 de', { exact: false }).filter({ hasText: /permisos seleccionados/ })).toBeVisible();
  await filter(page).fill('product.view');
  await expect(manage).toHaveCount(0);
  await expect(page.locator('[id="perm-product.view"]')).not.toBeChecked();
  await page.getByRole('checkbox', { name: /Seleccionar permisos visibles de/ }).check();
  await expect(page.locator('[id="perm-product.view"]')).toBeChecked();
  await filter(page).fill('product.manage');
  await expect(manage).toBeChecked();
  const all = page.getByRole('checkbox', { name: 'Todos los permisos (incluidos los ocultos)', exact: true });
  await expect(all).not.toBeChecked();
  await filter(page).fill('not-a-real-permission');
  await expect(page.getByText('Ningún permiso coincide con el filtro.')).toBeVisible();
  await expect(visible).toBeDisabled();
  await all.check();
  await filter(page).fill('product.view');
  await expect(page.locator('[id="perm-product.view"]')).toBeChecked();
  await all.uncheck();
  await filter(page).fill('product.manage');
  await expect(manage).not.toBeChecked();
  await manage.check();
  await name(page).fill('Browser Catalog Role');
  await save(page).click();
  await expect(page).toHaveURL(/\/roles$/);
  await expect(page.getByRole('cell', { name: 'Browser Catalog Role', exact: true })).toBeVisible();
});

test('product management permission details open separately from the grant', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await openCreate(page);
  await filter(page).fill('product.manage');

  const permission = page.getByRole('checkbox', { name: 'Gestionar catálogo de productos' });
  const details = page.getByRole('button', { name: 'Detalles del permiso de gestión de productos' });
  const explanation = page.getByText(/Este permiso permite consultar/);
  await expect(explanation).toBeHidden();
  await expect(details).toHaveAttribute('aria-expanded', 'false');
  await expect(permission).not.toBeChecked();

  await details.press('Enter');
  const popover = page.getByRole('dialog', { name: 'Detalles del permiso de gestión de productos' });
  await expect(explanation.filter({ visible: true })).toBeVisible();
  await expect(popover).toContainText(/permisos anteriores de productos no conceden este acceso/i);
  const close = popover.getByRole('button', { name: 'Cerrar', exact: true });
  await expect(close).toBeFocused();
  await expect(permission).not.toBeChecked();
  await close.press('Escape');
  await expect(popover).toBeHidden();
  await expect(details).toBeFocused();

  await details.click();
  await close.click();
  await expect(details).toBeFocused();
  await expect(permission).not.toBeChecked();
});

test('Spanish matrix labels agree with localized and raw permission search', async ({ page }) => {
  await openCreate(page);
  const batches = page.getByRole('region', { name: 'Lotes', exact: true });
  for (const term of ['batches', 'Lotes']) {
    await filter(page).fill(term);
    await expect(batches.getByRole('heading', { name: 'Lotes', exact: true })).toBeVisible();
    await expect(batches.getByRole('checkbox', { name: 'Seleccionar permisos visibles de Lotes', exact: true })).toBeVisible();
    await expect(batches.getByRole('checkbox', { name: 'Ajustar', exact: true })).not.toBeChecked();
  }
  for (const term of ['stock.adjust', 'Ajustar']) {
    await filter(page).fill(term);
    await expect(batches.getByRole('checkbox', { name: 'Ajustar', exact: true })).toBeVisible();
  }
  for (const [term, label] of [
    ['role.create', 'Crear'],
    ['dashboard.profit.view', 'Ver rentabilidad'],
    ['sales.view_all', 'Ver todo'],
    ['sales.correct_receipt', 'Corregir recibo'],
  ] as const) {
    await filter(page).fill(term);
    await expect(page.getByRole('checkbox', { name: label, exact: true })).toBeVisible();
  }
});

test('edit preserves the rejected draft and returns to the exact applied Roles query', async ({ page }) => {
  await signIn(page);
  await page.goto('/roles?filter=salesman');
  const origin = page.url();
  const row = page.getByRole('row').filter({ hasText: 'salesman' });
  await row.locator('button').filter({ has: page.locator('.fa-edit') }).click();
  await expect(page).toHaveURL(/\/roles\/\d+\/edit$/);
  const editUrl = page.url();
  await expect(name(page)).toHaveValue('salesman');
  const users = page.getByRole('combobox', { name: 'Buscar usuarios...' });
  await users.fill('Browser');
  await page.getByRole('option', { name: 'Browser Admin' }).click();
  await name(page).fill('super administrator');
  await save(page).click();
  await expect(name(page)).toBeFocused();
  await expect(name(page)).toHaveAttribute('aria-invalid', 'true');
  await expect(name(page)).toHaveAccessibleDescription(/nombre/i);
  await expect(countToast(page)).toHaveCount(1);
  await expect(name(page)).toHaveValue('super administrator');
  await expect(page.getByRole('button', { name: 'Remover Browser Admin' })).toBeVisible();
  await expect(page).toHaveURL(editUrl);

  const back = page.getByRole('button', { name: 'Volver', exact: true });
  for (const accept of [false, true]) {
    const respond = page.waitForEvent('dialog').then(dialog => accept ? dialog.accept() : dialog.dismiss());
    await Promise.all([respond, back.click()]);
    await expect(page).toHaveURL(accept ? origin : editUrl);
  }
  await expect(page.getByPlaceholder('Buscar', { exact: true })).toHaveValue('salesman');
  await expect(row).toBeVisible();
  await row.locator('button').filter({ has: page.locator('.fa-edit') }).click();
  await expect(name(page)).toHaveValue('salesman');
  await expect(page.getByRole('button', { name: 'Remover Browser Admin' })).toHaveCount(0);
  await name(page).fill('Browser Edited Salesman');
  await save(page).click();
  await expect(page).toHaveURL(/\/roles$/);
  await expect(page.getByRole('cell', { name: 'Browser Edited Salesman', exact: true })).toBeVisible();
});
