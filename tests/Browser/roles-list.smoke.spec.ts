import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

const protectedName = 'super administrator';

test('Roles keeps the applied query and search selection through layout changes', async ({ page }) => {
  await signIn(page);
  await page.goto('/roles?order_by=name&order_direction=desc&per_page=1');
  const search = page.getByRole('searchbox', { name: 'Buscar', exact: true });
  const query = () => new URL(page.url()).searchParams;
  await expect(page.getByRole('heading', { level: 1, name: 'Roles' })).toBeVisible();
  await expect(page.getByRole('columnheader', { name: /Nombre/ })).toHaveAttribute('aria-sort', 'descending');
  await page.getByRole('button', { name: /next|siguiente/i }).click();
  await expect.poll(() => query().get('page')).toBe('2');
  await search.fill('super');
  await expect.poll(() => query().get('filter')).toBe('super');
  expect(query().get('per_page')).toBe('1');
  expect(query().get('order_direction')).toBe('desc');
  expect(query().has('page')).toBe(false);
  await search.evaluate(input => (input as HTMLInputElement).setSelectionRange(1, 4));
  for (const dark of [false, true]) {
    await page.locator('html').evaluate((root, dark) => root.classList.toggle('app-dark', dark), dark);
    for (const width of [390, 1440]) {
      await page.setViewportSize({ width, height: 900 });
      await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
      await expect(search).toBeFocused();
      await expect(search).toHaveValue('super');
      expect(await search.evaluate(input => [(input as HTMLInputElement).selectionStart, (input as HTMLInputElement).selectionEnd])).toEqual([1, 4]);
      const table = page.getByRole('table');
      if (width === 390) await expect(table).toHaveCount(0);
      else await expect(table.getByText(protectedName, { exact: true })).toBeVisible();
    }
  }

  await page.goto('/roles?filter=super&order_direction=desc&per_page=1&page=9');
  await page.getByRole('link', { name: 'Volver a la primera página' }).click();
  await expect.poll(() => query().has('page')).toBe(false);
  expect(query().get('per_page')).toBe('1');
  expect(query().get('order_direction')).toBe('desc');
  await expect(search).toHaveValue('super');
});

test('a search supersedes a pending sort request without losing the intended sort', async ({ page }) => {
  await signIn(page);
  await page.goto('/roles?order_by=name&order_direction=asc&per_page=1');
  const sortRequest = (url: URL) => url.pathname === '/roles'
    && url.searchParams.get('order_direction') === 'desc' && !url.searchParams.has('filter');
  let release = () => {};
  const held = new Promise<void>(resolve => { release = resolve; });
  await page.route(sortRequest, async route => { await held; await route.abort(); });
  try {
    const header = page.getByRole('columnheader', { name: /Nombre/ });
    const pending = page.waitForRequest(request => sortRequest(new URL(request.url())));
    await header.click();
    await pending;
    await expect(page.getByRole('status').filter({ hasText: 'Actualizando roles…' })).toBeVisible();
    await expect(page.getByRole('button', { name: /next|siguiente/i })).toBeDisabled();
    await page.getByRole('searchbox', { name: 'Buscar', exact: true }).fill('super');
    await expect.poll(() => {
      const params = new URL(page.url()).searchParams;
      return [params.get('filter'), params.get('order_direction'), params.get('per_page')];
    }).toEqual(['super', 'desc', '1']);
    await expect(header).toHaveAttribute('aria-sort', 'descending');
    await expect(page.getByRole('table').getByText(protectedName, { exact: true })).toBeVisible();
  } finally {
    release();
  }
});

test('compact settings discard draft edits and apply a new server sort without dropping search', async ({ page }) => {
  await signIn(page);
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/roles?filter=super&order_direction=desc&per_page=7');
  const origin = page.url();
  const settings = page.getByRole('button', { name: 'Opciones de lista' });
  await settings.click();
  const dialog = page.getByRole('dialog', { name: 'Opciones de lista' });
  await expect(dialog.getByRole('combobox', { name: /página/i })).toHaveText('7');
  await dialog.getByRole('button', { name: 'Restablecer' }).click();
  await page.keyboard.press('Escape');
  await expect(dialog).toHaveCount(0);
  await expect(settings).toBeFocused();
  await expect(page).toHaveURL(origin);
  await settings.click();
  await dialog.getByRole('button', { name: 'Restablecer' }).click();
  await dialog.getByRole('button', { name: 'Aplicar' }).click();
  await expect.poll(() => {
    const query = new URL(page.url()).searchParams;
    return [query.get('filter'), query.get('order_by'), query.get('order_direction'), query.get('per_page')];
  }).toEqual(['super', 'name', 'asc', '10']);
  await expect(settings).toBeFocused();
});

test('the protected role remains editable but cannot be deleted or reduced', async ({ page }) => {
  await signIn(page);
  await page.goto('/roles?filter=super');
  const edit = page.getByRole('button', { name: `Editar: ${protectedName}` });
  for (const width of [390, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    await expect(edit).toBeVisible();
    await expect(page.getByRole('button', { name: `Eliminar: ${protectedName}` })).toHaveCount(0);
    await expect(page.getByRole('button', { name: new RegExp(`acciones.*${protectedName}`, 'i') })).toHaveCount(0);
  }
  await edit.click();
  await expect(page.getByRole('textbox', { name: 'Nombre', exact: true })).toHaveAttribute('readonly', '');
  const granted = page.locator('[id="perm-product.manage"]');
  await expect(granted).toBeChecked();
  await expect(granted).toBeDisabled();
  await expect(page.getByRole('combobox', { name: 'Buscar usuarios...' })).toBeEnabled();
  await expect(page.getByRole('button', { name: 'Remover Browser Admin' })).toBeEnabled();
  await expect(page.getByText('Activo', { exact: true })).toBeVisible();
});

test('an empty role exposes the mobile secondary action and is identified before deletion', async ({ page }) => {
  await signIn(page);
  await page.goto('/roles/create');
  const name = 'Browser Empty Role';
  await page.getByRole('textbox', { name: 'Nombre', exact: true }).fill(name);
  await page.getByRole('button', { name: 'Guardar', exact: true }).click();
  await expect(page).toHaveURL(/\/roles$/);
  await page.setViewportSize({ width: 390, height: 900 });
  const more = page.getByRole('button', { name: `Más acciones: ${name}` });
  await more.click();
  const sheet = page.getByRole('dialog', { name, exact: true });
  await sheet.getByRole('button', { name: 'Eliminar', exact: true }).click();
  const confirmation = page.getByRole('alertdialog');
  await expect(sheet).toHaveCount(0);
  await expect(confirmation).toContainText(name);
  await confirmation.getByRole('button', { name: 'Cancelar' }).click();
  await expect(more).toBeFocused();
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.getByRole('button', { name: `Eliminar: ${name}` }).click();
  await confirmation.getByRole('button', { name: 'Eliminar', exact: true }).click();
  await expect(page.getByText(name, { exact: true })).toHaveCount(0);
});
