import { expect, test, type Page } from '@playwright/test';
import { signIn } from './helpers';

test('Stores uses one heading and keeps the authorized Add action in the sticky mobile header', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await signIn(page);
  await page.goto('/stores');

  const heading = page.getByRole('heading', { level: 1, name: 'Sucursales', exact: true });
  const header = page.locator('.admin-page-header').filter({ has: heading });
  await expect(heading).toHaveCount(1);
  await expect(header.getByRole('button', { name: 'Agregar Sucursal', exact: true })).toHaveText('Agregar');
  await expect(header).toHaveCSS('position', 'sticky');
  await expect(header).toHaveCSS('padding-block-start', '8px');
  await expect(header).toHaveCSS('padding-block-end', '8px');
  await expect(header).toHaveCSS('border-block-end-width', '1px');
});

const save = (page: Page) => page.getByRole('button', { name: /^Guardar$/i });
const nameField = (page: Page) => page.getByRole('textbox', { name: 'Nombre de la sucursal' });

async function expectSaveAfterFields(page: Page) {
  const form = page.locator('form').filter({ has: nameField(page) });
  await expect(save(page)).toBeVisible();
  await expect(page.locator('.admin-page-header').getByRole('button', { name: /^Guardar$/i })).toHaveCount(0);
  const fields = await form.boundingBox();
  const action = await save(page).boundingBox();
  expect(fields).not.toBeNull();
  expect(action).not.toBeNull();
  expect(action!.y).toBeGreaterThan(fields!.y + fields!.height);
  expect(action!.height).toBeGreaterThanOrEqual(48);
}

test('desktop create keeps the filtered-list return and Save follows the fields', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page);
  await page.goto('/stores?status=inactive');
  await page.getByRole('button', { name: 'Agregar Sucursal', exact: true }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Agregar Sucursal' })).toBeVisible();
  await expectSaveAfterFields(page);
  await page.getByRole('button', { name: 'Volver', exact: true }).click();
  await expect(page).toHaveURL(url => url.pathname === '/stores' && url.searchParams.get('status') === 'inactive');
});

test('mobile edit identifies the record and saves from the final action row', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await signIn(page);
  await page.goto('/stores/create');
  await nameField(page).fill('Browser Stores UI');
  await page.getByRole('textbox', { name: 'Código', exact: true }).fill('UI5054');
  await save(page).click();
  await expect(page).toHaveURL(/\/stores\/\d+\/edit$/);
  const id = new URL(page.url()).pathname.split('/')[2];
  await page.reload();
  await expect(page.getByRole('heading', { level: 1, name: `Editar Sucursal #${id}` })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Ver listado' })).toHaveCSS('width', '44px');
  await expectSaveAfterFields(page);
  await expect(nameField(page)).toHaveValue('Browser Stores UI');
  await nameField(page).fill('Browser Stores UI Updated');
  await save(page).click();
  await expect(page).toHaveURL(/\/stores$/);
  await expect(page.getByText('Browser Stores UI Updated', { exact: true })).toBeVisible();
});
