import { expect, test, type Page } from '@playwright/test';
import { signIn } from './helpers';

const button = (page: Page, name: string) => page.getByRole('button', { name, exact: true });
const search = (page: Page) => page.getByRole('searchbox', { name: 'Buscar clientes' });

async function createCustomer(page: Page, name: string, taxId: string) {
  await page.goto('/customers/create');
  await page.getByRole('textbox', { name: 'Nombre', exact: true }).fill(name);
  await page.getByRole('textbox', { name: 'NIT/CI', exact: true }).fill(taxId);
  await page.getByRole('textbox', { name: 'Razon Social', exact: true }).fill(name);
  await button(page, 'Guardar').click();
  await page.waitForURL(url => url.pathname === '/customers');
}

for (const { list, channel, width, taxPrefix } of [
  { list: '/customers', channel: 'Admin', width: 1440, taxPrefix: '62301' },
  { list: '/pos/customers', channel: 'POS', width: 390, taxPrefix: '62302' },
]) {
  test(`${channel}: responsive results and form visits use only the applied list query`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await signIn(page);
    const term = `Browser ${channel} List`;
    await createCustomer(page, `${term} A`, `${taxPrefix}1`);
    await createCustomer(page, `${term} B`, `${taxPrefix}2`);
    const query = { filter: term, status: 'active', order_by: 'tax_id_name', order_direction: 'desc', per_page: '1', page: '2' };
    const params = new URLSearchParams({ ...query, return_to: '/unrelated' });
    const formQuery = { ...query, from_customer_list: '1' };
    const assertQuery = () => {
      const entries: [string, string][] = [];
      new URL(page.url()).searchParams.forEach((value, key) => entries.push([key, value]));
      expect(Object.fromEntries(entries)).toEqual(formQuery);
    };
    await page.goto(`${list}?${params}`);
    await expect(page.getByText('Mostrando 2–2 de 2', { exact: true })).toBeVisible();
    await expect(search(page)).toHaveValue(term);
    const record = `${term} A`;
    if (channel === 'Admin') {
      await expect(page.getByRole('row').filter({ hasText: record })).toBeVisible();
      await expect(button(page, `Archivar cliente: ${record} · ${taxPrefix}1`)).toBeVisible();
    } else {
      const more = button(page, `Más acciones: ${record}`);
      await expect(page.getByRole('heading', { name: record, exact: true })).toBeVisible();
      await expect(page.getByRole('table')).toHaveCount(0);
      await more.click();
      const sheet = page.getByRole('dialog', { name: record, exact: true });
      await expect(sheet.getByRole('button', { name: 'Archivar', exact: true })).toBeVisible();
      await page.keyboard.press('Escape');
      await expect(sheet).toBeHidden();
      await expect(more).toBeFocused();
    }
    await button(page, 'Agregar Cliente').click();
    await page.waitForURL(url => url.pathname === `${list}/create`);
    assertQuery();

    await page.goto(`${list}?${params}`);
    await button(page, `Editar: ${record}`).click();
    await page.waitForURL(url => url.pathname.startsWith(`${list}/`) && url.pathname.endsWith('/edit'));
    assertQuery();
  });
}

test('Admin: a status draft does not apply until Apply and no matches can be cleared', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page);
  await createCustomer(page, 'Browser Customer Filter', '623031');
  await page.goto('/customers?filter=Browser+Customer+Filter');
  const filters = button(page, 'Filtros');
  await expect(page.getByText('Mostrando 1–1 de 1', { exact: true })).toBeVisible();
  const pagination = page.getByRole('navigation', { name: 'Paginación', exact: true });
  await expect(pagination).toBeVisible();
  await expect(pagination.getByRole('button', { disabled: true })).toHaveCount(4);
  await filters.click();
  const popover = page.getByRole('dialog', { name: 'Filtros', exact: true });
  await popover.getByRole('combobox', { name: 'Estado' }).click();
  await popover.getByRole('option', { name: 'Inactivo', exact: true }).click();
  await expect(popover).toBeVisible();
  await expect(page).toHaveURL(url => !url.searchParams.has('status'));
  await expect(page.getByRole('row').filter({ hasText: 'Browser Customer Filter' })).toBeVisible();
  await popover.getByRole('button', { name: 'Aplicar', exact: true }).click();
  await expect(page).toHaveURL(url => url.searchParams.get('status') === 'inactive');
  await expect(filters).toHaveAccessibleDescription('1 filtro aplicado');
  await expect(page.getByText('No se encontraron resultados', { exact: true })).toBeVisible();
  await button(page, 'Limpiar búsqueda y filtros').click();
  await expect(search(page)).toHaveValue('');
  await expect(page.getByRole('row').filter({ hasText: 'Browser Customer Filter' })).toBeVisible();
});

