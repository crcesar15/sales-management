import { expect, test, type Locator, type Page } from '@playwright/test';
import { login } from './helpers';

const path = '/sales-orders';
const desktop = { width: 1440, height: 960 };
const tablet = { width: 820, height: 1080 };
const phone = { width: 390, height: 844 };
const store = { id: 1, name: 'Browser Store' };
const sharedQuery = '610';
const completed = {
  id: 61001, customer: { id: 1, display_name: 'Browser Customer' }, status: 'completed', payment_status: 'paid',
  created_at: '2025-01-02T12:00:00Z', store, items_count: 1, total: 10.12,
  exact: { total: '10.125000', monetary_precision: 3 },
};
const draft = {
  ...completed, id: 61002, status: 'draft', payment_status: 'pending', created_at: '2025-01-01T12:00:00Z',
};

async function openSales(page: Page, viewport: typeof desktop, query = '') {
  await page.setViewportSize(viewport);
  await login(page);
  const origin = new URL(page.url()).origin;
  const visits: string[] = [];

  // Default smoke setup has no sales or stores. Replace only the list data in
  // the real authenticated page; keep Laravel's URL, filters and shared props.
  await page.route(url => url.origin === origin && url.pathname === path, async route => {
    const request = route.request();
    if (request.method() !== 'GET') return route.fallback();
    const url = new URL(request.url());
    const isInertia = request.headers()['x-inertia'] === 'true';
    if (isInertia) visits.push(url.search);
    const response = await route.fetch({ maxRedirects: 0 });
    expect(response.status()).toBe(200);

    const search = url.searchParams.get('search') ?? '';
    const status = url.searchParams.get('status');
    const data = [completed, draft].filter(order => String(order.id).includes(search) && (!status || order.status === status));
    const props = { stores: [store], orders: { data, meta: { current_page: 1, last_page: 1, per_page: 20, total: data.length } } };
    if (isInertia) {
      const inertia = await response.json();
      return route.fulfill({ response, json: { ...inertia, props: { ...inertia.props, ...props } } });
    }

    const script = /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/;
    const html = await response.text();
    expect(html).toMatch(script);
    return route.fulfill({ response, body: html.replace(script, (_, open, json, close) => {
      const inertia = JSON.parse(json);
      return open + JSON.stringify({ ...inertia, props: { ...inertia.props, ...props } }).replace(/</g, '\\u003c') + close;
    }) });
  });
  await page.goto(path + (query ? `?search=${encodeURIComponent(query)}` : ''));
  return visits;
}

const searchInput = (page: Page) => page.getByRole('textbox', { name: 'Buscar ventas', exact: true })
  .or(page.getByRole('searchbox', { name: 'Buscar ventas', exact: true }));
const stackedResults = (page: Page) => page.getByRole('list', { name: 'Pedidos de venta', exact: true });
const orderNumber = (results: Locator, id: number) => results.getByText(`#${id}`, { exact: true });

const saleStatus = (filters: Locator) => filters.getByRole('combobox', { name: 'Estado de venta', exact: true });
const isNativeSelect = (status: Locator) => status.evaluate(element => element instanceof HTMLSelectElement);

async function chooseDraft(page: Page, status: Locator) {
  if (await isNativeSelect(status)) {
    await status.selectOption({ label: 'Borrador' });
  } else {
    await status.click();
    await page.getByRole('option', { name: 'Borrador', exact: true }).click();
  }
}