test('Admin: an applied active filter without matches can be cleared', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page);
  await page.goto('/customers?status=all');
  await page.route(url => url.pathname === '/customers' && url.searchParams.get('status') === 'active', async route => {
    const response = await route.fetch();
    const data = await response.json();
    data.props.customers.data = [];
    Object.assign(data.props.customers.meta, { current_page: 1, last_page: 1, total: 0 });
    await route.fulfill({ response, json: data });
  });
  await button(page, 'Filtros').click();
  const popover = page.getByRole('dialog', { name: 'Filtros', exact: true });
  await popover.getByRole('combobox', { name: 'Estado' }).click();
  await popover.getByRole('option', { name: 'Activo', exact: true }).click();
  await popover.getByRole('button', { name: 'Aplicar', exact: true }).click();
  await expect(page.getByText('No se encontraron resultados', { exact: true })).toBeVisible();
  await button(page, 'Limpiar búsqueda y filtros').click();
  await expect(page).toHaveURL(url => url.searchParams.get('status') === 'all');
});

test('POS: compact Reset changes only the draft and Apply keeps the search', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await signIn(page);
  await createCustomer(page, 'Browser Compact Settings', '623041');
  await page.goto('/pos/customers?filter=Browser+Compact+Settings&status=all&order_by=tax_id&order_direction=desc&per_page=10');
  const filters = button(page, 'Filtrar y ordenar');
  await filters.click();
  const sheet = page.getByRole('dialog', { name: 'Filtrar y ordenar', exact: true });
  await expect(sheet.getByRole('combobox')).toHaveCount(4);
  await sheet.getByRole('button', { name: 'Restablecer', exact: true }).click();
  await expect(page).toHaveURL(url => url.searchParams.get('per_page') === '10');
  await sheet.getByRole('button', { name: 'Aplicar', exact: true }).click();
  await expect(page).toHaveURL(url => url.searchParams.get('filter') === 'Browser Compact Settings'
    && url.searchParams.get('status') === 'active' && url.searchParams.get('order_by') === 'tax_id_name'
    && url.searchParams.get('order_direction') === 'asc' && url.searchParams.get('per_page') === '20');
  await expect(sheet).toBeHidden();
  await expect(page.getByRole('heading', { name: 'Browser Compact Settings', exact: true })).toBeVisible();
});

test('Admin: recover an out-of-range page and retry a failed search', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page);
  await createCustomer(page, 'Browser Customer Recovery', '623051');
  await page.goto('/customers?filter=Browser+Customer+Recovery&page=999');
  await expect(page.getByText('Esta página ya no está disponible', { exact: true })).toBeVisible();
  await button(page, 'Volver a la primera página').click();
  await expect(page.getByText('Mostrando 1–1 de 1', { exact: true })).toBeVisible();
  await expect(search(page)).toHaveValue('Browser Customer Recovery');

  const missing = 'Browser Impossible Customer Match';
  await page.route(url => url.pathname === '/customers' && url.searchParams.get('filter') === missing, route => route.abort(), { times: 1 });
  await search(page).fill(missing);
  await expect(page.getByRole('alert').filter({ hasText: 'No se pudieron cargar los clientes' })).toBeVisible();
  await expect(page.getByRole('row').filter({ hasText: 'Browser Customer Recovery' })).toHaveCount(0);
  await button(page, 'Reintentar').click();
  await expect(page).toHaveURL(url => url.searchParams.get('filter') === missing);
  await expect(page.getByText('No se encontraron resultados', { exact: true })).toBeVisible();
});