test('compact filters discard dismissed drafts and only Apply changes results and the applied count', async ({ page }) => {
  const visits = await openSales(page, tablet, sharedQuery);
  const initialUrl = page.url();
  const results = stackedResults(page);
  const search = searchInput(page);
  const trigger = page.getByRole('button', { name: 'Filtrar y ordenar', exact: true });
  const activeTrigger = page.getByRole('button', { name: 'Filtrar y ordenar, 1 filtro aplicado', exact: true });
  const filters = page.getByRole('dialog', { name: 'Filtros de ventas', exact: true });
  const apply = filters.getByRole('button', { name: 'Aplicar', exact: true });
  const status = saleStatus(filters);

  await trigger.click();
  await chooseDraft(page, status);
  await expect(filters).toBeVisible();
  await filters.getByRole('button', { name: 'Cerrar filtros', exact: true }).click();
  await expect(filters).toBeHidden();
  await expect(trigger).toBeFocused();
  await expect(page).toHaveURL(initialUrl);
  await expect(search).toHaveValue(sharedQuery);
  await expect(orderNumber(results, completed.id)).toBeVisible();
  await expect(orderNumber(results, draft.id)).toBeVisible();
  expect(visits).toEqual([]);

  await trigger.click();
  if (await isNativeSelect(status)) {
    await expect.poll(() => status.evaluate(element => (element as HTMLSelectElement).selectedOptions[0]?.label)).toBe('Todos los estados');
  } else {
    await expect(status).toHaveText('Todos los estados');
  }
  await chooseDraft(page, status);
  await apply.click();
  await expect(activeTrigger).toBeFocused();
  await expect(page).toHaveURL(url => url.searchParams.get('search') === sharedQuery && url.searchParams.get('status') === 'draft');
  await expect(orderNumber(results, completed.id)).toHaveCount(0);
  await expect(orderNumber(results, draft.id)).toBeVisible();
  expect(visits).toHaveLength(1);

  const appliedUrl = page.url();
  await activeTrigger.click();
  await filters.getByRole('button', { name: 'Restablecer', exact: true }).click();
  await expect(filters).toBeVisible();
  await expect(filters.getByText(/1 filtro aplicado.*Cambios sin aplicar/)).toBeVisible();
  await expect(page).toHaveURL(appliedUrl);
  expect(visits).toHaveLength(1);

  await apply.click();
  await expect(trigger).toBeFocused();
  await expect(page).toHaveURL(url => url.searchParams.get('search') === sharedQuery && !url.searchParams.get('status'));
  await expect(search).toHaveValue(sharedQuery);
  await expect(orderNumber(results, completed.id)).toBeVisible();
  await expect(orderNumber(results, draft.id)).toBeVisible();
  expect(visits).toHaveLength(2);
});

test('phone stacks sales and keeps the record and its authorized open action reachable', async ({ page }) => {
  await openSales(page, desktop);
  const table = page.getByRole('table');
  await expect(orderNumber(table, completed.id)).toBeVisible();

  await page.setViewportSize(phone);
  await expect(table).toBeHidden();
  const record = stackedResults(page).getByRole('listitem').filter({ has: page.getByText(`#${completed.id}`, { exact: true }) });
  await expect(orderNumber(record, completed.id)).toBeVisible();
  await expect(record.getByText(completed.customer.display_name, { exact: true })).toBeVisible();
  const name = `Abrir pedido ${completed.id}`;
  const open = record.getByRole('button', { name, exact: true }).or(record.getByRole('link', { name, exact: true }));
  await expect(open).toBeEnabled();
  await expect(open).toBeInViewport();
});

test('resizing preserves the named search, its focus and its text selection', async ({ page }) => {
  const visits = await openSales(page, desktop, sharedQuery);
  const originalUrl = page.url();
  const search = searchInput(page);
  await search.focus();
  await search.press('Home');
  await search.press('Shift+ArrowRight');
  await expect(search).toHaveJSProperty('selectionStart', 0);
  await expect(search).toHaveJSProperty('selectionEnd', 1);

  await page.setViewportSize(phone);
  await expect(stackedResults(page)).toBeVisible();
  await expect(search).toBeFocused();
  await expect(search).toHaveValue(sharedQuery);
  await expect(search).toHaveJSProperty('selectionStart', 0);
  await expect(search).toHaveJSProperty('selectionEnd', 1);
  await expect(page).toHaveURL(originalUrl);
  expect(visits).toEqual([]);
});

test('an unmatched search shows the no-match state and offers recovery', async ({ page }) => {
  await openSales(page, desktop, '999999');
  await expect(page.getByRole('heading', { name: 'No hay ventas que coincidan', exact: true })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Todavía no hay ventas', exact: true })).toBeHidden();
  await page.getByRole('button', { name: 'Limpiar búsqueda', exact: true }).click();
  await expect(searchInput(page)).toHaveValue('');
  await expect(page).toHaveURL(url => !url.searchParams.get('search'));
  await expect(orderNumber(page.getByRole('table'), completed.id)).toBeVisible();
});
