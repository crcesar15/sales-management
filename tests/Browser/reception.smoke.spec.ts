import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Locator, type Page, type TestInfo } from '@playwright/test';
import { signIn } from './helpers';

const listPath = '/reception-orders';
const purchasePath = '/purchase-orders/8101';
const createPath = `${listPath}/create`;
const showPath = `${listPath}/8201`;
const editPath = `${showPath}/edit`;
const active = { id: 8301, name: 'REC-03 Norte', code: 'NORTE', status: 'active', deleted_at: null };
const historical = { id: 8302, name: 'REC-03 Centro', code: 'CENTRO', status: 'inactive', deleted_at: '2025-02-12T00:00:00Z' };
const vendor = { id: 8401, fullname: 'REC-03 Proveedor' };
const user = { id: 1, full_name: 'Browser Admin' };
const unit = { id: 1, name: 'Caja', conversion_factor: 1 };
const date = '2025-02-10';
const purchaseGrants = ['purchase_order.view', 'purchase_order.edit', 'reception_order.view', 'reception_order.create'];
const listGrants = ['reception_order.view', 'reception_order.edit', 'reception_order.create', 'purchase_order.view'];

function purchase(id: number, product: string, available: number) {
  return {
    id, status: 'approved', order_date: date, is_paid: true, is_fully_received: false,
    receipt_status: 'partially_received', vendor, user, total: 100, sub_total: 100, gross_sub_total: 100,
    discount_type: 'flat', discount_value: 0, discount: 0,
    line_items: [{
      id: id + 100, product_variant_id: id + 200, quantity: '10.00', received_quantity: '6.00',
      remaining_quantity: '4.00', available_quantity: available, price: '10.00', total: '100.00',
      unit, catalog_entry: { unit },
      product_variant: { id: id + 200, name: product, has_expiration: false, product: { id: id + 300, name: product } },
    }],
  };
}

const original = purchase(8101, 'REC-03 Café', 3);
const replacement = purchase(8102, 'REC-03 Té', 2);
const reception = {
  id: 8201, purchase_order_id: original.id, status: 'pending', store_id: historical.id,
  store: historical, vendor, user, reception_date: date, created_at: `${date}T12:00:00Z`,
  purchaseOrder: { id: original.id }, purchase_order: original,
  line_items: [{
    id: 8501, purchase_order_item_id: original.line_items[0].id, quantity: 1, total: '10.00',
    product_variant: original.line_items[0].product_variant, purchase_unit: unit,
    batch_allocations: [{ id: 8601, purchase_unit_quantity: 1, loose_unit_quantity: 0, batch_identifier: 'REC-03-LOTE', expiry_date: null }],
  }],
};
const completed = { ...reception, id: 8202, status: 'completed' };

const button = (scope: Page | Locator, name: string | RegExp) => scope.getByRole('button', { name, exact: typeof name === 'string' });
const combo = (scope: Page | Locator, name: string | RegExp) => scope.getByRole('combobox', { name, exact: typeof name === 'string' });
const title = (page: Page, name: string) => page.getByRole('heading', { name, exact: true });

// Keep the isolated Laravel shell, assets, shared Inertia props and login. Fake
// only the selected pages' data; these cases do not test HTTP access control.
async function syntheticPage(
  page: Page,
  path: string,
  component: string,
  propsFor: (url: URL, inertiaVisit: boolean) => Record<string, unknown> | Promise<Record<string, unknown>>,
  permissions: string[],
  templatePath = path,
  dateFormat?: string,
  language?: 'en',
) {
  const origin = new URL(page.url()).origin;
  await page.route(url => url.origin === origin && url.pathname === path, async route => {
    const request = route.request();
    expect(request.method(), 'Synthetic pages must not send writes').toBe('GET');
    const url = new URL(request.url());
    const inertiaVisit = request.headers()['x-inertia'] === 'true';
    const response = await route.fetch({
      url: templatePath === path ? url.href : new URL(templatePath, origin).href,
      maxRedirects: 0,
    });
    expect(response.status()).toBe(200);
    const pageProps = await propsFor(url, inertiaVisit);
    const replacePage = (inertia: { component: string; url: string; props: { auth: {
      user: { permissions: string[] }; settings?: Record<string, Record<string, string>>;
    } } }) => {
      const { auth } = inertia.props;
      return {
        ...inertia, component, url: url.pathname + url.search,
        props: { ...inertia.props, ...pageProps, auth: {
          ...auth, user: { ...auth.user, permissions },
          // The isolated seed omits finance settings; use the ordinary seeded currency.
          settings: {
            ...auth.settings,
            finance: { ...auth.settings?.finance, currency: auth.settings?.finance?.currency ?? 'USD' },
            ...(dateFormat && { general: { ...auth.settings?.general, date_format: dateFormat } }),
          },
        } },
      };
    };
    if (inertiaVisit) {
      await route.fulfill({ response, json: replacePage(await response.json()) });
    } else {
      const body = await response.text();
      const html = language ? body.replace(/(<html\b[^>]*\blang=")[^"]+/, `$1${language}`) : body;
      const script = /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/;
      expect(html).toMatch(script);
      await route.fulfill({ response, body: html.replace(script, (_match, open, json, close) =>
        open + JSON.stringify(replacePage(JSON.parse(json))).replace(/</g, '\\u003c') + close) });
    }
  });
}

async function capture(target: Page | Locator, testInfo: TestInfo, name: string) {
  const path = testInfo.outputPath(`${name}.png`);
  await target.screenshot({ path, animations: 'disabled' });
  await testInfo.attach(name, { path, contentType: 'image/png' });
}

async function lightTheme(page: Page) {
  const root = page.locator('html');
  await expect(root).toHaveClass(/\bapp-dark\b/);
  // Preview light without writing the shared browser-admin's preference.
  await root.evaluate(element => element.classList.remove('app-dark'));
  await expect(root).not.toHaveClass(/\bapp-dark\b/);
}

async function expectDarkContrast(page: Page, testInfo: TestInfo, label: string, targets: Locator[]) {
  await expect(page.locator('html')).toHaveClass(/\bapp-dark\b/);
  // Resolve the exact user-facing text with Playwright; give axe a plain attribute selector.
  const marker = 'data-rec03-contrast-target';
  const scope = `[${marker}]`;
  try {
    for (const target of targets) {
      await expect(target).toBeVisible();
      await target.evaluate((element, attribute) => element.setAttribute(attribute, ''), marker);
    }
    await page.locator(scope).evaluateAll(async elements => {
      await new Promise<void>(resolve => requestAnimationFrame(() => resolve()));
      const animations = new Set<Animation>();
      for (const element of elements) {
        for (let current: Element | null = element; current; current = current.parentElement) {
          for (const animation of current.getAnimations({ subtree: current === element })) animations.add(animation);
        }
      }
      await Promise.allSettled(Array.from(animations)
        .filter(animation => animation instanceof CSSTransition
          && (animation.pending || animation.playState === 'running')
          && Number.isFinite(animation.effect?.getComputedTiming().endTime))
        .map(animation => animation.finished));
    });
    const { passes, violations, incomplete } = await new AxeBuilder({ page }).include(scope).withRules(['color-contrast']).analyze();
    expect.soft([...passes, ...violations, ...incomplete].flatMap(result => result.nodes),
      `${label}: axe evaluates every targeted text`).toHaveLength(targets.length);
    await testInfo.attach(`${label}-contrast.json`, {
      body: JSON.stringify({ violations, incomplete }, null, 2), contentType: 'application/json',
    });
    expect.soft(violations, `${label}: WCAG AA text contrast`).toEqual([]);
    expect.soft(incomplete, `${label}: text contrast requiring manual confirmation`).toEqual([]);
  } finally {
    await page.locator(scope).evaluateAll((elements, attribute) => {
      elements.forEach(element => element.removeAttribute(attribute));
    }, marker);
  }
}

async function expectNoHorizontalOverflow(page: Page) {
  await expect.soft.poll(() => page.evaluate(() => {
    const root = document.documentElement;
    const content = document.querySelector<HTMLElement>('.layout-main');
    return Math.max(root.scrollWidth - root.clientWidth, content ? content.scrollWidth - content.clientWidth : 0);
  }), { message: 'The reception workspace fits without horizontal scrolling' }).toBeLessThanOrEqual(1);
}

function observeRequests(page: Page, path: string, method: string) {
  const seen: string[] = [];
  const origin = new URL(page.url()).origin;
  page.on('request', request => {
    const url = new URL(request.url());
    if (url.origin === origin && url.pathname === path && request.method() === method) seen.push(url.href);
  });
  return seen;
}

async function openList(page: Page, permissions: string[], visits: string[] = [], query = '', fixture?: {
  rows: typeof reception[];
  beforeRespond?: (url: URL) => Promise<void>;
}) {
  await syntheticPage(page, listPath, 'ReceptionOrders/Index', async (url, inertiaVisit) => {
    const status = url.searchParams.get('status') || '';
    if (inertiaVisit) {
      visits.push(status);
      await fixture?.beforeRespond?.(url);
    }
    const storeId = Number(url.searchParams.get('store_id')) || null;
    const filter = url.searchParams.get('filter') || '';
    const orderBy = url.searchParams.get('order_by') || 'created_at';
    const direction = url.searchParams.get('order_direction') || 'desc';
    const perPage = Number(url.searchParams.get('per_page')) || 25;
    const currentPage = Number(url.searchParams.get('page')) || 1;
    const matches = (fixture?.rows ?? [reception, completed]).filter(order =>
      (!status || order.status === status) && (!storeId || order.store_id === storeId)
      && (!fixture || !filter || order.vendor.fullname.includes(filter)));
    if (orderBy === 'id') matches.sort((a, b) => direction === 'asc' ? a.id - b.id : b.id - a.id);
    const first = (currentPage - 1) * perPage;
    return {
      receptionOrders: { data: matches.slice(first, first + perPage), meta: {
        current_page: currentPage, last_page: Math.max(1, Math.ceil(matches.length / perPage)), per_page: perPage, total: matches.length,
      } },
      filters: { status, store_id: storeId, filter, order_by: orderBy, order_direction: direction },
      stores: [active, historical], vendors: [vendor],
    };
  }, permissions);
  await page.goto(`${listPath}${query}`);
  await expect(title(page, 'Órdenes de Recepción')).toBeVisible();
}

const listRow = (page: Page, status: string) => page.getByRole('row').or(page.getByRole('listitem'))
  .filter({ has: page.getByText(status, { exact: true }) });

test.beforeEach(async ({ page }) => {
  await signIn(page);
  await expect(page).toHaveURL('/home');
  await expect(page.getByRole('heading', { level: 1, name: 'Panel', exact: true })).toBeVisible();
});

for (const allowed of [true, false]) {
  test(`purchase detail keeps global receipt progress ${allowed ? 'with' : 'without'} reception history grants`, async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1600, height: 1000 });
    await syntheticPage(page, purchasePath, 'PurchaseOrders/Show/Index', () => ({
      purchaseOrder: {
        ...original, can_create_reception: allowed, can_view_reception_history: allowed,
        ...(allowed ? { reception_orders: [completed] } : {}),
      },
      proofOfPaymentMedia: null,
    }), allowed ? purchaseGrants : ['purchase_order.view'], '/purchase-orders');
    const errors: string[] = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(purchasePath);
    if (allowed) await lightTheme(page);
    await expect(title(page, 'Orden de Compra #8101')).toBeVisible();
    // The approved-order action renders only with purchase_order.edit (the missing can regression).
    const advance = button(page, 'Cerrar');
    const create = button(page, 'Crear Orden de Recepción');
    const history = page.getByRole('link', { name: '#8202', exact: true });
    await expect.soft(page.getByText('Parcialmente Recibido', { exact: true })).toBeVisible();
    await expect.soft(page.getByText('6 / 10', { exact: true })).toBeVisible();
    if (allowed) {
      await expect.soft(advance).toBeVisible();
      await expect.soft(create).toBeVisible();
      await expect(history).toHaveAttribute('href', /\/reception-orders\/8202$/);
      const historyTable = page.getByRole('table').filter({ has: history });
      await expect(historyTable.getByRole('row').filter({ has: history })).toContainText(historical.name);
      await capture(historyTable, testInfo, 'purchase-authorized-history-desktop-light');
    } else {
      await expect(advance).toHaveCount(0);
      await expect(create).toHaveCount(0);
      await expect(history).toHaveCount(0);
      await expect(page.getByText('Recepciones', { exact: true })).toHaveCount(0);
      await expect(page.getByText(historical.name, { exact: true })).toHaveCount(0);
    }
    expect(errors).toEqual([]);
  });
}

test.describe('compact reception settings', () => {
  test.use({ isMobile: true, hasTouch: true, viewport: { width: 390, height: 844 } });

  test('draft status and Clear leave the query alone until Apply', async ({ page }, testInfo) => {
    const visits: string[] = [];
    await openList(page, listGrants, visits, '?filter=REC-03');
    const initial = page.url();
    const trigger = button(page, /^Filtrar y ordenar\b/);
    const sheet = page.getByRole('dialog', { name: 'Filtrar y ordenar', exact: true });
    const status = combo(sheet, 'Estado');
    const search = page.getByRole('textbox', { name: 'Buscar', exact: true }).or(page.getByRole('searchbox', { name: 'Buscar', exact: true }));
    const pending = listRow(page, 'Pendiente');
    const finished = listRow(page, 'Completado');
    await trigger.tap({ timeout: 3000 });
    await status.tap();
    await page.getByRole('option', { name: 'Pendiente', exact: true }).tap();
    await expect(sheet).toBeVisible();
    await expect(page).toHaveURL(initial);
    expect(visits).toEqual([]);
    await capture(sheet, testInfo, 'reception-filter-draft-phone-dark');
    await button(sheet, 'Aplicar').tap();
    await expect(page).toHaveURL(url => url.searchParams.get('status') === 'pending' && url.searchParams.get('filter') === 'REC-03');
    await expect(sheet).toBeHidden();
    await expect(trigger).toBeFocused();
    await expect(pending).toBeVisible();
    await expect(finished).toBeHidden();

    const applied = page.url();
    await trigger.tap();
    await expect(status).toHaveText('Pendiente');
    await button(sheet, /^(Limpiar|Restablecer)$/).tap();
    await expect(sheet).toBeVisible();
    await expect(status).toHaveText('Todos');
    await expect(page).toHaveURL(applied);
    expect(visits).toEqual(['pending']);
    await button(sheet, 'Aplicar').tap();
    await expect(page).toHaveURL(url => !url.searchParams.get('status') && url.searchParams.get('filter') === 'REC-03');
    await expect(search).toHaveValue('REC-03');
    await expect(pending).toBeVisible();
    await expect(finished).toBeVisible();
    expect(visits).toEqual(['pending', '']);
  });

  test('a reversed date range stays in the draft with visible feedback and sends no request', async ({ page }) => {
    await openList(page, listGrants);
    const initial = page.url();
    const requests = observeRequests(page, listPath, 'GET');
    await button(page, /^Filtrar y ordenar\b/).tap();
    const sheet = page.getByRole('dialog', { name: 'Filtrar y ordenar', exact: true });
    const from = sheet.getByRole('combobox', { name: 'Fecha Desde', exact: true });
    const to = sheet.getByRole('combobox', { name: 'Fecha Hasta', exact: true });
    await from.fill('2025-02-12');
    await to.fill('2025-02-10');
    await to.press('Tab');
    await button(sheet, 'Aplicar').tap();

    await expect.soft(sheet).toBeVisible();
    await expect.soft(page).toHaveURL(initial);
    expect(requests).toEqual([]);
    const feedback = sheet.getByRole('alert').filter({ hasText: /fecha/i });
    await expect(feedback).toBeVisible();
    await expect(from).toHaveValue('2025-02-12');
    await expect(to).toHaveValue('2025-02-10');
    await from.focus();
    await expect(feedback).toBeVisible();
    expect(requests).toEqual([]);
  });
});

test('reception rows keep authorized actions reachable on phone, landscape tablet and desktop', async ({ page }, testInfo) => {
  const pending = listRow(page, 'Pendiente');
  const finished = listRow(page, 'Completado');
  const secondary = button(pending, /^Más acciones:/);
  const actionSheet = page.getByRole('dialog').filter({ has: button(page, 'Editar') });
  await page.setViewportSize({ width: 390, height: 844 });
  await openList(page, listGrants);

  for (const viewport of [{ width: 390, height: 844 }, { width: 1024, height: 768 }, { width: 1600, height: 1000 }]) {
    await test.step(`${viewport.width}×${viewport.height}`, async () => {
      await page.setViewportSize(viewport);
      await expect(button(pending, 'Ver')).toBeVisible();
      await expect(button(finished, 'Ver')).toBeVisible();
      await expect(button(finished, /^(Editar|Más acciones:)/)).toHaveCount(0);
      await expect(pending.getByRole('link', { name: '#8101', exact: true })).toBeVisible();
      if (viewport.width === 390) {
        await expect(button(pending, 'Editar')).toHaveCount(0);
        await secondary.press('Enter', { timeout: 3000 });
        await expect(actionSheet).toHaveAccessibleName(/8201/);
        await expect(button(actionSheet, 'Editar')).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(actionSheet).toBeHidden();
        await expect(secondary).toBeFocused();
      }
      if (viewport.width === 1600) {
        await expect(button(pending, 'Editar')).toBeVisible();
        await expect(secondary).toHaveCount(0);
      }
      await button(pending, 'Ver').scrollIntoViewIfNeeded();
      await expect(button(pending, 'Ver')).toBeInViewport();
      if (viewport.width === 1600) await lightTheme(page);
      await expectNoHorizontalOverflow(page);
      await capture(page, testInfo, `reception-list-${viewport.width}-${viewport.width === 1600 ? 'light' : 'dark'}`);
    });
  }
});

test('a view-only reception list exposes records, not Edit, Create or a purchase link', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await openList(page, ['reception_order.view']);
  const pending = listRow(page, 'Pendiente');
  for (const width of [390, 1600]) {
    await page.setViewportSize({ width, height: 900 });
    await expect(button(pending, 'Ver')).toBeVisible();
    await expect(button(pending, /^(Editar|Más acciones:)/)).toHaveCount(0);
    await expect(button(page, 'Crear Orden de Recepción')).toHaveCount(0);
    await expect(button(page, 'Agregar orden de recepción')).toHaveCount(0);
    await expect(pending.getByRole('link', { name: '#8101', exact: true })).toHaveCount(0);
    await expect(pending.getByText('#8101', { exact: true }).filter({ visible: true })).toBeVisible();
  }
});

const pagedRows = Array.from({ length: 5 }, (_, index) => ({
  ...reception,
  id: 9820041 + index,
  purchase_order_id: 7810025 + index,
  purchaseOrder: { id: 7810025 + index },
  status: index === 4 ? 'completed' : 'pending',
  vendor: { ...vendor, fullname: `Distribuidora de Suministros Comerciales del ${index === 1 ? 'Sur' : 'Norte'}` },
}));
const pagedQuery = 'per_page=2&order_by=id&order_direction=asc';
const listResults = (page: Page) => page.getByRole('region', { name: 'Órdenes de Recepción', exact: true });
const listPagination = (page: Page) => listResults(page).getByRole('navigation', { name: 'Paginación', exact: true });
const resultSearch = (page: Page) => listResults(page).getByRole('searchbox', { name: 'Buscar', exact: true });
const receiptRow = (page: Page, id: number) => listResults(page).getByRole('row')
  .filter({ has: page.getByRole('cell', { name: `#${id}`, exact: true }) });

async function expectPageRange(page: Page, currentPage: string, range: string) {
  const nav = listPagination(page);
  await expect(nav.locator('[aria-current="page"]')).toHaveText(currentPage);
  await expect(nav.getByText(range, { exact: true })).toBeVisible();
}

test('search during a delayed filter Apply keeps the pending filter and resets pagination', async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  let release!: () => void;
  const gate = new Promise<void>(resolve => { release = resolve; });
  const isPendingApply = (url: URL) => url.pathname === listPath
    && url.searchParams.get('status') === 'pending' && !url.searchParams.get('filter');
  await openList(page, listGrants, [], `?${pagedQuery}&page=2`, {
    rows: pagedRows,
    beforeRespond: async url => { if (isPendingApply(url)) await gate; },
  });
  await expectPageRange(page, '2', 'Mostrando 3–4 de 5');
  const initial = page.url();
  await button(page, 'Filtros').click();
  const filters = page.getByRole('dialog', { name: 'Filtros', exact: true });
  await combo(filters, 'Estado').click();
  await page.getByRole('option', { name: 'Pendiente', exact: true }).click();

  let firstResponse;
  try {
    const [first] = await Promise.all([
      page.waitForRequest(request => request.headers()['x-inertia'] === 'true' && isPendingApply(new URL(request.url()))),
      button(filters, 'Aplicar').click(),
    ]);
    firstResponse = first.response();
    await expect(page.getByRole('status').filter({ hasText: 'Cargando órdenes de recepción' })).toBeVisible();
    await expect(page).toHaveURL(initial);
    await resultSearch(page).fill('Norte');
    await expect(page).toHaveURL(url => url.searchParams.get('filter') === 'Norte' && url.searchParams.get('status') === 'pending');
  } finally {
    release();
  }
  await (await firstResponse)?.finished();
  await expect(page).toHaveURL(url => url.searchParams.get('filter') === 'Norte'
    && url.searchParams.get('status') === 'pending' && url.searchParams.get('per_page') === '2'
    && Number(url.searchParams.get('page') ?? 1) === 1);
  await expectPageRange(page, '1', 'Mostrando 1–2 de 3');
  await expect(resultSearch(page)).toHaveValue('Norte');
  await expect(receiptRow(page, pagedRows[0].id)).toBeVisible();
  await expect(receiptRow(page, pagedRows[2].id)).toBeVisible();
  await expect(receiptRow(page, pagedRows[1].id)).toHaveCount(0);
  await button(page, 'Filtros').click();
  await expect(combo(filters, 'Estado')).toHaveText('Pendiente');
});

test('a nondefault list URL displays its applied settings and stale-page recovery retains them', async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  const query = `${pagedQuery}&filter=Norte&status=pending`;
  await openList(page, listGrants, [], `?${query}&page=2`, { rows: pagedRows });
  const size = combo(listPagination(page), 'Por página');
  const sort = page.getByRole('columnheader', { name: 'Recepción', exact: true });
  await expect(resultSearch(page)).toHaveValue('Norte');
  await expect(size).toHaveText('2');
  await expect(sort).toHaveAttribute('aria-sort', 'ascending');
  await expectPageRange(page, '2', 'Mostrando 3–3 de 3');
  await expect(receiptRow(page, pagedRows[3].id)).toBeVisible();

  await page.goto(`${listPath}?${query}&page=99`);
  await expect(page.getByText('Esta página ya no está disponible', { exact: true })).toBeVisible();
  await expect(listPagination(page)).toHaveCount(0);
  await button(page, 'Volver a la primera página').click();
  await expect(page).toHaveURL(url => {
    let matches = Number(url.searchParams.get('page') ?? 1) === 1;
    new URLSearchParams(query).forEach((value, key) => {
      if (url.searchParams.get(key) !== value) matches = false;
    });
    return matches;
  });
  await expectPageRange(page, '1', 'Mostrando 1–2 de 3');
  await expect(size).toHaveText('2');
  await expect(sort).toHaveAttribute('aria-sort', 'ascending');
  await expect(receiptRow(page, pagedRows[0].id)).toBeVisible();
  await expect(receiptRow(page, pagedRows[2].id)).toBeVisible();
});

test('S15 reception desktop headers fit one line and preserve sorting', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  await openList(page, listGrants, [], '?order_by=id&order_direction=asc');
  await page.evaluate(async () => { await document.fonts.ready; });
  const table = page.getByRole('table');
  const labels = ['Recepción', 'Proveedor', 'OC', 'Tienda', 'Fecha', 'Estado', 'Creado Por', 'Creación', 'Acciones'];
  const sortable = ['Recepción', 'Fecha', 'Estado', 'Creación'];
  for (const width of [1536, 1600]) {
    await page.setViewportSize({ width, height: 1000 });
    await expect(table.getByRole('columnheader')).toHaveText(labels);
    for (const label of labels) {
      const header = table.getByRole('columnheader', { name: label, exact: true });
      await expect(header).toBeInViewport({ ratio: 0.98 });
      const bounds = await header.boundingBox();
      expect(bounds?.height, `${label} at ${width}px`).toBeGreaterThanOrEqual(48);
      expect(bounds?.height, `${label} at ${width}px`).toBeLessThanOrEqual(56);
      const layout = await header.getByText(label, { exact: true }).evaluate(element => {
        const cell = element.closest('th');
        if (!cell) return { labelFits: false, iconFits: false };
        const outer = cell.getBoundingClientRect();
        const range = document.createRange();
        range.selectNodeContents(element);
        const text = range.getBoundingClientRect();
        const icon = cell.querySelector('svg')?.getBoundingClientRect();
        const fits = (rect: DOMRect) => rect.width > 0 && rect.height > 0 && rect.left >= outer.left - 1
          && rect.right <= outer.right + 1 && rect.top >= outer.top - 1 && rect.bottom <= outer.bottom + 1;
        return {
          labelFits: range.getClientRects().length === 1 && fits(text),
          iconFits: !!icon && fits(icon) && ((icon.right <= text.left + 1) || (text.right <= icon.left + 1))
            && Math.abs(icon.top + icon.height / 2 - text.top - text.height / 2) <= 2,
        };
      });
      expect(layout.labelFits, `${label} text fits at ${width}px`).toBe(true);
      if (sortable.includes(label)) expect(layout.iconFits, `${label} sort icon aligns at ${width}px`).toBe(true);
    }
  }
  await capture(table, testInfo, 'reception-compact-headers-desktop-dark');
  const id = table.getByRole('columnheader', { name: 'Recepción', exact: true });
  await expect(id).toHaveAttribute('aria-sort', 'ascending');
  await id.click();
  await expect(page).toHaveURL(url => url.searchParams.get('order_by') === 'id' && url.searchParams.get('order_direction') === 'desc');
  await expect(id).toHaveAttribute('aria-sort', 'descending');
  await expect(table.getByRole('row').nth(1)).toContainText(`#${completed.id}`);
});

test('reflow dismisses action and settings overlays without changing the applied page or losing focus', async ({ page }, testInfo) => {
  const phone = { width: 390, height: 844 };
  const desktop = { width: 1600, height: 1000 };
  await page.setViewportSize(phone);
  await openList(page, listGrants, [], `?${pagedQuery}&page=2`, { rows: pagedRows });
  const origin = page.url();
  const requests = observeRequests(page, listPath, 'GET');
  const record = `Orden de Recepción #${pagedRows[2].id}`;
  const actions = page.getByRole('dialog', { name: record, exact: true });
  const wideTrigger = button(page, 'Filtros');
  const compactTrigger = button(page, 'Filtrar y ordenar');
  await expect(title(page, record)).toBeVisible();
  await expectPageRange(page, '2', 'Mostrando 3–4 de 5');
  await expectNoHorizontalOverflow(page);
  await capture(listResults(page), testInfo, 'reception-page-two-phone-dark');
  await button(page, `Más acciones: ${record}`).click();
  await expect(actions).toBeVisible();
  await page.setViewportSize(desktop);
  await expect(page.getByRole('table')).toBeVisible();
  await expect(actions).toBeHidden();
  await expect.soft(button(receiptRow(page, pagedRows[2].id), 'Editar')).toBeFocused();
  await lightTheme(page);
  await expectNoHorizontalOverflow(page);
  await capture(listResults(page), testInfo, 'reception-page-two-desktop-light');

  await wideTrigger.click();
  const filters = page.getByRole('dialog', { name: 'Filtros', exact: true });
  await combo(filters, 'Estado').click();
  await page.getByRole('option', { name: 'Completado', exact: true }).click();
  await expect(combo(filters, 'Estado')).toHaveText('Completado');
  await page.setViewportSize(phone);
  await expect(filters).toBeHidden();
  await expect.soft(compactTrigger).toBeFocused();
  await expect(page).toHaveURL(origin);
  await expectPageRange(page, '2', 'Mostrando 3–4 de 5');
  await expect(title(page, record)).toBeVisible();
  expect(requests).toEqual([]);
  await compactTrigger.click();
  const settings = page.getByRole('dialog', { name: 'Filtrar y ordenar', exact: true });
  await expect(combo(settings, 'Estado')).toHaveText('Todos');
  await expect(combo(settings, 'Por página')).toHaveText('2');
});

test('page-two vendor and creation time fit at normal and enlarged text sizes', async ({ page }, testInfo) => {
  const desktop = { width: 1600, height: 1000 };
  const record = pagedRows[2];
  await page.setViewportSize(desktop);
  await openList(page, listGrants, [], `?${pagedQuery}&page=2`, { rows: pagedRows });
  await expect(page.getByRole('table')).toBeVisible();
  await page.evaluate(async () => { await document.fonts.ready; });
  const row = receiptRow(page, record.id).or(listResults(page).getByRole('listitem')
    .filter({ has: title(page, `Orden de Recepción #${record.id}`) }));
  const fields = [
    ['vendor', row.getByText(record.vendor.fullname, { exact: true })],
    // The synthetic receipt was registered at noon UTC; the business defaults to La Paz.
    ['creation time', row.getByText('2025-02-10 08:00', { exact: true })],
  ] as const;
  const root = page.locator('html');
  const normalRootSize = await root.evaluate(el => Number.parseFloat(getComputedStyle(el).fontSize));
  const normalSizes = new Map<string, number>();

  for (const scale of [1, 2]) {
    await test.step(`${scale * 100}% text`, async () => {
      await root.evaluate(async (el, size) => {
        el.style.fontSize = `${size}px`;
        // Allow the list's ResizeObserver to reflow before measuring its text.
        await new Promise<void>(resolve => requestAnimationFrame(() => requestAnimationFrame(() => resolve())));
      }, normalRootSize * scale);
      for (const [label, field] of fields) {
        await expect(field).toBeVisible();
        const { fontSize, fragments, clipped } = await field.evaluate(element => {
          const cell = (element.closest('td, [role="cell"], dd') ?? element).getBoundingClientRect();
          let left = Math.max(0, cell.left);
          let right = Math.min(document.documentElement.clientWidth, cell.right);
          let top = cell.top;
          let bottom = cell.bottom;
          for (let ancestor: Element | null = element; ancestor && ancestor !== document.body; ancestor = ancestor.parentElement) {
            const style = getComputedStyle(ancestor);
            const bounds = ancestor.getBoundingClientRect();
            if (style.overflowX !== 'visible') {
              left = Math.max(left, bounds.left + ancestor.clientLeft);
              right = Math.min(right, bounds.left + ancestor.clientLeft + ancestor.clientWidth);
            }
            if (style.overflowY !== 'visible') {
              top = Math.max(top, bounds.top + ancestor.clientTop);
              bottom = Math.min(bottom, bounds.top + ancestor.clientTop + ancestor.clientHeight);
            }
          }
          const range = document.createRange();
          range.selectNodeContents(element);
          const fragments = Array.from(range.getClientRects()).filter(rect => rect.width > 0 && rect.height > 0);
          const clipped = fragments.filter(rect => rect.left < left - 1 || rect.right > right + 1 || rect.top < top - 1 || rect.bottom > bottom + 1);
          return { fontSize: Number.parseFloat(getComputedStyle(element).fontSize), fragments: fragments.length, clipped: clipped.map(rect => rect.toJSON()) };
        });
        if (scale === 1) normalSizes.set(label, fontSize);
        else expect.soft(fontSize, `${label} font actually enlarges`).toBeGreaterThan(normalSizes.get(label) ?? Infinity);
        expect.soft(fragments, `${label} renders text at ${scale * 100}%`).toBeGreaterThan(0);
        expect.soft(clipped, `${label} text must fit at ${scale * 100}%`).toEqual([]);
      }
    });
  }
  await root.evaluate(el => { el.style.removeProperty('font-size'); });

  const bottomBar = page.getByRole('navigation', { name: 'Navegación principal', exact: true });
  for (const theme of ['dark', 'light'] as const) {
    if (theme === 'light') await lightTheme(page);
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(title(page, `Orden de Recepción #${record.id}`)).toBeVisible();
    await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
    await expect(resultSearch(page)).toBeInViewport();
    await capture(page, testInfo, `reception-viewport-phone-top-${theme}`);
    await page.evaluate(() => window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' }));
    await expect(listPagination(page)).toBeInViewport();
    await expect.soft.poll(async () => {
      const [pagination, navigation] = await Promise.all([listPagination(page).boundingBox(), bottomBar.boundingBox()]);
      return Boolean(pagination && navigation && pagination.y + pagination.height <= navigation.y + 1);
    }, { message: `Phone pagination clears bottom navigation in ${theme} mode` }).toBe(true);
    await capture(page, testInfo, `reception-viewport-phone-bottom-${theme}`);

    for (const [device, viewport] of [['landscape-tablet', { width: 1024, height: 768 }], ['desktop', desktop]] as const) {
      await page.setViewportSize(viewport);
      await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
      await expect(device === 'desktop' ? receiptRow(page, record.id) : title(page, `Orden de Recepción #${record.id}`)).toBeInViewport();
      await capture(page, testInfo, `reception-viewport-${device}-${theme}`);
    }
  }
});

async function mockCreate(page: Page, stores: typeof active[], permissions = ['reception_order.create', 'reception_order.view']) {
  await syntheticPage(page, createPath, 'ReceptionOrders/Create/Index', () => ({
    purchaseOrders: [original, replacement], stores,
  }), permissions);
}

const desktopCreateNotesName = 'Notas de la recepción (opcional)';
const desktopCreateNotes = (page: Page) => page.getByRole('textbox', { name: desktopCreateNotesName, exact: true });
const createProductsCard = (page: Page) => page.locator('.p-card').filter({ has: title(page, 'Productos') });

async function openCreate(page: Page, stores: typeof active[], heading = 'Crear Orden de Recepción') {
  await mockCreate(page, stores);
  await page.goto(createPath);
  await expect(title(page, heading)).toBeVisible();
}

async function expectCompactReceptionHeader(page: Page, short: string, desktop: string, navigation: { back: boolean; list: boolean }) {
  const workspace = page.locator('.layout-main');
  const heading = workspace.getByRole('heading', { level: 1 });
  const back = button(workspace, 'Volver');
  const list = button(workspace, 'Ver listado');
  for (const width of [390, 320]) {
    await page.setViewportSize({ width, height: 844 });
    await expect(heading).toBeVisible();
    await expect(back).toHaveCount(Number(navigation.back));
    await expect(list).toHaveCount(Number(navigation.list));
    // Let the compact media query and any resize listeners settle before measuring.
    await page.evaluate(() => new Promise<void>(resolve => requestAnimationFrame(() => requestAnimationFrame(() => resolve()))));
    const label = await heading.evaluate(element => {
      const style = getComputedStyle(element);
      const range = document.createRange();
      range.selectNodeContents(element);
      const text = range.getBoundingClientRect();
      const font = Number.parseFloat(style.fontSize);
      const line = Number.parseFloat(style.lineHeight) || font * 1.4;
      let sticky = false;
      for (let node: Element | null = element; node && !node.matches('.layout-main'); node = node.parentElement) {
        if (getComputedStyle(node).position === 'sticky') sticky = true;
      }
      return { text: (element as HTMLElement).innerText.trim(), font, singleLine: text.height > 0 && text.height <= line + 1, sticky };
    });
    expect.soft(label, `${short} at ${width}px`).toEqual({ text: short, font: 20, singleLine: true, sticky: true });
    expect.soft(await workspace.getByRole('heading', { level: 1, name: short, exact: true }).count()).toBe(1);
    const titleBounds = await renderedBox(heading, true);
    for (const [action, beforeTitle] of [[back, true], [list, false]] as const) {
      if (!(beforeTitle ? navigation.back : navigation.list)) continue;
      await expect(action).toBeVisible();
      const bounds = await renderedBox(action);
      expect.soft(bounds.right - bounds.left).toBeGreaterThanOrEqual(44);
      expect.soft(bounds.right - bounds.left).toBeLessThanOrEqual(45);
      expect.soft(bounds.height).toBeGreaterThanOrEqual(44);
      expect.soft(bounds.height).toBeLessThanOrEqual(45);
      expect.soft(Math.abs(bounds.centerY - titleBounds.centerY), 'Icon and title share a row').toBeLessThanOrEqual(2);
      expect.soft(beforeTitle ? bounds.right <= titleBounds.left + 1 : bounds.left >= titleBounds.right - 1).toBe(true);
      expect.soft(bounds.left >= 0 && bounds.right <= width + 1).toBe(true);
      expect.soft(await action.locator('svg, .p-button-icon, .fa').first().isVisible()).toBe(true);
      expect.soft(await action.evaluate(element => {
        const hiddenLabels = Array.from(element.querySelectorAll('.sr-only'));
        return hiddenLabels.reduce((text, label) => text.replace(label.textContent ?? '', ''), (element as HTMLElement).innerText).trim();
      })).toBe('');
    }
  }
  if (navigation.back) {
    await back.focus();
    await expect(back).toBeFocused();
  }
  await page.setViewportSize({ width: 768, height: 844 });
  await expect(workspace.getByRole('heading', { level: 1, name: desktop, exact: true })).toBeVisible();
  if (navigation.back) await expect.soft(back, 'Volver keeps focus at 768 px').toBeFocused();
  await page.setViewportSize({ width: 390, height: 844 });
  if (navigation.back) await expect.soft(back, 'Volver keeps focus on return to 390 px').toBeFocused();
}

test('S20 compact reception headers preserve contextual and direct list navigation', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await mockCreate(page, [active], listGrants);
  await syntheticPage(page, editPath, 'ReceptionOrders/Edit/Index', () => ({ receptionOrder: reception, stores: [active] }), listGrants, listPath);
  await syntheticPage(page, showPath, 'ReceptionOrders/Show/Index', () => ({ receptionOrder: reception }), listGrants, listPath);
  await openList(page, listGrants, [], '?filter=REC-03&status=pending');
  const origin = page.url();
  const detailHeading = `Orden de Recepción #${reception.id}`;
  const shortDetail = `Recepción #${reception.id}`;
  const editHeading = `Editar Orden de Recepción #${reception.id}`;
  const shortEdit = `Editar recepción #${reception.id}`;
  const fromList = { back: true, list: false };
  const back = button(page, 'Volver');

  await button(page, 'Agregar orden de recepción').click();
  await expect(page).toHaveURL(url => url.pathname === createPath);
  await expectCompactReceptionHeader(page, 'Crear recepción', 'Crear Orden de Recepción', fromList);
  const notes = page.getByRole('textbox', { name: 'Notas', exact: true });
  await notes.fill('REC-03 BORRADOR COMPACTO');
  const warning = 'Tienes cambios sin guardar. ¿Salir de esta página sin guardarlos?';
  const prompts: string[] = [];
  page.once('dialog', async dialog => { prompts.push(dialog.message()); await dialog.dismiss(); });
  await back.click();
  expect(prompts).toEqual([warning]);
  await expect(notes).toHaveValue('REC-03 BORRADOR COMPACTO');
  page.once('dialog', async dialog => { prompts.push(dialog.message()); await dialog.accept(); });
  await back.click();
  await expect(page).toHaveURL(origin);
  expect(prompts).toEqual([warning, warning]);

  await button(page, `Más acciones: ${detailHeading}`).click();
  await button(page.getByRole('dialog', { name: detailHeading, exact: true }), 'Editar').click();
  await expect(page).toHaveURL(url => url.pathname === editPath);
  await expectCompactReceptionHeader(page, shortEdit, editHeading, fromList);
  await back.click();
  await expect(page).toHaveURL(origin);

  await button(listRow(page, 'Pendiente'), 'Ver').click();
  await expect(page).toHaveURL(url => url.pathname === showPath);
  await expectCompactReceptionHeader(page, shortDetail, detailHeading, fromList);
  await showEditAction(page.locator('.layout-main')).click();
  await expect(page).toHaveURL(url => url.pathname === editPath);
  await expectCompactReceptionHeader(page, shortEdit, editHeading, { back: true, list: true });
  await back.click();
  await expect(page).toHaveURL(url => url.pathname === showPath);
  await back.click();
  await expect(page).toHaveURL(origin);

  for (const [path, short, desktop] of [[editPath, shortEdit, editHeading], [showPath, shortDetail, detailHeading]] as const) {
    await page.goto(path);
    await expectCompactReceptionHeader(page, short, desktop, { back: false, list: true });
    await button(page, 'Ver listado').click();
    await expect(page).toHaveURL(url => url.pathname === listPath && !url.search);
    await expect(title(page, 'Órdenes de Recepción')).toBeVisible();
  }
});

test('Volver restores the filtered reception list that opened the detail', async ({ page }) => {
  await syntheticPage(page, showPath, 'ReceptionOrders/Show/Index', () => ({ receptionOrder: reception }), listGrants, listPath);
  await openList(page, listGrants, [], '?filter=REC-03&status=pending');
  const origin = page.url();

  await button(listRow(page, 'Pendiente'), 'Ver').click();
  await expect(title(page, `Orden de Recepción #${reception.id}`)).toBeVisible();
  await expect(button(page, 'Ver listado')).toHaveCount(0);
  await button(page, 'Volver').click();

  await expect(page).toHaveURL(origin);
  await expect(title(page, 'Órdenes de Recepción')).toBeVisible();
  const search = page.getByRole('textbox', { name: 'Buscar', exact: true })
    .or(page.getByRole('searchbox', { name: 'Buscar', exact: true }));
  await expect(search).toHaveValue('REC-03');
  await expect(listRow(page, 'Pendiente')).toBeVisible();
  await expect(listRow(page, 'Completado')).toHaveCount(0);
});

test('Volver from reception creation preserves the draft when declined and restores the purchase when confirmed', async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  await syntheticPage(page, purchasePath, 'PurchaseOrders/Show/Index', () => ({
    purchaseOrder: { ...original, can_create_reception: true, can_view_reception_history: true, reception_orders: [completed] },
    proofOfPaymentMedia: null,
  }), purchaseGrants, '/purchase-orders');
  await mockCreate(page, [active], purchaseGrants);
  await page.goto(purchasePath);
  const origin = page.url();
  await button(page, 'Crear Orden de Recepción').click();
  await expect(title(page, 'Crear Orden de Recepción')).toBeVisible();
  const creationUrl = page.url();
  const notes = desktopCreateNotes(page);
  await notes.fill('REC-03 BORRADOR');

  const prompts: string[] = [];
  const warning = 'Tienes cambios sin guardar. ¿Salir de esta página sin guardarlos?';
  let discard = false;
  page.on('dialog', async dialog => {
    prompts.push(dialog.message());
    if (discard) await dialog.accept();
    else await dialog.dismiss();
  });
  const back = button(page, 'Volver');
  await back.click();
  expect(prompts).toEqual([warning]);
  await expect(page).toHaveURL(creationUrl);
  await expect(notes).toHaveValue('REC-03 BORRADOR');

  discard = true;
  await back.click();
  await expect(page).toHaveURL(origin);
  await expect(title(page, `Orden de Compra #${original.id}`)).toBeVisible();
  expect(prompts).toEqual([warning, warning]);
});

test('Volver from authorized reception history restores the matching purchase detail', async ({ page }) => {
  const historyPath = `${listPath}/${completed.id}`;
  await syntheticPage(page, purchasePath, 'PurchaseOrders/Show/Index', () => ({
    purchaseOrder: { ...original, can_view_reception_history: true, reception_orders: [completed] },
    proofOfPaymentMedia: null,
  }), purchaseGrants, '/purchase-orders');
  await syntheticPage(page, historyPath, 'ReceptionOrders/Show/Index', () => ({ receptionOrder: completed }), purchaseGrants, listPath);
  await page.goto(purchasePath);
  const origin = page.url();
  const historyLink = page.getByRole('link', { name: `#${completed.id}`, exact: true });
  await historyLink.click();
  await expect(page).toHaveURL(new URL(historyPath, origin).href);
  await expect(title(page, `Orden de Recepción #${completed.id}`)).toBeVisible();

  await button(page, 'Volver').click();
  await expect(page).toHaveURL(origin);
  await expect(title(page, `Orden de Compra #${original.id}`)).toBeVisible();
  await expect(historyLink).toBeVisible();
});

test('an unconfirmed store-scoped origin falls back to the authorized reception list', async ({ page }) => {
  // The list row belonged to Centro; the current detail only attests the new store.
  await syntheticPage(page, showPath, 'ReceptionOrders/Show/Index', () => ({
    receptionOrder: { ...reception, store_id: active.id, store: active },
  }), listGrants, listPath);
  await openList(page, listGrants, [], `?store_id=${historical.id}&status=pending`);
  await button(listRow(page, 'Pendiente'), 'Ver').click();
  await expect(title(page, `Orden de Recepción #${reception.id}`)).toBeVisible();
  await expect(button(page, /^(Volver|Atrás)$/)).toHaveCount(0);
  await button(page, 'Ver listado').click();
  await expect(page).toHaveURL(url => url.pathname === listPath && !url.search);
  await expect(title(page, 'Órdenes de Recepción')).toBeVisible();
});

for (const mayViewList of [true, false]) {
  test(`direct reception creation has no Volver and ${mayViewList ? 'offers' : 'hides'} Ver listado`, async ({ page }) => {
    await mockCreate(page, [active], mayViewList ? ['reception_order.create', 'reception_order.view'] : ['reception_order.create']);
    await page.goto(createPath);
    await expect(title(page, 'Crear Orden de Recepción')).toBeVisible();
    await expect(button(page, /^(Volver|Atrás)$/)).toHaveCount(0);
    const list = button(page, 'Ver listado');
    if (mayViewList) {
      await expect(list).toBeVisible();
    } else {
      await expect(list).toHaveCount(0);
    }
    await expectCompactReceptionHeader(page, 'Crear recepción', 'Crear Orden de Recepción', { back: false, list: mayViewList });
  });
}

async function selectPurchase(page: Page, id: number) {
  await combo(page, /^Orden de Compra/).click();
  await page.getByRole('option').filter({ hasText: `#${id}` }).click();
}

const splitUnit = { ...unit, conversion_factor: 6 };
const splitVariant = replacement.line_items[0].product_variant;
const splitPurchaseItem = {
  ...replacement.line_items[0], unit: splitUnit, catalog_entry: { unit: splitUnit },
  product_variant: { ...splitVariant, identifier: 'REC-03-SKU-TE', has_expiration: true, product: {
    ...splitVariant.product, measurement_unit: { id: 2, name: 'Paquete', abbreviation: 'paq' },
  } },
};

async function openCreateWithTwoProducts(page: Page, {
  secondItem = splitPurchaseItem, chooseStore = true, stores = [active], dateFormat = 'YYYY-MM-DD',
} = {}) {
  await syntheticPage(page, createPath, 'ReceptionOrders/Create/Index', () => ({
    purchaseOrders: [{ ...original, line_items: [original.line_items[0], secondItem] }],
    stores,
  }), purchaseGrants, createPath, dateFormat);
  await page.goto(createPath);
  await selectPurchase(page, original.id);
  if (chooseStore) {
    await combo(page, /^Tienda Destino/).click();
    await page.getByRole('option', { name: active.name, exact: true }).click();
  }
}

async function expectSingleTablePerimeter(table: Locator, label: string) {
  await expect(table).toBeVisible();
  const frame = await table.evaluate(element => {
    const root = element.getBoundingClientRect();
    const tableElements = [element, ...Array.from(element.querySelectorAll('thead, tbody, tfoot, tr, td, th'))];
    const ancestors: Element[] = [];
    for (let parent = element.parentElement; parent && parent !== document.body; parent = parent.parentElement) ancestors.push(parent);
    const sides = ['top', 'right', 'bottom', 'left'] as const;
    const readBorders = (node: Element) => {
      const style = getComputedStyle(node);
      const widths = Object.fromEntries(sides.map(side => {
        const color = style.getPropertyValue(`border-${side}-color`);
        const paints = !/^(none|hidden)$/.test(style.getPropertyValue(`border-${side}-style`))
          && !/transparent|(?:,|\/)\s*0(?:\.0+)?\s*\)$/.test(color);
        return [side, paints ? parseFloat(style.getPropertyValue(`border-${side}-width`)) : 0];
      }));
      return { rect: node.getBoundingClientRect(), widths };
    };
    const tableBorders = tableElements.map(readBorders);
    const wrapperBorders = ancestors.map(readBorders);
    const collapsed = getComputedStyle(element).borderCollapse === 'collapse';
    const perimeter = Object.fromEntries(sides.map(side => {
      const horizontal = side === 'top' || side === 'bottom';
      const start = horizontal ? 'left' : 'top';
      const end = horizontal ? 'right' : 'bottom';
      return [side, [0.2, 0.5, 0.8].map(fraction => {
        const point = root[start] + (root[end] - root[start]) * fraction;
        const nearEdge = ({ rect, widths }: ReturnType<typeof readBorders>) =>
          Math.abs(rect[side] - root[side]) <= 2 && point > rect[start] && point < rect[end] ? widths[side] : 0;
        const widths = tableBorders.map(nearEdge);
        const tableWidth = collapsed ? Math.max(...widths) : widths.reduce((sum, width) => sum + width, 0);
        return tableWidth + wrapperBorders.reduce((sum, border) => sum + nearEdge(border), 0);
      })];
    }));
    const gridlines = Array.from(element.querySelectorAll('td, th')).map(readBorders).filter(({ rect, widths }) =>
      (widths.left > 0 && rect.left > root.left + 2) || (widths.right > 0 && rect.right < root.right - 2)).length;
    return { perimeter, gridlines };
  });
  expect.soft(frame, `${label}: one painted perimeter, no interior vertical borders`).toEqual({
    perimeter: { top: [1, 1, 1], right: [1, 1, 1], bottom: [1, 1, 1], left: [1, 1, 1] }, gridlines: 0,
  });
}

test('S14 Products DataTable header slot shares a single border with the table', async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  // The seeded admin already opens the real, empty desktop Products list.
  await page.goto('/products');
  await expect(title(page, 'Productos')).toBeVisible();
  const table = page.getByRole('table');
  await expect(table.getByText('No se encontraron productos', { exact: true })).toBeVisible();
  const seam = await table.evaluate(element => {
    const container = element.closest('.p-datatable-table-container');
    const header = container?.previousElementSibling;
    if (!container || !header?.matches('.p-datatable-header')) return null;
    const paintedWidth = (node: Element, side: 'top' | 'bottom') => {
      const style = getComputedStyle(node);
      const color = style.getPropertyValue(`border-${side}-color`);
      const paints = !/^(none|hidden)$/.test(style.getPropertyValue(`border-${side}-style`))
        && !/transparent|(?:,|\/)\s*0(?:\.0+)?\s*\)$/.test(color);
      return paints ? parseFloat(style.getPropertyValue(`border-${side}-width`)) : 0;
    };
    return {
      gap: container.getBoundingClientRect().top - header.getBoundingClientRect().bottom,
      width: paintedWidth(header, 'bottom') + paintedWidth(container, 'top'),
    };
  });
  expect(seam, 'Adjacent toolbar bottom and table-container top share exactly one painted CSS pixel').toEqual({ gap: 0, width: 1 });
});

async function expectFlushFocus(field: Locator, label: string) {
  await field.focus();
  await expect(field).toBeFocused();
  await expect.soft.poll(() => field.evaluate(element => {
    const fieldBounds = element.getBoundingClientRect();
    const paints = (color: string) => color && !/transparent|(?:,|\/)\s*0(?:\.0+)?\s*\)$/.test(color);
    for (let control: Element | null = element; control; control = control.parentElement) {
      const bounds = control.getBoundingClientRect();
      // A grouped date input may paint the ring on its tight input/trigger wrapper.
      if (Math.abs(bounds.top - fieldBounds.top) > 2 || Math.abs(bounds.bottom - fieldBounds.bottom) > 2) break;
      const style = getComputedStyle(control);
      const width = parseFloat(style.outlineWidth);
      const offset = parseFloat(style.outlineOffset);
      if (width > 0 && offset <= 0 && offset >= -width && !/^(none|hidden)$/.test(style.outlineStyle)
        && paints(style.outlineColor) && style.outlineColor !== style.backgroundColor) return true;
      if (style.boxShadow.split(/,(?![^()]*\))/).some(shadow => {
        const [x, y, blur, spread] = [...shadow.matchAll(/(-?[\d.]+)px/g)].map(match => Number(match[1]));
        const color = shadow.match(/(?:rgba?|oklch|color)\([^)]*\)/)?.[0] ?? '';
        return x === 0 && y === 0 && blur === 0 && spread > 0 && paints(color) && color !== style.backgroundColor;
      })) return true;
    }
    return false;
  }), { message: `${label}: visible focus ring is flush with the field or its tight control group` }).toBe(true);
}

for (const theme of ['dark', 'light'] as const) {
  test(`S14 operational desktop field focus and table perimeters in ${theme}`, async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1600, height: 1000 });
    await page.goto('/measurement-units');
    const units = page.getByRole('region', { name: 'Unidades de Medida', exact: true });
    await expect(units.getByRole('table').getByRole('cell', { name: 'Browser Metre', exact: true })).toBeVisible();
    if (theme === 'light') await lightTheme(page);
    await expectSingleTablePerimeter(units.getByRole('table'), 'Measurement Units');
    await capture(units, testInfo, `measurement-units-perimeter-desktop-${theme}`);
    await button(page, /^Agregar unidad de medida$/i).click();
    const editor = page.getByRole('dialog');
    await expectFlushFocus(editor.getByRole('textbox', { name: /^Nombre/ }), 'Measurement Units editor');
    await capture(editor, testInfo, `measurement-units-editor-focus-desktop-${theme}`);

    await openList(page, listGrants);
    if (theme === 'light') await lightTheme(page);
    await expectSingleTablePerimeter(page.getByRole('table'), 'Reception list');
    await capture(listResults(page), testInfo, `reception-list-perimeter-desktop-${theme}`);

    await openCreateWithTwoProducts(page);
    if (theme === 'light') await lightTheme(page);
    const products = page.getByRole('table', { name: 'Productos', exact: true });
    await expectSingleTablePerimeter(products, 'Create Products');
    const tea = products.getByRole('row').filter({ has: page.getByRole('rowheader', { name: /^REC-03 Té(?:\s|$)/ }) });
    await expectFlushFocus(tea.getByRole('textbox', { name: 'Identificador de Lote', exact: true }), 'Create inline lot identifier');
    await expectFlushFocus(tea.getByRole('spinbutton', { name: 'Recibido · REC-03 Té (Caja)', exact: true }), 'Create quantity');
    await expectFlushFocus(expiryInput(tea), 'Create expiry DatePicker');
    await capture(page, testInfo, `reception-create-table-and-expiry-focus-desktop-${theme}`);
  });
}

const phoneProduct = (page: Page, product: string) => createProductsCard(page).getByRole('button', { name: product });
const phoneProductSheet = (page: Page, product: string) => page.getByRole('dialog', { name: product, exact: true });
const phoneReceived = (sheet: Locator) => sheet.getByRole('spinbutton', { name: /^Recibido\b/i });

async function expectPhoneProgress(products: Locator, fraction: number) {
  const progress = products.getByRole('progressbar');
  await expect(progress).toBeVisible();
  await expect.poll(() => progress.evaluate(element => {
    if (element instanceof HTMLProgressElement) return element.position;
    const now = element.getAttribute('aria-valuenow');
    const min = Number(element.getAttribute('aria-valuemin') ?? 0);
    const max = Number(element.getAttribute('aria-valuemax') ?? 100);
    return now === null ? -1 : (Number(now) - min) / (max - min);
  })).toBeCloseTo(fraction, 2);
}

test('Create Products C on desktop summarizes, restores and submits a partial receipt without a preview', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  const endpoint = new URL(listPath, page.url()).href;
  const writes = observeRequests(page, listPath, 'POST');
  await page.route(endpoint, route => route.request().method() === 'POST' ? route.abort() : route.fallback());
  const packet = { id: 2, name: 'Paquete', conversion_factor: 1 };
  await openCreateWithTwoProducts(page, { secondItem: { ...splitPurchaseItem, unit: packet, catalog_entry: { unit: packet } } });
  const products = createProductsCard(page);
  const table = products.getByRole('table', { name: 'Productos', exact: true });
  // The same product names and units can appear in both the table body and the footer.
  const footerText = (name: string | RegExp) => products.getByText(name, { exact: true })
    .and(products.locator(':not(tbody, tbody *)')).filter({ visible: true });
  const teaTotal = footerText(/^(?:2\s+paquetes?|paquetes?\s*:?\s*2)$/i);
  await expect.soft(footerText(/^(?:3\s+cajas?|cajas?\s*:?\s*3)$/i)).toBeVisible();
  await expect.soft(teaTotal).toBeVisible();
  // The omitted tea has a required expiry that must not prevent saving the coffee.
  await button(page, 'Omitir · REC-03 Té').click();
  const quantity = page.getByRole('spinbutton', { name: 'Recibido · REC-03 Café (Caja)', exact: true });
  const identifier = page.getByRole('textbox', { name: 'Identificador de Lote', exact: true });
  await expect(quantity).toHaveValue('3');
  await expect(identifier).toHaveValue('');
  await quantity.fill('2');
  await quantity.press('Tab');
  await identifier.fill('REC-03-PARCIAL');
  await button(page, 'Omitir · REC-03 Café').click();
  await expect(identifier).toBeHidden();
  await button(page, 'Restaurar · REC-03 Café').click();
  await expect(quantity).toHaveValue('2');
  await expect(identifier).toHaveValue('REC-03-PARCIAL');

  const count = products.getByRole('status').filter({ hasText: /^1 de 2 productos para recibir$/ });
  const receivedTotal = footerText(/^(?:2\s+cajas?|cajas?\s*:?\s*2)$/i);
  const omittedName = footerText('REC-03 Té');
  const notes = products.getByRole('textbox', { name: desktopCreateNotesName, exact: true });
  const save = button(page, 'Guardar');
  await expect(count).toBeVisible();
  await expect.soft(receivedTotal).toBeVisible();
  await expect.soft(teaTotal).toHaveCount(0);
  await expect.soft(omittedName).toBeVisible();
  await expect.soft(page.getByText('Resumen', { exact: true }).filter({ visible: true })).toHaveCount(0);
  for (const name of ['Orden de Compra', 'Proveedor', 'Total OC']) {
    await expect.soft(footerText(name)).toHaveCount(0);
  }
  await expect.soft(page.getByRole('button', { name: 'Revisar recepción', exact: true, includeHidden: true })).toHaveCount(0);
  await expect.soft(page.getByRole('heading', { name: 'Vista previa de la recepción', exact: true, includeHidden: true })).toHaveCount(0);
  await expect(notes).toBeVisible();
  await expect(button(page, 'Guardar')).toHaveCount(1);
  await expect(save).toBeVisible();
  await expect.poll(async () => {
    const [grid, textarea, ...totals] = await Promise.all([table, notes, count, receivedTotal, omittedName].map(item => renderedBox(item)));
    const top = (box: typeof grid) => box.centerY - box.height / 2;
    const bottom = (box: typeof grid) => box.centerY + box.height / 2;
    return totals.every(total => top(total) >= bottom(grid) - 1 && bottom(total) <= top(textarea) + 1)
      && Math.abs(grid.left - textarea.left) <= 1 && Math.abs(grid.right - textarea.right) <= 1;
  }, { message: 'Totals follow the table and precede full-width notes' }).toBe(true);

  const visibleSave = button(page, 'Guardar');
  const actionRow = visibleSave.locator('..');
  const divider = page.locator('.layout-main').getByRole('separator');
  const rem = await page.locator('html').evaluate(element => parseFloat(getComputedStyle(element).fontSize));
  const expectSaveAction = async (preceding: Locator, divisor: 1 | 2 | 3, viewport: string) => {
    await expect.soft.poll(async () => {
      const [before, card, actions, submit] = await Promise.all([preceding, products, actionRow, visibleSave].map(item => renderedBox(item)));
      const rule = await divider.count() === 1 ? await renderedBox(divider) : null;
      const available = actions.right - actions.left;
      const top = (box: typeof actions) => box.centerY - box.height / 2;
      const bottom = (box: typeof actions) => box.centerY + box.height / 2;
      const near = (left: number, right: number) => Math.abs(left - right) <= 1;
      return {
        widthTier: available >= 56 * rem ? 3 : available >= 36 * rem ? 2 : 1,
        rowSpansContent: near(actions.left, card.left) && near(actions.right, card.right),
        saveFits: submit.height >= 48 && near(submit.right, actions.right) && near(submit.right - submit.left, available / divisor),
        dividerSpansRow: !!rule && near(rule.left, actions.left) && near(rule.right, actions.right) && Math.abs(rule.height - 1) <= 0.25,
        dividerSpacing: !!rule && top(rule) - bottom(card) >= 15.5 && bottom(before) <= bottom(card) && near(top(submit) - bottom(rule), 16),
      };
    }, { message: `${viewport}: width tier, full action row, 48 px Save, 1 px divider and at least 16 px on each side` }).toEqual({
      widthTier: divisor, rowSpansContent: true, saveFits: true, dividerSpansRow: true, dividerSpacing: true,
    });
  };
  await expectSaveAction(notes, 3, 'Desktop');
  await expectDarkContrast(page, testInfo, 'reception-create-c-footer-desktop-dark', [
    count, receivedTotal, omittedName, products.getByText(desktopCreateNotesName, { exact: true }),
  ]);

  const draft = 'REC-03 NOTAS EN REFLUJO';
  await notes.fill(draft);
  const compactNotes = products.getByRole('textbox', { name: 'Notas', exact: true });
  await page.setViewportSize({ width: 820, height: 1000 });
  await expect(page.getByText('Resumen', { exact: true }).filter({ visible: true })).toHaveCount(0);
  await expect(compactNotes).toHaveValue(draft);
  await expect(save).toBeVisible();
  await expectSaveAction(compactNotes, 2, 'Tablet');

  await page.setViewportSize({ width: 390, height: 844 });
  await expect(page.getByText('Resumen', { exact: true }).filter({ visible: true })).toHaveCount(0);
  await expect(page.getByRole('textbox', { name: 'Notas', exact: true })).toHaveCount(1);
  const phoneNotes = products.getByRole('textbox', { name: 'Notas', exact: true });
  await expect(phoneNotes).toHaveValue(draft);
  await expect(save).toBeVisible();
  await expectSaveAction(phoneNotes, 1, 'Phone');
  const outsideRows = (name: string | RegExp) => products.getByText(name, { exact: true })
    .and(products.locator(':not(button, button *)')).filter({ visible: true });
  await expect(outsideRows(/^(?:2\s+cajas?|cajas?\s*:?\s*2)$/i)).toBeVisible();
  await expect(outsideRows(/\b(?:1\s+(?:(?:de\s+2\s+)?productos?\s+)?(?:para recibir|incluidos?)|incluidos?:\s*1)\b/i)).toBeVisible();
  await expect(outsideRows(/\b(?:1\s+(?:productos?\s+)?omitidos?|omitidos?:\s*1)\b/i)).toBeVisible();
  await expect(outsideRows('REC-03 Té')).toHaveCount(0);
  for (const label of ['Orden de Compra', 'Proveedor', 'Total OC']) await expect(outsideRows(label)).toHaveCount(0);
  await expect(phoneProduct(page, 'REC-03 Té')).toContainText('Omitido');
  await expectPhoneProgress(products, 1);
  await phoneProduct(page, 'REC-03 Café').click();
  const coffeeSheet = phoneProductSheet(page, 'REC-03 Café');
  const phoneIdentifier = coffeeSheet.getByRole('textbox', { name: 'Identificador de Lote', exact: true });
  await expect(phoneReceived(coffeeSheet)).toHaveValue('2');
  await expect(phoneIdentifier).toHaveValue('REC-03-PARCIAL');
  await phoneIdentifier.fill('REC-03-REFLUJO-LOTE');

  await page.setViewportSize({ width: 1600, height: 1000 });
  await expect(coffeeSheet).toBeHidden();
  await expect(identifier).toHaveValue('REC-03-REFLUJO-LOTE');
  await identifier.fill('REC-03-PARCIAL');
  await expect(quantity).toHaveValue('2');
  await expect(notes).toHaveValue(draft);
  await notes.clear();
  expect(writes).toEqual([]);
  await notes.scrollIntoViewIfNeeded();
  await capture(page, testInfo, 'reception-create-c-footer-desktop-dark');

  const [request] = await Promise.all([
    page.waitForRequest(request => request.url() === endpoint && request.method() === 'POST'),
    save.click(),
  ]);
  expect(request.postDataJSON()).toEqual({
    purchase_order_id: original.id, store_id: active.id, reception_date: null, notes: null,
    items: [{ purchase_order_item_id: original.line_items[0].id, batches: [
      { purchase_unit_quantity: 2, loose_unit_quantity: 0, batch_identifier: 'REC-03-PARCIAL', expiry_date: null },
    ] }],
  });
  expect(writes).toEqual([endpoint]);
});

function visibleFieldError(scope: Locator, name: string | RegExp = 'Requerido') {
  // Screen-reader descriptions and cross-section summary links are not inline errors.
  return scope.getByText(name, { exact: true }).and(scope.locator(':not(.sr-only, .sr-only *, a, a *)')).filter({ visible: true });
}

function fieldErrorButton(scope: Page | Locator, label: RegExp) {
  return button(scope, new RegExp(`^(?=.*\\berror\\b)(?=.*(?:${label.source}))`, 'i'));
}

function fieldErrorPopover(page: Page, message: string) {
  return page.getByRole('dialog').and(page.locator('.p-popover')).filter({ hasText: message });
}

async function expectErrorTargetSize(trigger: Locator) {
  await expect.soft.poll(async () => {
    const bounds = await trigger.boundingBox();
    return bounds ? Math.min(bounds.width, bounds.height) : 0;
  }, { message: 'Rendered error button is at least 44 × 44 CSS pixels' }).toBeGreaterThanOrEqual(44);
}

function expiryInput(scope: Page | Locator) {
  // DatePicker can give its calendar trigger a label too; assertions target the input.
  return scope.getByLabel(/^Fecha de Vencimiento\b/).and(scope.locator('input'));
}

function isRed(locator: Locator, property: 'color' | 'backgroundColor' = 'color') {
  return locator.evaluate((element, cssProperty) => {
    const sample = document.createElement('canvas').getContext('2d');
    if (!sample) return false;
    sample.fillStyle = getComputedStyle(element)[cssProperty];
    sample.fillRect(0, 0, 1, 1);
    const [red, green, blue] = sample.getImageData(0, 0, 1, 1).data;
    return red > green && red > blue;
  }, property);
}

async function expectRedMarkers(scope: Locator, count: number) {
  const markers = scope.getByText('*', { exact: true });
  await expect.soft(markers).toHaveCount(count);
  for (const marker of await markers.all()) {
    await expect.soft(marker).toBeVisible();
    await expect.soft.poll(() => isRed(marker), { message: 'Required asterisk is red' }).toBe(true);
  }
}

test('Create Products C warns about three missing fields and focuses the first', async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  const writes = observeRequests(page, listPath, 'POST');
  const endpoint = new URL(listPath, page.url()).href;
  await page.route(endpoint, route => route.request().method() === 'POST' ? route.abort() : route.fallback());
  await openCreateWithTwoProducts(page, { chooseStore: false });
  const store = combo(page, /^Tienda Destino/);
  const quantity = page.getByRole('spinbutton', { name: 'Recibido · REC-03 Café (Caja)', exact: true });
  const products = page.getByRole('table', { name: 'Productos', exact: true });
  const tea = products.getByRole('row').filter({ has: page.getByRole('rowheader', { name: /^REC-03 Té(?:\s|$)/ }) });
  const expiry = expiryInput(tea);
  const details = page.locator('.p-card').filter({ has: store });
  await expectRedMarkers(details, 2);
  await expect.soft(products.getByText('*', { exact: true })).toHaveCount(0);
  await expect.soft(page.getByText(/^\*\s*Vencimiento obligatorio$/)).toHaveCount(0);
  await expect(quantity).toHaveJSProperty('required', true);
  await expect(expiry).toHaveJSProperty('required', true);
  const notes = desktopCreateNotes(page);
  await notes.fill('REC-03 BORRADOR LOCAL');
  const save = button(page, 'Guardar');
  await save.evaluate(element => {
    const observer = new MutationObserver(records => {
      const loadingIcon = '.p-button-loading-icon';
      if (records.some(record => Array.from(record.addedNodes).some(node =>
        node instanceof Element && (node.matches(loadingIcon) || node.querySelector(loadingIcon))))) {
        element.setAttribute('data-test-validation-spun', 'true');
        observer.disconnect();
      }
    });
    observer.observe(element, { childList: true, subtree: true });
  });
  await quantity.clear();
  await save.click();

  const warning = page.locator('.p-toast-message-warn').getByText('Hay 3 campos pendientes de completar', { exact: true });
  await expect(warning).toBeVisible();
  await expect(store).toBeFocused();
  await expect(save).toBeEnabled();
  await expect(save).not.toHaveAttribute('data-test-validation-spun', 'true');
  await expect(save.locator('.p-button-loading-icon')).toHaveCount(0);
  await expect(notes).toHaveValue('REC-03 BORRADOR LOCAL');
  await expectRedMarkers(details, 2);
  await expect.soft(products.getByText('*', { exact: true })).toHaveCount(0);
  await expect.soft(visibleFieldError(details, /^(Requerido|La tienda es requerida|store_id is a required field)$/i)).toHaveCount(0);
  await expect.soft(visibleFieldError(products)).toHaveCount(0);
  for (const section of [details, products]) {
    await expect.soft(section.locator('.fa-circle-exclamation').filter({ visible: true })).toHaveCount(0);
    await expect.soft(button(section, /error/i)).toHaveCount(0);
  }
  await expect(store).toHaveAccessibleDescription(/\S/);
  for (const input of [store, quantity, expiry]) await expect(input).toHaveAttribute('aria-invalid', 'true');
  await expect(quantity).toHaveAccessibleDescription('Requerido');
  await expect(expiry).toHaveAccessibleDescription('Requerido');

  await store.click();
  await page.getByRole('option', { name: active.name, exact: true }).click();
  await expect(store).not.toHaveAttribute('aria-invalid', 'true');
  await expectRedMarkers(details, 2);
  await expect(products.locator('.fa-circle-exclamation').filter({ visible: true })).toHaveCount(0);
  await expect(button(products, /error/i)).toHaveCount(0);
  await expect(quantity).toHaveAttribute('aria-invalid', 'true');
  await expect(expiry).toHaveAttribute('aria-invalid', 'true');
  await expect(quantity).toHaveAccessibleDescription('Requerido');
  await expect(expiry).toHaveAccessibleDescription('Requerido');
  expect(writes).toEqual([]);
});

function renderedBox(locator: Locator, text = false) {
  return locator.evaluate((element, measureText) => {
    const range = document.createRange();
    if (measureText) range.selectNodeContents(element);
    const { left, right, top, height } = measureText ? range.getBoundingClientRect() : element.getBoundingClientRect();
    return { left, right, centerY: top + height / 2, height };
  }, text);
}

async function expectCentered(entries: { locator: Locator; text?: boolean }[], description: string) {
  await expect.soft.poll(async () => {
    const bounds = await Promise.all(entries.map(({ locator, text }) => renderedBox(locator, text)));
    const centers = bounds.map(({ centerY }) => centerY);
    return Math.max(...centers) - Math.min(...centers);
  }, { message: description }).toBeLessThanOrEqual(1);
}

test('Create Products C aligns desktop product tracks and merges omitted cells', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  const teaName = 'REC-03 Té de manzanilla con hierbas y flores de la cosecha de temporada';
  await openCreateWithTwoProducts(page, { secondItem: {
    ...splitPurchaseItem,
    product_variant: { ...splitPurchaseItem.product_variant, name: teaName, product: { ...splitPurchaseItem.product_variant.product, name: teaName } },
  } });
  const products = page.getByRole('table', { name: 'Productos', exact: true });
  const tea = products.getByRole('row').filter({ has: page.getByRole('rowheader').filter({ hasText: teaName }) });
  const name = tea.getByText(teaName, { exact: true });
  await expect(name).toBeVisible();
  expect(await name.evaluate(element => {
    const range = document.createRange();
    range.selectNodeContents(element);
    return range.getClientRects().length;
  })).toBeGreaterThan(1);
  const sku = tea.getByText('REC-03-SKU-TE', { exact: true });
  const available = tea.getByText('2', { exact: true });
  const availabilityUnit = tea.getByRole('cell').filter({ has: page.getByText('2', { exact: true }) }).getByText('Caja', { exact: true });
  const receivedName = `Recibido · ${teaName} (Caja)`;
  const received = tea.getByRole('spinbutton', { name: receivedName, exact: true });
  const receivedUnit = tea.getByRole('cell').filter({ has: page.getByRole('spinbutton', { name: receivedName, exact: true }) }).getByText('Caja', { exact: true });
  const identifier = tea.getByRole('textbox', { name: 'Identificador de Lote', exact: true });
  const expiry = expiryInput(tea);
  const split = button(tea, `Dividir en lotes · ${teaName}`);
  const omit = button(tea, `Omitir · ${teaName}`);
  const equivalence = tea.getByText(/^1 Caja = 6\b/);
  await expect(equivalence).toBeVisible();
  await Promise.all([
    expectCentered([
      { locator: name, text: true }, { locator: available, text: true },
      ...[received, identifier, expiry, split, omit].map(locator => ({ locator })),
    ], 'Desktop primary product controls share a vertical center'),
    expectCentered([sku, availabilityUnit, receivedUnit].map(locator => ({ locator, text: true })), 'Desktop secondary SKU and units share a vertical center'),
    expect.soft.poll(async () => {
      const [input, unitText, productName, productSku, availableCount, availableUnit] = await Promise.all([
        renderedBox(received), ...[receivedUnit, name, sku, available, availabilityUnit].map(item => renderedBox(item, true)),
      ]);
      return Math.max(
        Math.abs(input.right - unitText.right), Math.abs(productName.left - productSku.left),
        Math.abs(availableCount.right - availableUnit.right),
      );
    }, { message: 'SKU and units sit under their values; the received unit uses the actual input edge' }).toBeLessThanOrEqual(1),
  ]);
  expect((await renderedBox(received)).height).toBeGreaterThanOrEqual(44);
  expect((await renderedBox(sku, true)).centerY).toBeGreaterThan((await renderedBox(name, true)).centerY);
  expect((await renderedBox(equivalence, true)).centerY).toBeGreaterThan((await renderedBox(sku, true)).centerY);

  await identifier.fill('REC-03-ALINEADO');
  await omit.click();
  const omittedCell = tea.getByRole('cell', { name: 'Omitido de esta recepción', exact: true });
  const omittedTag = omittedCell.locator('.p-tag-secondary').getByText('Omitido de esta recepción', { exact: true });
  const restoreName = `Restaurar · ${teaName}`;
  const restore = button(tea, restoreName);
  await expect(omittedCell).toHaveAttribute('colspan', '3');
  await expect(omittedTag).toBeVisible();
  await expect(equivalence).toBeHidden();
  await expect(identifier).toBeHidden();
  await Promise.all([
    expectCentered([
      { locator: name, text: true }, { locator: available, text: true }, { locator: omittedTag }, { locator: restore },
    ], 'Omitted state preserves the primary product track'),
    expectCentered([sku, availabilityUnit].map(locator => ({ locator, text: true })), 'Omitted state preserves the secondary product track'),
    expect.soft.poll(async () => {
      const actions = tea.getByRole('cell').filter({ has: button(page, restoreName) });
      const [cell, tag, actionCell, restoreButton] = await Promise.all([omittedCell, omittedTag, actions, restore].map(item => renderedBox(item)));
      return Math.max(
        Math.abs((cell.left + cell.right - tag.left - tag.right) / 2),
        Math.abs((actionCell.left + actionCell.right - restoreButton.left - restoreButton.right) / 2),
      );
    }, { message: 'The secondary tag and restore action are centered in their cells' }).toBeLessThanOrEqual(1),
  ]);
  await tea.scrollIntoViewIfNeeded();
  await capture(page, testInfo, 'reception-create-c-omitted-desktop-dark');
  await restore.click();
  await expect(identifier).toHaveValue('REC-03-ALINEADO');
  await expect(equivalence).toBeVisible();
});

test('Create Products C aligns desktop lot inputs with required and explanatory errors', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  const writes = observeRequests(page, listPath, 'POST');
  const endpoint = new URL(listPath, page.url()).href;
  await page.route(endpoint, route => route.request().method() === 'POST' ? route.abort() : route.fallback());
  await openCreateWithTwoProducts(page);
  await button(page, 'Omitir · REC-03 Café').click();
  await button(page, 'Dividir en lotes · REC-03 Té').click();

  const distribution = page.getByRole('region', { name: 'Distribución por lote · REC-03 Té', exact: true });
  const lots = distribution.getByRole('listitem');
  await expect(lots).toHaveCount(2);
  await expect.soft(distribution.getByText('*', { exact: true })).toHaveCount(0);
  const products = page.getByRole('table', { name: 'Productos', exact: true });
  const tea = products.getByRole('row').filter({ has: page.getByRole('rowheader', { name: /^REC-03 Té(?:\s|$)/ }) });
  const addLot = button(distribution, 'Agregar otro lote');
  await Promise.all([
    expectCentered([
      { locator: tea.getByRole('spinbutton', { name: 'Recibido · REC-03 Té (Caja)', exact: true }) },
      { locator: tea.getByText('2 lotes', { exact: true }), text: true },
      { locator: tea.getByText('Distribución incompleta', { exact: true }) },
      { locator: button(tea, 'Ocultar lotes · REC-03 Té') },
    ], 'Split lot count and status align with the primary controls'),
    expect.soft.poll(async () => {
      const [region, add] = await Promise.all([renderedBox(distribution), renderedBox(addLot)]);
      return Math.abs(region.right - add.right);
    }, { message: 'Agregar otro lote aligns to the desktop distribution right edge' }).toBeLessThanOrEqual(1),
  ]);
  const deleteLot = button(lots.nth(1), 'Eliminar lote 2 · REC-03 Té');
  const deleteIcon = deleteLot.locator('.fa-trash-can');
  await expect.soft.poll(() => isRed(deleteIcon), { message: 'Resting lot delete is neutral' }).toBe(false);
  await deleteLot.hover();
  await expect.soft.poll(() => isRed(deleteIcon), { message: 'Hovered lot delete is danger' }).toBe(true);
  await lots.nth(1).getByText('Lote 2', { exact: true }).hover();
  await page.keyboard.press('Tab');
  await deleteLot.focus();
  await expect(deleteLot).toBeFocused();
  await expect.soft.poll(() => isRed(deleteIcon), { message: 'Keyboard-focused lot delete is danger' }).toBe(true);
  await deleteLot.press('Enter');
  const confirmation = page.getByRole('dialog', { name: 'Eliminar lote', exact: true });
  await expect(confirmation).toBeVisible();
  await expect.soft.poll(() => isRed(button(confirmation, 'Eliminar lote'), 'backgroundColor'), { message: 'Delete confirmation stays danger' }).toBe(true);
  await button(confirmation, 'Cancelar').click();
  await expect(confirmation).toBeHidden();
  await expect(lots).toHaveCount(2);

  const fields = (lot: Locator) => [
    lot.getByRole('spinbutton', { name: /^Cajas?\b/ }),
    lot.getByRole('spinbutton', { name: /^(Paquetes sueltos|Unidades sueltas)\b/ }),
    lot.getByRole('textbox', { name: /^Identificador de Lote\b/ }),
    expiryInput(lot),
  ];
  const firstLot = fields(lots.nth(0));
  const secondLot = fields(lots.nth(1));
  const [secondQuantity] = secondLot;
  await secondQuantity.clear();
  for (const [quantity, loose, identifier, expiry] of [firstLot, secondLot]) {
    await expect(identifier).toHaveValue('');
    await expect(identifier).toHaveJSProperty('required', false);
    for (const field of [quantity, loose, expiry]) await expect(field).toHaveJSProperty('required', true);
    await expect(expiry).toHaveValue('');
  }
  await button(page, 'Guardar').click();
  await expect(secondQuantity).toHaveAccessibleDescription('Requerido');
  await expect.soft(visibleFieldError(distribution)).toHaveCount(0);

  const expectAligned = async (inputs: Locator[], label: string) => {
    await expect.soft.poll(async () => {
      const boxes = await Promise.all(inputs.map(input => input.boundingBox()));
      const rendered = boxes.filter(box => box !== null);
      if (rendered.length !== boxes.length) return Infinity;
      const tops = rendered.map(box => box.y);
      const heights = rendered.map(box => box.height);
      return Math.max(Math.max(...tops) - Math.min(...tops), Math.max(...heights) - Math.min(...heights));
    }, { message: `${label}: input tops and heights match` }).toBeLessThanOrEqual(0.5);
  };
  await Promise.all([
    expectAligned(firstLot, 'Lot 1 with a missing expiry'),
    expectAligned(secondLot, 'Lot 2 with a missing expiry and quantity'),
  ]);
  await distribution.scrollIntoViewIfNeeded();
  await capture(page, testInfo, 'reception-create-c-required-lots-desktop-dark');

  await secondQuantity.fill('3');
  const explanation = 'Ingresa un número entero de 0 a 2.';
  const quantityErrorButton = fieldErrorButton(lots.nth(1), /Caja/);
  const popover = fieldErrorPopover(page, explanation);
  await expect.soft(visibleFieldError(distribution, explanation)).toHaveCount(0);
  await expect(secondQuantity).toHaveAccessibleDescription(explanation);
  await expect(secondQuantity).toHaveAttribute('aria-invalid', 'true');
  await expectErrorTargetSize(quantityErrorButton);
  await quantityErrorButton.hover();
  await expect(popover).toBeVisible();
  const outside = lots.nth(1).getByText('Lote 2', { exact: true });
  await outside.hover();
  await expect(popover).toBeHidden();
  await quantityErrorButton.focus();
  await expect(popover).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(popover).toBeHidden();
  await quantityErrorButton.click();
  await outside.hover();
  await expect(popover).toBeVisible();
  await outside.click();
  await expect(popover).toBeHidden();
  await Promise.all([
    expectAligned(firstLot, 'Lot 1 with the adjacent explanatory error'),
    expectAligned(secondLot, 'Lot 2 with the explanatory quantity error'),
  ]);
  await secondQuantity.fill('0');
  const zeroQuantityError = 'Asigna una cantidad mayor que cero o elimina el lote.';
  await expect(secondQuantity).toHaveAccessibleDescription(zeroQuantityError);
  await quantityErrorButton.hover();
  const zeroQuantityPopover = fieldErrorPopover(page, zeroQuantityError);
  await expect(zeroQuantityPopover).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(zeroQuantityPopover).toBeHidden();
  await secondQuantity.fill('1');
  await expect(quantityErrorButton).toHaveCount(0);
  await expect(secondQuantity).not.toHaveAccessibleDescription(explanation);
  await expect(secondQuantity).not.toHaveAccessibleDescription(zeroQuantityError);
  expect(writes).toEqual([]);
});

test('Create Products C marks required expiry and preserves unrelated local errors and summary links', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  const otherStore = { ...active, id: 8303, name: 'REC-03 Sur', code: 'SUR' };
  await openCreateWithTwoProducts(page, { stores: [active, otherStore] });
  const products = page.getByRole('table', { name: 'Productos', exact: true });
  const tea = products.getByRole('row').filter({ has: page.getByRole('rowheader', { name: /^REC-03 Té(?:\s|$)/ }) });
  await tea.scrollIntoViewIfNeeded();
  await expect.soft(expiryInput(tea)).toHaveJSProperty('required', true);
  await expect.soft(tea.getByText('*', { exact: true })).toHaveCount(0);

  await button(page, 'Omitir · REC-03 Té').click();
  const quantity = page.getByRole('spinbutton', { name: 'Recibido · REC-03 Café (Caja)', exact: true });
  const identifier = page.getByRole('textbox', { name: 'Identificador de Lote', exact: true });
  await quantity.fill('2');
  await quantity.press('Tab');
  await identifier.fill('REC-03-REVISAR');

  const identifierError = 'REC-03: revisa el identificador de lote.';
  const quantityError = 'REC-03: revisa la cantidad recibida.';
  const notesError = 'REC-03: revisa las notas.';
  const storeError = 'REC-03: selecciona otro destino.';
  const samePage = JSON.parse((await page.locator('script[data-page="app"][type="application/json"]').textContent()) ?? '');
  const endpoint = new URL(listPath, page.url()).href;
  await page.route(endpoint, async route => {
    if (route.request().method() !== 'POST') return route.fallback();
    await route.fulfill({ headers: { 'x-inertia': 'true' }, json: {
      ...samePage, props: { ...samePage.props, errors: {
        'items.0.batches.0.batch_identifier': identifierError,
        'items.0.batches.0.purchase_unit_quantity': quantityError,
        notes: notesError,
        store_id: storeError,
      } },
    } });
  });
  await button(page, 'Guardar').click();
  const notes = desktopCreateNotes(page);
  const closingCard = createProductsCard(page);
  const form = page.locator('.layout-main');
  const store = combo(page, /^Tienda Destino/);
  const details = page.locator('.p-card').filter({ has: store });
  const storeErrorButton = fieldErrorButton(details, /Tienda Destino/);
  const identifierErrorButton = fieldErrorButton(products, /Identificador de Lote/);
  const receivedErrorButton = fieldErrorButton(products, /Recibido/);
  const notesErrorButton = button(closingCard, 'Error: Notas');
  const errorNavigation = closingCard.getByRole('navigation', { name: 'Por favor revisa los errores en el formulario', exact: true });
  const errorLink = (name: string) => errorNavigation.getByRole('link', { name, exact: true });
  const identifierLink = errorLink(identifierError);
  const quantityLink = errorLink(quantityError);
  const notesLink = errorLink(notesError);
  await expect(page.locator('.p-toast-message-warn').getByText('Hay 4 campos pendientes de completar', { exact: true })).toBeVisible();
  await expect(store).toBeFocused();
  // Role-based lookup confirms that collapsed navigation stays exposed to assistive technology.
  for (const message of [identifierError, quantityError, notesError]) {
    await expect.soft(page.getByRole('link', { name: message, exact: true })).toHaveCount(1);
    await expect(errorLink(message)).toHaveCount(1);
  }
  const expectCollapsedErrorNavigation = async () => {
    await expect.soft.poll(async () => {
      const bounds = await errorNavigation.boundingBox();
      return bounds ? Math.min(bounds.width, bounds.height) : Infinity;
    }, { message: 'Unfocused error navigation is visually collapsed, not removed' }).toBeLessThanOrEqual(1);
  };
  await expectCollapsedErrorNavigation();
  for (const [input, trigger, message] of [
    [store, storeErrorButton, storeError],
    [identifier, identifierErrorButton, identifierError],
    [quantity, receivedErrorButton, quantityError],
    [notes, notesErrorButton, notesError],
  ] as const) {
    await expect(input).toHaveAccessibleDescription(message);
    await expect(input).toHaveAttribute('aria-invalid', 'true');
    await expect.soft(visibleFieldError(form, message)).toHaveCount(0);
    await expectErrorTargetSize(trigger);
    await trigger.hover();
    const popover = fieldErrorPopover(page, message);
    await expect(popover).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(popover).toBeHidden();
  }

  await identifierErrorButton.click();
  const pinnedIdentifierHelp = fieldErrorPopover(page, identifierError);
  await expect(pinnedIdentifierHelp).toBeVisible();
  const receivedHelp = fieldErrorPopover(page, quantityError);
  await receivedErrorButton.focus();
  await expect(receivedErrorButton).toBeFocused();
  await expect(receivedHelp).toBeVisible();
  await expect(pinnedIdentifierHelp).toBeHidden();
  await page.keyboard.press('Escape');
  await expect(receivedHelp).toBeHidden();

  await expect(store).toHaveAccessibleDescription(storeError);
  await store.click();
  await page.getByRole('option', { name: otherStore.name, exact: true }).click();
  await expect(store).toContainText(otherStore.name);
  // Wait for the destination's error to clear before checking the unrelated messages.
  await expect(storeErrorButton).toHaveCount(0);
  await expect(store).not.toHaveAccessibleDescription(storeError);
  await expect.soft(notesErrorButton).toBeVisible();
  await expect.soft(identifierErrorButton).toBeVisible();
  await expect.soft(receivedErrorButton).toBeVisible();
  await expect.soft(notes).toHaveAccessibleDescription(notesError);
  await expect.soft(identifier).toHaveAccessibleDescription(identifierError);
  await expect.soft(quantity).toHaveAccessibleDescription(quantityError);

  await notes.press('Tab');
  await expect(errorNavigation.getByRole('link').first()).toBeFocused();
  for (const [name, link] of [['quantity', quantityLink], ['notes', notesLink], ['identifier', identifierLink]] as const) {
    await link.focus();
    await expect(link).toBeFocused();
    await expect(link).toBeInViewport({ ratio: 0.9 });
    await expectDarkContrast(page, testInfo, `reception-create-c-summary-error-link-${name}-dark`, [link]);
  }
  await identifierLink.press('Enter');
  await expect(identifier).toBeFocused();
  await identifier.fill('REC-03-CORREGIDO');
  await expect(identifier).not.toHaveAccessibleDescription(identifierError);
  await expect(identifierErrorButton).toHaveCount(0);
  await expect(identifierLink).toHaveCount(0);
  await expect.soft(quantityLink).toHaveCount(1);
  await expect.soft(notesLink).toHaveCount(1);
  await expectCollapsedErrorNavigation();
  await expect(receivedErrorButton).toBeVisible();
  await expect(notesErrorButton).toBeVisible();
  await expect(quantity).toHaveAccessibleDescription(quantityError);
  await expect(notes).toHaveAccessibleDescription(notesError);
  await notes.fill('REC-03-NOTAS-CORREGIDAS');
  await expect(notesErrorButton).toHaveCount(0);
  await expect(notes).not.toHaveAccessibleDescription(notesError);
  await expect(receivedErrorButton).toBeVisible();
  await expect(quantity).toHaveAccessibleDescription(quantityError);
});

test('Create Products C preserves each keystroke of an inline ISO expiry', async ({ page }) => {
  await openCreateWithTwoProducts(page, { dateFormat: 'YYYY-MM-DD' });
  await button(page, 'Omitir · REC-03 Café').click();
  const inlineExpiry = expiryInput(page);
  await expect(inlineExpiry).toHaveAttribute('role', 'combobox');
  await expect(inlineExpiry).toHaveValue('');
  const isoDate = '2028-02-14';
  const drafts: string[] = [];
  for (const key of isoDate) {
    await inlineExpiry.pressSequentially(key);
    drafts.push(await inlineExpiry.inputValue());
  }
  expect.soft(drafts).toEqual(Array.from(isoDate, (_, index) => isoDate.slice(0, index + 1)));
  await inlineExpiry.press('Tab');
  await expect(inlineExpiry).toHaveValue(isoDate);
});

test('Create Products C uses expiry calendars and preserves configured drafts and ISO dates', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  const writes = observeRequests(page, listPath, 'POST');
  const endpoint = new URL(listPath, page.url()).href;
  await page.route(endpoint, route => route.request().method() === 'POST' ? route.abort() : route.fallback());
  await openCreateWithTwoProducts(page, { dateFormat: 'DD/MM/YYYY' });
  await button(page, 'Omitir · REC-03 Café').click();

  const chooseCalendarDay = async (field: Locator, day: string, location: 'inline' | 'split') => {
    await expect(field).toHaveAttribute('role', 'combobox');
    const calendar = page.getByRole('dialog').filter({ has: page.getByRole('grid') });
    await field.click();
    await expect.soft(calendar, `S15 ${location} expiry opens on input click`).toBeVisible();
    if (await calendar.isVisible()) {
      await expect(field).toBeFocused();
      await page.keyboard.press('Escape');
      await expect(calendar).toBeHidden();
      await expect(field).toBeFocused();
      await field.click();
      await expect.soft(calendar, `S15 ${location} expiry reopens on click while still focused`).toBeVisible();
      if (await calendar.isVisible()) {
        if (location === 'split') await capture(calendar, testInfo, 'reception-create-split-calendar-click-desktop-dark');
        await page.keyboard.press('Escape');
        await expect(calendar).toBeHidden();
      }
    }
    await field.press('ArrowDown');
    await expect(calendar).toBeVisible();
    await calendar.getByRole('gridcell', { name: day, exact: true }).getByText(day, { exact: true }).click();
    await expect(calendar).toBeHidden();
  };
  const inlineExpiry = expiryInput(page);
  await expect(inlineExpiry).toHaveValue('');
  await expect(inlineExpiry).toHaveAttribute('role', 'combobox');
  await inlineExpiry.fill('14/02/2028');
  await inlineExpiry.press('Tab');
  await expect(inlineExpiry).toHaveValue('14/02/2028');
  await chooseCalendarDay(inlineExpiry, '15', 'inline');
  await expect(inlineExpiry).toHaveValue('15/02/2028');

  // Insert both dates in one edit, as when pasting, without using the system clipboard.
  const doublePastedDate = '15/02/2028 16/02/2028';
  await inlineExpiry.focus();
  await inlineExpiry.selectText();
  await page.keyboard.insertText(doublePastedDate);
  await inlineExpiry.press('Tab');
  await expect.soft(inlineExpiry).toHaveValue(doublePastedDate);
  await button(page, 'Guardar').click();
  await Promise.all([
    expect.soft(inlineExpiry).toBeFocused(),
    expect.soft(inlineExpiry).toHaveAccessibleDescription('Ingresa una fecha de vencimiento válida.'),
    expect.soft(inlineExpiry).toHaveValue(doublePastedDate),
  ]);
  expect.soft(writes).toEqual([]);

  await inlineExpiry.fill('15/02');
  await inlineExpiry.press('Tab');
  await expect(inlineExpiry).toHaveValue('15/02');
  await button(page, 'Guardar').click();
  await expect(inlineExpiry).toBeFocused();
  await expect(inlineExpiry).toHaveAccessibleDescription('Ingresa una fecha de vencimiento válida.');
  await expect(inlineExpiry).toHaveValue('15/02');
  expect(writes).toEqual([]);
  await inlineExpiry.clear();
  await inlineExpiry.press('Tab');
  await expect(inlineExpiry).toHaveValue('');
  await expect(inlineExpiry).toHaveAccessibleDescription('Requerido');
  await inlineExpiry.fill('15/02/2028');
  await inlineExpiry.press('Tab');
  await button(page, 'Dividir en lotes · REC-03 Té').click();

  const distribution = page.getByRole('region', { name: 'Distribución por lote · REC-03 Té', exact: true });
  const lots = distribution.getByRole('listitem');
  await expect(lots).toHaveCount(2);
  const splitExpiry = expiryInput(lots.nth(1));
  await expect(expiryInput(lots.nth(0))).toHaveValue('15/02/2028');
  await expect(splitExpiry).toHaveValue('');
  await expect(splitExpiry).toHaveAttribute('role', 'combobox');
  await splitExpiry.fill('09/04/2028');
  await splitExpiry.press('Tab');
  await chooseCalendarDay(splitExpiry, '10', 'split');
  await expect(splitExpiry).toHaveValue('10/04/2028');
  for (const lot of await lots.all()) await lot.getByRole('spinbutton', { name: /^Cajas?\b/ }).fill('1');
  await splitExpiry.fill('10/04');
  await splitExpiry.press('Tab');
  await button(page, 'Ocultar lotes · REC-03 Té').click();
  await button(page, 'Ver lotes · REC-03 Té').click();
  await expect(splitExpiry).toHaveValue('10/04');
  await button(page, 'Guardar').click();
  await expect(splitExpiry).toBeFocused();
  await expect(splitExpiry).toHaveAccessibleDescription('Ingresa una fecha de vencimiento válida.');
  expect(writes).toEqual([]);
  await splitExpiry.clear();
  await splitExpiry.press('Tab');
  await expect(splitExpiry).toHaveValue('');
  await expect(splitExpiry).toHaveAccessibleDescription('Requerido');
  await splitExpiry.fill('10/04/2028');
  await splitExpiry.press('Tab');
  await distribution.scrollIntoViewIfNeeded();
  await capture(page, testInfo, 'reception-create-c-dates-desktop-dark');

  const [request] = await Promise.all([
    page.waitForRequest(request => request.url() === endpoint && request.method() === 'POST'),
    button(page, 'Guardar').click(),
  ]);
  expect(request.postDataJSON()).toEqual({
    purchase_order_id: original.id, store_id: active.id, reception_date: null, notes: null,
    items: [{ purchase_order_item_id: splitPurchaseItem.id, batches: [
      { purchase_unit_quantity: 1, loose_unit_quantity: 0, expiry_date: '2028-02-15', batch_identifier: null },
      { purchase_unit_quantity: 1, loose_unit_quantity: 0, expiry_date: '2028-04-10', batch_identifier: null },
    ] }],
  });
  expect(writes).toEqual([endpoint]);
});

const touchReceptionTest = test.extend({ hasTouch: true });

touchReceptionTest('S24 phone product status starts a left-aligned line even with room beside metadata', async ({ page }) => {
  await page.setViewportSize({ width: 700, height: 844 });
  await openCreateWithTwoProducts(page);
  const tea = phoneProduct(page, 'REC-03 Té');
  const sheet = phoneProductSheet(page, 'REC-03 Té');
  const sku = tea.getByText('REC-03-SKU-TE', { exact: true });
  const metadata = tea.getByText(/^2 de 2 cajas? · 1 lote\.?\s*$/i);
  async function expectOwnStatusLine(label: string) {
    const status = tea.locator('.p-tag').filter({ has: page.getByText(label, { exact: true }) });
    await expect(status).toBeVisible();
    const [row, skuBox, metaBox, badge] = await Promise.all([
      renderedBox(tea), renderedBox(sku), renderedBox(metadata), renderedBox(status),
    ]);
    // Leave room for the chevron and padding so a naturally wrapped badge cannot pass.
    expect(row.right - metaBox.right - (badge.right - badge.left)).toBeGreaterThan(44);
    expect(badge.centerY - badge.height / 2).toBeGreaterThanOrEqual(metaBox.centerY + metaBox.height / 2);
    expect(Math.abs(badge.left - skuBox.left)).toBeLessThanOrEqual(1);
  }

  await expectOwnStatusLine('Pendiente');
  await tea.tap();
  await expiryInput(sheet).fill('2028-02-14');
  await expiryInput(sheet).press('Tab');
  await button(sheet, 'Aplicar y finalizar').tap();
  await expect(sheet).toBeHidden();
  await expectOwnStatusLine('Completo');
  await tea.tap();
  await button(sheet, 'Omitir producto').tap();
  await expect(sheet).toBeHidden();
  await expectOwnStatusLine('Omitido');
});

const receptionPortrait = { width: 820, height: 1000 };
const receptionLandscape = { width: receptionPortrait.height, height: receptionPortrait.width };

async function expectCompactProductLayout(row: Locator, received: RegExp, state: string) {
  const sku = row.getByText('REC-03-SKU-TE', { exact: true });
  const quantity = row.getByText(received);
  const status = row.locator('.p-tag').filter({ hasText: state });
  await expect(status).toBeVisible();
  await expect.poll(async () => {
    const [bounds, identity, amount, badge] = await Promise.all([
      renderedBox(row), renderedBox(sku, true), renderedBox(quantity, true), renderedBox(status),
    ]);
    return {
      quantityOnRight: amount.left >= Math.max(identity.right, (bounds.left + bounds.right) / 2),
      statusBelowIdentity: badge.centerY - badge.height / 2 >= identity.centerY + identity.height / 2,
      statusLeftAligned: Math.abs(badge.left - identity.left) <= 1,
    };
  }, { message: 'The received amount is on the right; the status starts a line under the product identity' }).toEqual({
    quantityOnRight: true, statusBelowIdentity: true, statusLeftAligned: true,
  });
}

async function expectPairedFields(first: Locator, second: Locator) {
  await expect.poll(async () => {
    const [a, b] = await Promise.all([renderedBox(first), renderedBox(second)]);
    return Math.abs((a.centerY - a.height / 2) - (b.centerY - b.height / 2)) <= 1
      && (a.right <= b.left || b.right <= a.left);
  }, { message: 'Related controls fit side by side on the same line' }).toBe(true);
}

touchReceptionTest('S26 portrait Create reuses continuous entry with paired fields and integrated progress', async ({ page }) => {
  await page.setViewportSize(receptionPortrait);
  await openCreateWithTwoProducts(page);
  const posts = observeRequests(page, listPath, 'POST');
  const products = createProductsCard(page);
  const tea = phoneProduct(page, 'REC-03 Té');
  const sheet = phoneProductSheet(page, 'REC-03 Té');
  const expiry = expiryInput(sheet);
  const apply = button(sheet, 'Aplicar y finalizar');
  await expect(products.getByRole('table', { name: 'Productos', exact: true })).toBeHidden();
  await expectPhoneProgress(products, 0.5);
  await expectCompactProductLayout(tea, /^2 de 2 cajas?\b/i, 'Pendiente');
  await tea.tap();
  await expect(sheet.getByText('Producto 2 de 2', { exact: true })).toBeVisible();
  await expectPairedFields(sheet.getByRole('textbox', { name: 'Identificador de Lote', exact: true }), expiry);
  await apply.tap();
  await expect(expiry).toBeFocused();
  await expect(expiry).toHaveAccessibleDescription('Requerido');
  expect(posts).toEqual([]);
  await expiry.fill('2028-02-14');
  await expiry.press('Tab');
  await apply.tap();
  await expect(sheet).toBeHidden();
  await expectPhoneProgress(products, 1);
  await expectCompactProductLayout(tea, /^2 de 2 cajas?\b/i, 'Completo');
  await expect(products.getByText(/^5 cajas?$/i)).toBeVisible();
  await expect(products.getByRole('textbox', { name: 'Notas', exact: true })).toBeVisible();
  await expect(button(page, 'Guardar')).toBeVisible();
  expect(posts).toEqual([]);
});

touchReceptionTest('S26 Create keeps a failed Apply expiry invalid after rotating to the table', async ({ page }) => {
  await page.setViewportSize(receptionPortrait);
  await openCreateWithTwoProducts(page);
  const posts = observeRequests(page, listPath, 'POST');
  const tea = phoneProduct(page, 'REC-03 Té');
  const sheet = phoneProductSheet(page, 'REC-03 Té');
  const expiry = expiryInput(sheet);

  await tea.tap();
  await expect(button(sheet, 'Cerrar')).toBeFocused();
  await button(sheet, 'Aplicar y finalizar').tap();
  await expect(expiry).toBeFocused();
  await expect(expiry).toHaveAttribute('aria-invalid', 'true');
  await expect(expiry).toHaveAccessibleDescription('Requerido');

  await page.setViewportSize(receptionLandscape);
  await expect(sheet).toBeHidden();
  const table = createProductsCard(page).getByRole('table', { name: 'Productos', exact: true });
  await expect(table).toBeVisible();
  const row = table.getByRole('row').filter({ has: page.getByRole('rowheader', { name: /^REC-03 Té(?:\s|$)/ }) });
  const tableExpiry = expiryInput(row);
  await expect(tableExpiry).toHaveValue('');
  await expect(tableExpiry).toHaveAttribute('aria-invalid', 'true');
  await expect(tableExpiry).toHaveAccessibleDescription('Requerido');
  expect(posts).toEqual([]);
});

async function expectReceptionInputNumber(control: Locator) {
  await expect(control).toHaveClass(/\bp-inputnumber-input\b/);
  await expect(control).toHaveAttribute('inputmode', 'numeric');
}

async function typeFocusedQuantity(page: Page, control: Locator, text: string) {
  await control.focus();
  await expect(control).toBeFocused();
  await page.keyboard.type(text);
  await page.keyboard.press('Tab');
  await expect(control).not.toBeFocused();
}

touchReceptionTest('S25 phone product quantities replace received, whole lot and loose values on focus', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await openCreateWithTwoProducts(page);
  const posts = observeRequests(page, listPath, 'POST');
  const sheet = phoneProductSheet(page, 'REC-03 Té');
  await phoneProduct(page, 'REC-03 Té').tap();
  const received = phoneReceived(sheet);
  await expectReceptionInputNumber(received);
  await expect(received).toHaveValue('2');
  await typeFocusedQuantity(page, received, '1');
  await expect(received).toHaveValue('1');
  await button(sheet, /^Dividir en lotes/).tap();

  const whole = sheet.getByRole('spinbutton', { name: /^Cajas?\b/ }).nth(1);
  const loose = sheet.getByRole('spinbutton', { name: /^(Paquetes sueltos|Unidades sueltas)\b/ }).nth(1);
  for (const [control, replacement] of [[whole, '1'], [loose, '2']] as const) {
    await expectReceptionInputNumber(control);
    await expect(control).toHaveValue('0');
    await typeFocusedQuantity(page, control, replacement);
    await expect(control).toHaveValue(replacement);
  }
  expect(posts).toEqual([]);
});

test('Create phone product sheet dismisses pinned error help before closing on Escape', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await openCreateWithTwoProducts(page);
  const posts = observeRequests(page, listPath, 'POST');
  const opener = phoneProduct(page, 'REC-03 Café');
  const sheet = phoneProductSheet(page, 'REC-03 Café');
  const received = phoneReceived(sheet);
  const message = 'Ingresa un número entero de 1 a 3.';
  const trigger = fieldErrorButton(sheet, /Recibido/);
  const help = fieldErrorPopover(page, message);

  await opener.click();
  await received.fill('4');
  await button(sheet, 'Aplicar y seguir').click();
  await expect(received).toBeFocused();
  await expect(received).toHaveAccessibleDescription(message);
  await expect(help).toBeHidden();
  await trigger.click();
  await expect(help).toBeVisible();
  await expect(received).toBeFocused();
  // Clicking again toggles pinned help off; hover-only help would stay open or become pinned.
  await trigger.click();
  await expect(help).toBeHidden();
  await trigger.click();
  await expect(help).toBeVisible();
  await expect(received).toBeFocused();

  await page.keyboard.press('Escape');
  await expect(help).toBeHidden();
  await expect(sheet).toBeVisible();
  await expect(received).toBeFocused();
  await expect(received).toHaveValue('4');
  await page.keyboard.press('Escape');
  await expect(sheet).toBeHidden();
  await expect(opener).toBeFocused();
  await opener.press('Enter');
  await expect(received).toHaveValue('4');
  expect(posts).toEqual([]);
});

touchReceptionTest('Create phone product sheet keeps fields and footer reachable with a long title in a short viewport', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 844 });
  const name = 'Café molido de altura de origen único de la Sierra Norte, tueste medio y molienda fina, cosecha seleccionada de cooperativas familiares, notas de cacao y naranja, bolsa resellable de 500 g, caja de 12 unidades para distribución institucional y tiendas';
  await syntheticPage(page, createPath, 'ReceptionOrders/Create/Index', () => ({
    purchaseOrders: [purchase(original.id, name, 3)], stores: [active],
  }), purchaseGrants, createPath, 'YYYY-MM-DD');
  await page.goto(createPath);
  await selectPurchase(page, original.id);
  const posts = observeRequests(page, listPath, 'POST');
  const opener = phoneProduct(page, name);
  const sheet = phoneProductSheet(page, name);
  const received = phoneReceived(sheet);
  const expiry = expiryInput(sheet);

  await opener.tap();
  await expect(sheet).toBeVisible();
  await page.setViewportSize({ width: 320, height: 360 });
  await expect(sheet).toHaveAccessibleName(name);
  await expectNoHorizontalOverflow(page);
  await expect.poll(() => sheet.evaluate(element => element.scrollWidth - element.clientWidth)).toBeLessThanOrEqual(1);
  await received.scrollIntoViewIfNeeded();
  await expect(received).toBeInViewport({ ratio: 0.9 });
  await received.fill('2');
  await expiry.scrollIntoViewIfNeeded();
  await expect(expiry).toBeInViewport({ ratio: 0.9 });
  await button(sheet, 'Aplicar y finalizar').tap();
  await expect(sheet).toBeHidden();
  await opener.tap();
  await expect(received).toHaveValue('2');
  expect(posts).toEqual([]);
});

touchReceptionTest('Create Products C on phone guides lots through the sheet and maps a posted lot error after omission', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await openCreateWithTwoProducts(page);
  const error = 'REC-03: revisa el identificador del segundo lote.';
  const samePage = JSON.parse((await page.locator('script[data-page="app"][type="application/json"]').textContent()) ?? '');
  const posts: unknown[] = [];
  const endpoint = new URL(listPath, page.url()).href;
  await page.route(endpoint, async route => {
    if (route.request().method() !== 'POST') return route.fallback();
    posts.push(route.request().postDataJSON());
    await route.fulfill({ headers: { 'x-inertia': 'true' }, json: {
      ...samePage, props: { ...samePage.props, errors: { 'items.0.batches.1.batch_identifier': error } },
    } });
  });

  const products = createProductsCard(page);
  const coffee = phoneProduct(page, 'REC-03 Café');
  const tea = phoneProduct(page, 'REC-03 Té');
  const coffeeSheet = phoneProductSheet(page, 'REC-03 Café');
  const teaSheet = phoneProductSheet(page, 'REC-03 Té');
  const coffeeCode = coffeeSheet.getByRole('textbox', { name: 'Identificador de Lote', exact: true });
  await expect(tea).toContainText('REC-03-SKU-TE');
  await expect(tea).toContainText(/2\s+de\s+2\b/i);
  await expect(tea).toContainText(/\b1\s+lote\b/i);
  await expect(tea).toContainText('Pendiente');
  await coffee.tap();
  await expect(coffeeSheet.getByText('Producto 1 de 2', { exact: true })).toBeVisible();
  await expect(coffeeSheet.getByRole('progressbar')).toBeVisible();
  await expect(button(coffeeSheet, 'Anterior')).toBeDisabled();
  await coffeeCode.fill('REC-03-CAFE-BORRADOR');
  await button(coffeeSheet, 'Aplicar y seguir').tap();
  await expect(teaSheet.getByText('Producto 2 de 2', { exact: true })).toBeVisible();
  await expect(teaSheet.getByRole('progressbar')).toBeVisible();
  await button(teaSheet, 'Anterior').tap();
  await expect(coffeeCode).toHaveValue('REC-03-CAFE-BORRADOR');
  await button(coffeeSheet, 'Omitir producto').tap();
  await expect(coffeeSheet).toBeHidden();
  await expect(coffee).toContainText('Omitido');
  await expectPhoneProgress(products, 0.5);
  await coffee.tap();
  await button(coffeeSheet, 'Restaurar producto').tap();
  await expect(coffeeSheet).toBeHidden();
  await expect(coffee).not.toContainText('Omitido');
  await coffee.tap();
  await expect(coffeeCode).toHaveValue('REC-03-CAFE-BORRADOR');
  await button(coffeeSheet, 'Omitir producto').tap();
  await expect(coffeeSheet).toBeHidden();
  expect(posts).toEqual([]);

  const firstExpiry = '2028-02-14';
  const secondExpiry = '2028-04-09';
  await tea.tap();
  const inlineExpiry = expiryInput(teaSheet);
  await expect(inlineExpiry).toHaveValue('');
  await inlineExpiry.fill(firstExpiry);
  await inlineExpiry.press('Tab');
  await teaSheet.getByRole('textbox', { name: 'Identificador de Lote', exact: true }).fill('REC-03-A');
  await button(teaSheet, /^Dividir en lotes/).press('Enter');

  const boxes = teaSheet.getByRole('spinbutton', { name: /^Cajas?\b/ });
  const loose = teaSheet.getByRole('spinbutton', { name: /^(Paquetes sueltos|Unidades sueltas)\b/ });
  const codes = teaSheet.getByRole('textbox', { name: /^Identificador de Lote\b/ });
  const dates = expiryInput(teaSheet);
  await expect(codes).toHaveCount(2);
  await expect(codes.nth(0)).toHaveValue('REC-03-A');
  await expect(dates.nth(0)).toHaveValue(firstExpiry);
  await expect(dates.nth(1)).toHaveValue('');
  await dates.nth(1).fill(secondExpiry);
  await dates.nth(1).press('Tab');
  await codes.nth(1).fill('REC-03-B');
  await boxes.nth(0).fill('1');
  await boxes.nth(0).press('Tab');
  await loose.nth(0).fill('2');
  await loose.nth(0).press('Tab');
  await expect(boxes.nth(1)).toHaveValue('0');
  await loose.nth(1).fill('3');
  await loose.nth(1).press('Tab');
  const shortfall = teaSheet.getByText(/\bFalta(?:n)? 1\b/i);
  await expect(shortfall).toBeVisible();
  await expectNoHorizontalOverflow(page);

  const apply = button(teaSheet, 'Aplicar y finalizar');
  await apply.tap();
  await expect(teaSheet).toBeVisible();
  await expect(shortfall).toBeVisible();
  expect(posts).toEqual([]);

  await dates.nth(0).clear();
  await dates.nth(1).clear();
  await button(teaSheet, 'Cerrar').tap();
  await expect(teaSheet).toBeHidden();
  const save = button(page, 'Guardar');
  await save.click();
  const warning = page.locator('.p-toast-message-warn').getByText('Hay 2 campos pendientes de completar', { exact: true });
  await expect.soft(warning).toBeVisible();
  await expect.soft(dates.nth(0)).toBeFocused();
  await expect(dates.nth(0)).toHaveAccessibleDescription('Requerido');
  await expect(dates.nth(1)).toHaveAccessibleDescription('Requerido');
  await expect(shortfall).toBeVisible();
  expect(posts).toEqual([]);
  await dates.nth(0).fill(firstExpiry);
  await dates.nth(0).press('Tab');
  await dates.nth(1).fill(secondExpiry);
  await dates.nth(1).press('Tab');

  await button(teaSheet, 'Cerrar').tap();
  await expect(teaSheet).toBeHidden();
  await tea.tap();
  await expect(loose.nth(1)).toHaveValue('3');
  await expect(codes.nth(1)).toHaveValue('REC-03-B');
  await expect(dates.nth(1)).toHaveValue(secondExpiry);
  await loose.nth(1).fill('4');
  await loose.nth(1).press('Tab');
  await capture(teaSheet, testInfo, 'reception-create-split-sheet-phone-dark');
  await apply.tap();
  await expect(teaSheet).toBeHidden();
  await expect(tea).toContainText('Completo');
  await expect(tea).toContainText(/\b2\s+lotes\b/i);
  await expectPhoneProgress(products, 1);
  expect(posts).toEqual([]);
  await save.click();
  await expect(teaSheet).toBeVisible();
  await expect(codes.nth(1)).toBeFocused();
  await expect(codes.nth(1)).toHaveAccessibleDescription(error);
  await expect(codes.nth(0)).not.toHaveAccessibleDescription(error);
  const trigger = fieldErrorButton(teaSheet, /Identificador de Lote/);
  const popover = fieldErrorPopover(page, error);
  await expectErrorTargetSize(trigger);
  await trigger.tap();
  await expect(popover).toBeVisible();
  await teaSheet.getByText('Lote 2', { exact: true }).tap();
  await expect(popover).toBeHidden();
  await expect(teaSheet).toBeVisible();
  expect(posts).toEqual([{
    purchase_order_id: original.id, store_id: active.id, reception_date: null, notes: null,
    items: [{ purchase_order_item_id: splitPurchaseItem.id, batches: [
      { purchase_unit_quantity: 1, loose_unit_quantity: 2, batch_identifier: 'REC-03-A', expiry_date: firstExpiry },
      { purchase_unit_quantity: 0, loose_unit_quantity: 4, batch_identifier: 'REC-03-B', expiry_date: secondExpiry },
    ] }],
  }]);
});

test('Create Products C phone selector aligns, shows a singular count and protects the draft on purchase switch', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 390, height: 844 });
  const longSupplier = 'REC-03 Proveedor Cooperativa Regional de Productores y Almacenes Independientes del Norte';
  await syntheticPage(page, createPath, 'ReceptionOrders/Create/Index', () => ({
    purchaseOrders: [{ ...original, vendor: { ...vendor, fullname: longSupplier } }, replacement], stores: [active],
  }), ['reception_order.create', 'reception_order.view']);
  const posts = observeRequests(page, listPath, 'POST');
  const endpoint = new URL(listPath, page.url()).href;
  await page.route(endpoint, route => route.request().method() === 'POST' ? route.abort() : route.fallback());
  await page.goto(createPath);
  await expect(title(page, 'Crear recepción')).toBeVisible();
  const selector = combo(page, /^Orden de Compra/);
  const coffee = phoneProduct(page, 'REC-03 Café');
  const tea = phoneProduct(page, 'REC-03 Té');
  const coffeeSheet = phoneProductSheet(page, 'REC-03 Café');
  const teaSheet = phoneProductSheet(page, 'REC-03 Té');
  const identifier = coffeeSheet.getByRole('textbox', { name: 'Identificador de Lote', exact: true });
  const quantity = phoneReceived(coffeeSheet);
  const decision = page.getByRole('alertdialog').or(page.getByRole('dialog'))
    .filter({ has: button(page, /^(Cancelar|No)$/) });

  await selector.click();
  const options = page.getByRole('listbox');
  const search = page.getByRole('searchbox', { name: 'Buscar', exact: true });
  const coffeeOption = options.getByRole('option').filter({ hasText: '#8101' });
  const teaOption = options.getByRole('option').filter({ hasText: '#8102' });
  await expect(coffeeOption.getByText('1 artículo', { exact: true })).toBeVisible();
  await expect(teaOption.getByText('1 artículo', { exact: true })).toBeVisible();
  await expect(teaOption.getByText('USD 100.00', { exact: true })).toBeVisible();
  await expect(coffeeOption.getByText('Aprobado', { exact: true })).toBeVisible();
  await expect.soft.poll(async () => {
    const [field, panel] = await Promise.all([
      renderedBox(selector.locator('..')),
      options.evaluate(element => {
        const bounds = element.closest('.p-select-overlay')?.getBoundingClientRect();
        return bounds ? { left: bounds.left, right: bounds.right } : null;
      }),
    ]);
    return panel ? Math.max(Math.abs(field.left - panel.left), Math.abs(field.right - panel.right)) : Infinity;
  }, { message: 'Purchase dropdown matches both field edges at 390 px' }).toBeLessThanOrEqual(1);
  await expect.soft.poll(() => coffeeOption.getByText(longSupplier, { exact: true }).evaluate(element => {
    const option = element.closest('[role="option"]')?.getBoundingClientRect();
    const range = document.createRange();
    range.selectNodeContents(element);
    const fragments = Array.from(range.getClientRects());
    return !!option && fragments.length > 1 && fragments.every(part => part.left >= option.left - 1 && part.right <= option.right + 1);
  }), { message: 'Long supplier wraps without clipping inside its option' }).toBe(true);
  await search.fill(String(original.id));
  await expect(coffeeOption).toBeVisible();
  await expect(teaOption).toHaveCount(0);
  await search.clear();
  await coffeeOption.click();
  await expect(options).toBeHidden();
  await coffee.click();
  await expect(quantity).toHaveValue('3');
  await identifier.fill('REC-03-EDITADO');
  await quantity.fill('1');
  await quantity.press('Tab');
  await expect(quantity).toHaveValue('1');
  await button(coffeeSheet, 'Cerrar').click();
  await expect(coffeeSheet).toBeHidden();

  await selectPurchase(page, replacement.id);
  await expect(decision).toBeVisible({ timeout: 3000 });
  await expect(decision).toHaveAccessibleName(/\S/);
  await capture(decision, testInfo, 'purchase-switch-confirmation-phone-dark');
  await button(decision, /^(Cancelar|No)$/).press('Enter');
  await expect(decision).toBeHidden();
  await expect(selector).toContainText('#8101');
  await coffee.click();
  await expect(identifier).toHaveValue('REC-03-EDITADO');
  await expect(quantity).toHaveValue('1');
  await button(coffeeSheet, 'Cerrar').click();
  await expect(coffeeSheet).toBeHidden();

  await selectPurchase(page, replacement.id);
  await button(decision, /^(Cambiar|Confirmar|Descartar|Sí)(\b|,)/).click();
  await expect(decision).toBeHidden();
  await expect(selector).toContainText('#8102');
  await expect(coffee).toHaveCount(0);
  await tea.click();
  await expect(teaSheet.getByRole('textbox', { name: 'Identificador de Lote', exact: true })).toHaveValue('');
  await expect(phoneReceived(teaSheet)).toHaveValue('2');
  await button(teaSheet, 'Cerrar').click();
  await expect(teaSheet).toBeHidden();
  await expect(page).toHaveURL(/\/reception-orders\/create$/);
  await expectNoHorizontalOverflow(page);
  const products = createProductsCard(page);
  await expect(page.getByText('Resumen', { exact: true }).filter({ visible: true })).toHaveCount(0);
  await expectDarkContrast(page, testInfo, 'reception-create-populated-dark', [
    tea.getByText('REC-03 Té', { exact: true }), products.getByText('Notas', { exact: true }),
  ]);
  await capture(page, testInfo, 'reception-create-replacement-products-phone-dark');

  await combo(page, /^Tienda Destino/).click();
  await page.getByRole('option', { name: active.name, exact: true }).click();
  await tea.click();
  await button(teaSheet, 'Omitir producto').click();
  await expect(teaSheet).toBeHidden();
  await expect(tea).toContainText('Omitido');
  await expectPhoneProgress(products, 1);
  await button(page, 'Guardar').click();
  await expect(page.getByText('Al menos un artículo es requerido', { exact: true }).filter({ visible: true }).first()).toBeVisible();
  expect(posts).toEqual([]);
});

test('Create Products C phone purchase options use the singular English item count', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await syntheticPage(page, createPath, 'ReceptionOrders/Create/Index', () => ({
    purchaseOrders: [original, replacement], stores: [active],
  }), purchaseGrants, createPath, undefined, 'en');
  await page.goto(createPath);
  await combo(page, /^Purchase Order/).click();
  const option = page.getByRole('option').filter({ hasText: '#8101' });
  await expect(option.getByText('1 item', { exact: true })).toBeVisible();
  await expect(option.getByText('1 items', { exact: true })).toHaveCount(0);
});

test('declining to leave a dirty reception preserves its unsaved lot', async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  await openCreate(page, [active]);
  await selectPurchase(page, original.id);
  const lot = page.getByRole('textbox', { name: 'Identificador de Lote', exact: true });
  await lot.fill('REC-03-SIN-GUARDAR');
  const originalUrl = page.url();
  const home = page.getByRole('navigation', { name: 'Navegación principal', exact: true })
    .getByRole('link', { name: 'Panel', exact: true });
  const requests = observeRequests(page, '/home', 'GET');
  const nativePrompts: string[] = [];
  page.on('dialog', async dialog => {
    nativePrompts.push(dialog.message());
    await dialog.dismiss();
  });
  const confirmation = page.getByRole('alertdialog').or(page.getByRole('dialog'))
    .filter({ hasText: /cambios sin guardar/i });
  await home.click();
  await expect.poll(async () => nativePrompts.length > 0 || await confirmation.isVisible()).toBe(true);
  if (nativePrompts.length) {
    expect(nativePrompts).toEqual(['Tienes cambios sin guardar. ¿Salir de esta página sin guardarlos?']);
  } else {
    await button(confirmation, 'Cancelar').press('Enter');
    await expect(confirmation).toBeHidden();
  }
  await expect(page).toHaveURL(originalUrl);
  await expect(combo(page, /^Orden de Compra/)).toContainText(`#${original.id}`);
  await expect(lot).toHaveValue('REC-03-SIN-GUARDAR');
  expect(requests).toEqual([]);
});

test('a pending reception save disables Save and inputs that could change its payload', async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  await openCreate(page, [active]);
  await selectPurchase(page, original.id);
  const store = combo(page, /^Tienda Destino/);
  const date = combo(page, 'Fecha de Recepción');
  const notes = desktopCreateNotes(page);
  const lot = page.getByRole('textbox', { name: 'Identificador de Lote', exact: true });
  await store.click();
  await page.getByRole('option', { name: active.name, exact: true }).click();
  await lot.fill('REC-03-ENVIADO');
  await notes.fill('REC-03 NOTAS PARA REINTENTAR');
  const endpoint = new URL(listPath, page.url()).href;
  const writes = observeRequests(page, listPath, 'POST');
  const samePage = JSON.parse((await page.locator('script[data-page="app"][type="application/json"]').textContent()) ?? '');
  const rejection = 'REC-03: revisa el lote antes de guardar.';
  let release!: () => void;
  const pending = new Promise<void>(resolve => { release = resolve; });
  await page.route(endpoint, async route => {
    if (route.request().method() !== 'POST') return route.fallback();
    await pending;
    await route.fulfill({ headers: { 'x-inertia': 'true' }, json: {
      ...samePage, props: { ...samePage.props, errors: { 'items.0.batches.0.batch_identifier': rejection } },
    } });
  });

  const save = button(page, 'Guardar');
  const saving = button(page, 'Guardando…');
  const idle = await renderedBox(save);
  await save.evaluate(element => {
    let requestStarted = false;
    document.addEventListener('inertia:start', () => { requestStarted = true; }, { once: true });
    element.addEventListener('click', () => queueMicrotask(() => {
      // Observe the first DOM flush, not the disabled state reached after interception.
      const disabled = (element as HTMLButtonElement).disabled;
      element.setAttribute('data-test-first-save-lock', `${disabled}:${requestStarted}`);
    }), { once: true });
  });

  try {
    await Promise.all([
      page.waitForRequest(request => request.url() === endpoint && request.method() === 'POST'),
      save.dblclick(),
    ]);
    await expect.soft(saving).toHaveAttribute('data-test-first-save-lock', 'true:false');
    expect.soft(writes).toEqual([endpoint]);
    for (const control of [saving, combo(page, /^Orden de Compra/), store, date, notes, lot]) {
      await expect.soft(control).toBeDisabled();
    }
    await expect(saving.locator('.p-button-loading-icon')).toBeVisible();
    const busy = await renderedBox(saving);
    expect(Math.abs(busy.height - idle.height)).toBeLessThanOrEqual(0.5);
    expect(Math.abs((busy.right - busy.left) - (idle.right - idle.left))).toBeLessThanOrEqual(0.5);
    await expect(lot).toHaveValue('REC-03-ENVIADO');
  } finally {
    release();
  }

  await expect(lot).toHaveAccessibleDescription(rejection);
  await expect(lot).toBeFocused();
  for (const control of [save, combo(page, /^Orden de Compra/), store, date, notes, lot]) {
    await expect.soft(control).toBeEnabled();
  }
  await expect(save.locator('.p-button-loading-icon')).toHaveCount(0);
  await expect(notes).toHaveValue('REC-03 NOTAS PARA REINTENTAR');
  await expect(lot).toHaveValue('REC-03-ENVIADO');
  expect(writes).toEqual([endpoint]);
});

test('create-only users are warned about new edits after a successful save returns to the form', async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  await mockCreate(page, [active], ['reception_order.create']);
  await page.goto(createPath);
  await expect(title(page, 'Crear Orden de Recepción')).toBeVisible();
  const origin = page.url();
  const envelope = page.locator('script[data-page="app"][type="application/json"]');
  const samePage = JSON.parse((await envelope.textContent()) ?? '');
  await selectPurchase(page, original.id);
  await combo(page, /^Tienda Destino/).click();
  await page.getByRole('option', { name: active.name, exact: true }).click();
  const notes = desktopCreateNotes(page);
  await notes.fill('REC-03 GUARDADO');

  const endpoint = new URL(listPath, origin).href;
  await page.route(endpoint, async route => {
    if (route.request().method() !== 'POST') return route.fallback();
    // Reply with the same Inertia page, as after a successful create-only redirect back.
    await route.fulfill({ json: samePage, headers: { 'x-inertia': 'true' } });
  });
  const [response] = await Promise.all([
    page.waitForResponse(reply => reply.url() === endpoint && reply.request().method() === 'POST'),
    button(page, 'Guardar').click(),
  ]);
  expect(response.status()).toBe(200);
  await expect(page.getByText('Orden de recepción creada exitosamente', { exact: true })).toBeVisible();
  await expect(page).toHaveURL(origin);
  await expect(button(page, 'Guardar')).toBeEnabled();
  await notes.fill('REC-03 NUEVO BORRADOR');

  const requests = observeRequests(page, '/home', 'GET');
  const warnings: string[] = [];
  page.on('dialog', async dialog => {
    warnings.push(dialog.message());
    await dialog.dismiss();
  });
  await page.getByRole('navigation', { name: 'Navegación principal', exact: true })
    .getByRole('link', { name: 'Panel', exact: true }).click();
  await expect.poll(() => warnings).toEqual(['Tienes cambios sin guardar. ¿Salir de esta página sin guardarlos?']);
  await expect(page).toHaveURL(origin);
  await expect(notes).toHaveValue('REC-03 NUEVO BORRADOR');
  expect(requests).toEqual([]);
});

test('create explains when there are no eligible destinations', async ({ page }) => {
  await openCreate(page, []);
  await expect(page.getByText('No hay sucursales habilitadas como destino', { exact: true })).toBeVisible();
  await expect(combo(page, /^Tienda Destino/)).not.toContainText(historical.name);
});

const editNotes = 'REC-03 NOTAS REGISTRADAS';
const editCoffeeBatches = [{ purchase_unit_quantity: 1, loose_unit_quantity: 0, expiry_date: '2028-01-20', batch_identifier: 'REC-03-CAFE' }];
const editTeaBatches = [
  { purchase_unit_quantity: 1, loose_unit_quantity: 2, expiry_date: '2028-02-14', batch_identifier: 'REC-03-TE-A' },
  { purchase_unit_quantity: 0, loose_unit_quantity: 4, expiry_date: '2028-04-09', batch_identifier: 'REC-03-TE-B' },
];

function editWebDate(value: string) {
  return `${value}T00:00:00.000000Z`;
}

const editPurchaseItems = [
  { ...original.line_items[0], product_variant: { ...original.line_items[0].product_variant, has_expiration: true } },
  { ...splitPurchaseItem, available_quantity: 4 },
  purchase(8103, 'REC-03 Azúcar', 4).line_items[0],
].map(({ id, product_variant_id, product_variant, unit, available_quantity, price, total, quantity, remaining_quantity, received_quantity }) => ({
  id, purchase_order_id: original.id, product_variant_id, product_variant, unit, unit_id: unit.id, catalog_id: id + 1_000,
  quantity, price, total, available_quantity: String(available_quantity), remaining_quantity, received_quantity,
}));
const editReceptionItems = [editCoffeeBatches, editTeaBatches].map((batches, index) => {
  const purchaseItem = editPurchaseItems[index];
  const id = reception.line_items[0].id + index;
  const factor = purchaseItem.unit.conversion_factor;
  const baseTotal = batches.reduce((sum, batch) => sum + batch.purchase_unit_quantity * factor + batch.loose_unit_quantity, 0);
  return {
    id, reception_order_id: reception.id, purchase_order_item_id: purchaseItem.id, product_variant_id: purchaseItem.product_variant_id,
    quantity: (baseTotal / factor).toFixed(4), conversion_factor: factor, price: purchaseItem.price,
    total: (baseTotal / factor * Number(purchaseItem.price)).toFixed(2), created_at: `${date} 12:00`, updated_at: `${date} 12:00`,
    product_variant: purchaseItem.product_variant,
    // The web resource exposes the purchase unit on purchase_order_item, not on the reception item.
    purchase_order_item: {
      id: purchaseItem.id, purchase_order_id: purchaseItem.purchase_order_id, product_variant_id: purchaseItem.product_variant_id,
      unit_id: purchaseItem.unit_id, catalog_id: purchaseItem.catalog_id, unit: purchaseItem.unit,
      quantity: purchaseItem.quantity, price: purchaseItem.price, total: purchaseItem.total,
    },
    batch_allocations: batches.map((batch, lot) => ({
      ...batch, id: 8601 + index * 2 + lot, reception_order_product_id: id,
      base_quantity: batch.purchase_unit_quantity * factor + batch.loose_unit_quantity, expiry_date: editWebDate(batch.expiry_date),
      created_at: `${date} 12:00`, updated_at: `${date} 12:00`,
    })),
  };
});

const unlinkedEditItem = {
  ...editReceptionItems[0],
  id: reception.line_items[0].id + 2,
  purchase_order_item_id: null,
  purchase_order_item: null,
  product_variant_id: editPurchaseItems[2].product_variant_id,
  product_variant: editPurchaseItems[2].product_variant,
  batch_allocations: [{
    ...editReceptionItems[0].batch_allocations[0], id: 8605, reception_order_product_id: reception.line_items[0].id + 2,
    expiry_date: null, batch_identifier: 'REC-03-SIN-VINCULO',
  }],
};

async function openEditProducts(page: Page, { errors = {}, pending, mayViewPurchase = true, hasUnlinkedItem = false }: {
  errors?: Record<string, string>; pending?: Promise<void>; mayViewPurchase?: boolean; hasUnlinkedItem?: boolean;
} = {}) {
  const grants = mayViewPurchase ? listGrants : listGrants.filter(grant => grant !== 'purchase_order.view');
  await syntheticPage(page, editPath, 'ReceptionOrders/Edit/Index', () => ({
    receptionOrder: {
      id: reception.id, purchase_order_id: original.id, status: 'pending', store_id: active.id, store: active,
      vendor, vendor_id: vendor.id, user, user_id: user.id, reception_date: editWebDate(date), notes: editNotes,
      created_at: `${date} 12:00`, updated_at: `${date} 12:00`,
      purchase_order: { ...original, line_items: editPurchaseItems },
      line_items: hasUnlinkedItem ? [...editReceptionItems, unlinkedEditItem] : editReceptionItems,
    },
    stores: [active],
  }), grants, listPath, 'YYYY-MM-DD');

  const endpoint = new URL(showPath, page.url()).href;
  const writes: { method: string; url: string; body: unknown }[] = [];
  const envelope = page.locator('script[data-page="app"][type="application/json"]');
  await page.route('**/*', async route => {
    const request = route.request();
    const method = request.method();
    const url = request.url();
    if (['GET', 'HEAD', 'OPTIONS'].includes(method)) return route.fallback();
    const isUpdate = method === 'PUT' && url === endpoint;
    writes.push({ method, url, body: isUpdate ? request.postDataJSON() : null });
    if (!isUpdate) return route.abort();
    const reply = JSON.parse((await envelope.textContent()) ?? '');
    await pending;
    await route.fulfill({ headers: { 'x-inertia': 'true' }, json: { ...reply, props: { ...reply.props, errors } } });
  });
  await page.setViewportSize({ width: 1600, height: 1000 });
  await page.goto(editPath);
  await expect(title(page, `Editar Orden de Recepción #${reception.id}`)).toBeVisible();
  return { endpoint, writes };
}

for (const { mode, open } of [
  { mode: 'Create', open: (page: Page) => openCreate(page, [active]) },
  { mode: 'Edit', open: (page: Page) => openEditProducts(page) },
]) {
  test(`Reception ${mode} has its Save footer outside the cards`, async ({ page }) => {
    await open(page);
    await page.setViewportSize({ width: 1440, height: 1800 });
    const workspace = page.locator('.layout-main');
    const save = button(workspace, 'Guardar');
    await expect(save).toHaveCount(1);
    await expect(workspace.locator('.p-card').getByRole('button', { name: 'Guardar', exact: true })).toHaveCount(0);
    await expect.poll(() => save.evaluate(element => {
      const layout = element.closest('.layout-main')!;
      const cards = layout.querySelectorAll('.p-card');
      const divider = layout.querySelector('hr')!;
      const finalCard = cards.item(cards.length - 1).getBoundingClientRect();
      const action = element.getBoundingClientRect();
      return divider.getBoundingClientRect().top >= finalCard.bottom
        && divider.getBoundingClientRect().bottom <= action.top
        && Math.abs(layout.getBoundingClientRect().bottom - parseFloat(getComputedStyle(layout).paddingBottom) - action.bottom) <= 1;
    })).toBe(true);
    await page.setViewportSize({ width: 390, height: 844 });
    await save.scrollIntoViewIfNeeded();
    await expect(save).toBeInViewport();
    await expect(save).not.toHaveCSS('position', /^(fixed|sticky)$/);
  });
}

const editProductRow = (page: Page, name: string) => page.getByRole('table', { name: 'Productos', exact: true }).getByRole('row')
  .filter({ has: page.getByRole('rowheader').getByText(name, { exact: true }) });
const editTeaDistribution = (page: Page) => page.getByRole('region', { name: 'Distribución por lote · REC-03 Té', exact: true });
const editLotIdentifier = (scope: Locator) => scope.getByRole('textbox', { name: /^Identificador de Lote\b/ });

async function expectEditLot(lot: Locator, batch: (typeof editTeaBatches)[number]) {
  await expect(lot.getByRole('spinbutton', { name: /^Cajas?\b/ })).toHaveValue(String(batch.purchase_unit_quantity));
  await expect(lot.getByRole('spinbutton', { name: /^(Paquetes sueltos|Unidades sueltas)\b/ })).toHaveValue(String(batch.loose_unit_quantity));
  await expect(editLotIdentifier(lot)).toHaveValue(batch.batch_identifier);
  await expect(expiryInput(lot)).toHaveValue(batch.expiry_date);
}

for (const device of ['phone', 'portrait tablet'] as const) {
  touchReceptionTest(`S26 ${device} Edit retains split lots and sends one exact PUT`, async ({ page }) => {
    const { endpoint, writes } = await openEditProducts(page);
    const portrait = device === 'portrait tablet';
    const viewport = portrait ? receptionPortrait : { width: 390, height: 844 };
    await page.setViewportSize(viewport);
    const products = createProductsCard(page);
    const table = products.getByRole('table', { name: 'Productos', exact: true });
    const tea = phoneProduct(page, 'REC-03 Té');
    const sheet = phoneProductSheet(page, 'REC-03 Té');
    const close = button(sheet, 'Cerrar');
    const notes = products.getByRole('textbox', { name: 'Notas', exact: true });
    const draft = 'REC-03 EDICIÓN CONTINUA';
    const batches = [
      { ...editTeaBatches[0], loose_unit_quantity: 3 },
      { ...editTeaBatches[1], loose_unit_quantity: 3, batch_identifier: 'REC-03-TE-REFLUJO' },
    ];
    const lots = sheet.getByRole('listitem');
    const loose = (lot: Locator) => lot.getByRole('spinbutton', { name: /^(Paquetes sueltos|Unidades sueltas)\b/ });

    await expect(table).toBeHidden();
    await expectPhoneProgress(products, 1);
    await expectCompactProductLayout(tea, /^2 de 4 cajas?\b/i, 'Completo');
    await expect(products.getByText(/^3 cajas?$/i)).toBeVisible();
    await expect(notes).toHaveValue(editNotes);
    await notes.fill(draft);
    await tea.tap();
    await expect(close).toBeFocused();
    await expect(phoneReceived(sheet)).toHaveValue('2');
    await expect(lots).toHaveCount(2);
    await expectEditLot(lots.nth(0), editTeaBatches[0]);
    await expectEditLot(lots.nth(1), editTeaBatches[1]);
    if (portrait) {
      await expectPairedFields(lots.nth(0).getByRole('spinbutton', { name: /^Cajas?\b/ }), loose(lots.nth(0)));
      await expectPairedFields(editLotIdentifier(lots.nth(0)), expiryInput(lots.nth(0)));
    }
    await typeFocusedQuantity(page, loose(lots.nth(0)), '3');
    await typeFocusedQuantity(page, loose(lots.nth(1)), '3');
    await editLotIdentifier(lots.nth(1)).fill(batches[1].batch_identifier);

    if (portrait) {
      // Rotate before Apply; the landscape table must already have the draft.
      await page.setViewportSize({ width: viewport.height, height: viewport.width });
      await expect(sheet).toBeHidden();
      await expect(table).toBeVisible();
      await expect(desktopCreateNotes(page)).toHaveValue(draft);
      const landscapeLots = editTeaDistribution(page).getByRole('listitem');
      await expectEditLot(landscapeLots.nth(0), batches[0]);
      await expectEditLot(landscapeLots.nth(1), batches[1]);
      await page.setViewportSize(viewport);
      await expect(table).toBeHidden();
    } else {
      await close.tap();
      await expect(sheet).toBeHidden();
    }
    await tea.tap();
    await expect(close).toBeFocused();
    await expect(phoneReceived(sheet)).toHaveValue('2');
    await expectEditLot(lots.nth(0), batches[0]);
    await expectEditLot(lots.nth(1), batches[1]);
    await close.tap();
    await expect(sheet).toBeHidden();
    await expect(notes).toHaveValue(draft);
    expect(writes).toEqual([]);

    await button(page, 'Guardar').tap();
    await expect(page.getByText('Orden de recepción actualizada exitosamente', { exact: true })).toBeVisible();
    expect(writes).toEqual([{ method: 'PUT', url: endpoint, body: {
      store_id: active.id, reception_date: date, notes: draft,
      items: [
        { purchase_order_item_id: editPurchaseItems[0].id, batches: editCoffeeBatches },
        { purchase_order_item_id: editPurchaseItems[1].id, batches },
      ],
    } }]);
  });
}

touchReceptionTest('S26 Edit keeps focus in an open lot deletion confirmation across rotation', async ({ page }) => {
  const { writes } = await openEditProducts(page);
  await page.setViewportSize(receptionPortrait);
  const sheet = phoneProductSheet(page, 'REC-03 Té');
  const confirmation = page.getByRole('dialog', { name: 'Eliminar lote', exact: true });
  const firstBatch = { ...editTeaBatches[0], batch_identifier: 'REC-03-TE-SIN-GUARDAR' };
  await phoneProduct(page, 'REC-03 Té').tap();
  await expect(button(sheet, 'Cerrar')).toBeFocused();
  await editLotIdentifier(sheet.getByRole('listitem').nth(0)).fill(firstBatch.batch_identifier);
  await button(sheet, 'Eliminar lote 2 · REC-03 Té').tap();
  await expect(button(confirmation, 'Cancelar')).toBeFocused();
  await expect(confirmation).toHaveAccessibleDescription(/REC-03-TE-B/);

  await page.setViewportSize(receptionLandscape);
  await expect(sheet).toBeHidden();
  await expect(confirmation).toBeVisible();
  await expect.poll(() => confirmation.evaluate(dialog => dialog.contains(document.activeElement)), {
    message: 'Focus stays inside the deletion confirmation when the product sheet closes',
  }).toBe(true);
  await page.keyboard.press('Escape');
  await expect(confirmation).toBeHidden();

  const lots = editTeaDistribution(page).getByRole('listitem');
  await expect(lots).toHaveCount(2);
  await expectEditLot(lots.nth(0), firstBatch);
  await expectEditLot(lots.nth(1), editTeaBatches[1]);
  expect(writes).toEqual([]);
});

test('S25 Edit product quantity replaces on focus and keeps invalid drafts on blur', async ({ page }) => {
  const { writes } = await openEditProducts(page);
  const coffee = editProductRow(page, 'REC-03 Café');
  const received = coffee.getByRole('spinbutton', { name: 'Recibido · REC-03 Café (Caja)', exact: true });
  await expectReceptionInputNumber(received);
  await expect(received).toHaveValue('1');
  await typeFocusedQuantity(page, received, '2');
  await expect(received).toHaveValue('2');

  await received.focus();
  await page.keyboard.press('Backspace');
  await page.keyboard.press('Tab');
  await expect(received).toHaveValue('');
  await typeFocusedQuantity(page, received, '4');
  await expect(received).toHaveValue('4');
  await typeFocusedQuantity(page, received, '1.5');
  await expect(received).toHaveValue(/^1[.,]5$/);
  await button(page, 'Guardar').click();
  await expect(received).toHaveAccessibleDescription('Ingresa un número entero de 1 a 3.');
  expect(writes).toEqual([]);
});

for (const { scenario, fraction, expected, paste } of [
  { scenario: 'a comma fraction after typing', fraction: '0,2', expected: /^0[.,]2$/ },
  { scenario: 'a comma fraction after clipboard paste', fraction: '0,2', expected: /^0[.,]2$/, paste: true },
  { scenario: 'a typed .2 without a leading zero', fraction: '.2', expected: /^0?[.,]2$/ },
  { scenario: 'a typed ,2 without a leading zero', fraction: ',2', expected: /^0?[.,]2$/ },
]) {
  test(`S25 Edit product quantity rejects ${scenario}`, async ({ page }) => {
    const { writes } = await openEditProducts(page);
    const coffee = editProductRow(page, 'REC-03 Café');
    const received = coffee.getByRole('spinbutton', { name: 'Recibido · REC-03 Café (Caja)', exact: true });
    await expect(received).toHaveValue('1');
    if (!paste) {
      await typeFocusedQuantity(page, received, fraction);
    } else {
      await page.context().grantPermissions(['clipboard-read', 'clipboard-write'], { origin: new URL(page.url()).origin });
      await page.evaluate(text => navigator.clipboard.writeText(text), fraction);
      await received.focus();
      await expect(received).toBeFocused();
      await page.keyboard.press('ControlOrMeta+V');
      await page.keyboard.press('Tab');
      await expect(received).not.toBeFocused();
    }
    await expect(received).toHaveValue(expected);
    await button(page, 'Guardar').click();
    await expect(received).toHaveAttribute('aria-invalid', 'true');
    await expect(received).toHaveAccessibleDescription('Ingresa un número entero de 1 a 3.');
    expect(writes).toEqual([]);
  });
}

test('Edit Products loads saved units and expanded lots and sends one exact PUT without adding unsaved PO lines', async ({ page }, testInfo) => {
  let release!: () => void;
  const pending = new Promise<void>(resolve => { release = resolve; });
  const { endpoint, writes } = await openEditProducts(page, { pending });
  const products = createProductsCard(page);
  const coffee = editProductRow(page, 'REC-03 Café');
  const tea = editProductRow(page, 'REC-03 Té');
  const absent = editProductRow(page, 'REC-03 Azúcar');
  const notes = desktopCreateNotes(page);
  const store = combo(page, /^Tienda Destino/);
  const receptionDate = combo(page, 'Fecha de Recepción');
  const coffeeIdentifier = editLotIdentifier(coffee);
  await expect(combo(page, /^Orden de Compra/)).toHaveCount(0);
  await expect(page.getByRole('link', { name: `#${original.id}`, exact: true })).toHaveAttribute('href', new RegExp(`${purchasePath}$`));
  await expect(page.getByText('(no se puede cambiar)', { exact: true })).toBeVisible();
  await expect(store).toContainText(active.name);
  await expect(receptionDate).toHaveValue(date);
  await expect(notes).toHaveValue(editNotes);

  const receivedCoffee = coffee.getByRole('spinbutton', { name: 'Recibido · REC-03 Café (Caja)', exact: true });
  const receivedTea = tea.getByRole('spinbutton', { name: 'Recibido · REC-03 Té (Caja)', exact: true });
  await expect(coffee.getByText('3', { exact: true })).toBeVisible();
  await expect(receivedCoffee).toHaveValue('1');
  await expect(coffeeIdentifier).toHaveValue('REC-03-CAFE');
  await expect(coffeeIdentifier).toBeEditable();
  await expect(expiryInput(coffee)).toHaveValue('2028-01-20');
  await expect(tea.getByText('4', { exact: true })).toBeVisible();
  await expect(receivedTea).toHaveValue('2');
  await expect(absent.getByRole('cell', { name: 'Omitido de esta recepción', exact: true })).toBeVisible();
  await expect(absent.getByRole('spinbutton')).toHaveCount(0);

  const distribution = editTeaDistribution(page);
  const lots = distribution.getByRole('listitem');
  await expect(distribution).toBeVisible();
  await expect(lots).toHaveCount(2);
  await expectEditLot(lots.nth(0), editTeaBatches[0]);
  await expectEditLot(lots.nth(1), editTeaBatches[1]);
  const expiry = expiryInput(lots.nth(0));
  await expiry.click();
  const calendar = page.getByRole('dialog').filter({ has: page.getByRole('grid') });
  await expect(calendar).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(calendar).toBeHidden();
  await expect(expiry).toHaveValue('2028-02-14');
  await capture(page, testInfo, 'edit-products-saved-lots-desktop-dark');

  const updatedNotes = 'REC-03 NOTAS EDITADAS';
  await notes.fill(updatedNotes);
  const save = button(page, 'Guardar');
  const saving = button(page, 'Guardando…');
  await expect(page.locator('.layout-main').getByRole('separator')).toBeVisible();
  expect((await renderedBox(save)).height).toBeGreaterThanOrEqual(48);
  expect(writes).toEqual([]);
  try {
    await Promise.all([
      page.waitForRequest(request => request.url() === endpoint && request.method() === 'PUT'),
      save.dblclick(),
    ]);
    for (const control of [saving, store, receptionDate, notes, coffeeIdentifier, receivedTea]) await expect(control).toBeDisabled();
    await expect(saving.locator('.p-button-loading-icon')).toBeVisible();
  } finally {
    release();
  }
  await expect(page.getByText('Orden de recepción actualizada exitosamente', { exact: true })).toBeVisible();
  await expect(save).toBeEnabled();
  expect(writes).toEqual([{ method: 'PUT', url: endpoint, body: {
    store_id: active.id, reception_date: date, notes: updatedNotes,
    items: [
      { purchase_order_item_id: editPurchaseItems[0].id, batches: editCoffeeBatches },
      { purchase_order_item_id: editPurchaseItems[1].id, batches: editTeaBatches },
    ],
  } }]);
});

test('Edit Products adds a blank lot, restores and omits rows, and maps a rejected PUT to the submitted lot', async ({ page }, testInfo) => {
  const lotError = 'REC-03: revisa el identificador del segundo lote.';
  const notesError = 'REC-03: revisa las notas de edición.';
  const { endpoint, writes } = await openEditProducts(page, { mayViewPurchase: false, errors: {
    'items.0.batches.1.batch_identifier': lotError, notes: notesError,
  } });
  const products = createProductsCard(page);
  await expect(page.getByText(`#${original.id}`, { exact: true })).toBeVisible();
  await expect(page.getByRole('link', { name: `#${original.id}`, exact: true })).toHaveCount(0);
  const coffee = editProductRow(page, 'REC-03 Café');
  const distribution = editTeaDistribution(page);
  const lots = distribution.getByRole('listitem');
  await expect(editLotIdentifier(coffee)).toBeVisible();
  await expect(lots).toHaveCount(2);
  await expect(button(coffee, /Duplicar lote/i)).toHaveCount(0);
  await expect(button(distribution, /Duplicar lote/i)).toHaveCount(0);
  await editLotIdentifier(coffee).fill('REC-03-CAFE-BORRADOR');
  await button(coffee, 'Omitir · REC-03 Café').click();
  await button(coffee, 'Restaurar · REC-03 Café').click();
  await expect(editLotIdentifier(coffee)).toHaveValue('REC-03-CAFE-BORRADOR');
  await button(coffee, 'Omitir · REC-03 Café').click();

  const absent = editProductRow(page, 'REC-03 Azúcar');
  await button(absent, 'Restaurar · REC-03 Azúcar').click();
  await absent.getByRole('spinbutton', { name: 'Recibido · REC-03 Azúcar (Caja)', exact: true }).fill('1');
  await editLotIdentifier(absent).fill('REC-03-RESTAURADO');
  await button(distribution, 'Agregar otro lote').click();
  await expect(lots).toHaveCount(3);
  await expectEditLot(lots.nth(2), { purchase_unit_quantity: 0, loose_unit_quantity: 0, expiry_date: '', batch_identifier: '' });
  await editLotIdentifier(lots.nth(2)).fill('REC-03-LOTE-DESCARTABLE');
  await expect(editLotIdentifier(lots.nth(0))).toHaveValue('REC-03-TE-A');
  await button(lots.nth(2), 'Eliminar lote 3 · REC-03 Té').click();
  const deletion = page.getByRole('dialog', { name: 'Eliminar lote', exact: true });
  await expect(deletion.getByText('Eliminar el lote REC-03-LOTE-DESCARTABLE de REC-03 Té quita sus cantidades de este borrador de recepción.', { exact: true })).toBeVisible();
  await capture(deletion, testInfo, 'edit-products-delete-added-lot-desktop-dark');
  await button(deletion, 'Eliminar lote').click();
  await expect(lots).toHaveCount(2);
  await expectEditLot(lots.nth(0), editTeaBatches[0]);
  await expectEditLot(lots.nth(1), editTeaBatches[1]);
  await button(page, 'Ocultar lotes · REC-03 Té').click();
  await expect(distribution).toBeHidden();

  const notes = desktopCreateNotes(page);
  await notes.fill('REC-03 NOTAS PENDIENTES');
  expect(writes).toEqual([]);
  const save = button(page, 'Guardar');
  await save.click();
  await expect(page.locator('.p-toast-message-warn').getByText('Hay 2 campos pendientes de completar', { exact: true })).toBeVisible();
  await expect(save).toBeEnabled();
  await expect(distribution).toBeVisible();
  const secondIdentifier = editLotIdentifier(lots.nth(1));
  await expect(secondIdentifier).toBeFocused();
  await expect(secondIdentifier).toHaveAccessibleDescription(lotError);
  await expect(editLotIdentifier(lots.nth(0))).not.toHaveAccessibleDescription(lotError);
  await expect(notes).toHaveAccessibleDescription(notesError);
  await expect(notes).toHaveValue('REC-03 NOTAS PENDIENTES');
  await expect(editLotIdentifier(absent)).toHaveValue('REC-03-RESTAURADO');
  const errorNavigation = products.getByRole('navigation', { name: 'Por favor revisa los errores en el formulario', exact: true });
  await expect(errorNavigation.getByRole('link', { name: notesError, exact: true })).toHaveCount(1);
  await errorNavigation.getByRole('link', { name: lotError, exact: true }).press('Enter');
  await expect(secondIdentifier).toBeFocused();
  await capture(page, testInfo, 'edit-products-rejected-put-desktop-dark');
  await secondIdentifier.fill('REC-03-TE-B-CORREGIDO');
  await expect(secondIdentifier).not.toHaveAccessibleDescription(lotError);
  await expect(notes).toHaveAccessibleDescription(notesError);
  expect(writes).toEqual([{ method: 'PUT', url: endpoint, body: {
    store_id: active.id, reception_date: date, notes: 'REC-03 NOTAS PENDIENTES',
    items: [
      { purchase_order_item_id: editPurchaseItems[1].id, batches: editTeaBatches },
      { purchase_order_item_id: editPurchaseItems[2].id, batches: [
        { purchase_unit_quantity: 1, loose_unit_quantity: 0, expiry_date: null, batch_identifier: 'REC-03-RESTAURADO' },
      ] },
    ],
  } }]);
});

test('Edit Products blocks Save when a persisted reception line is not linked to the purchase order', async ({ page }) => {
  const { writes } = await openEditProducts(page, { hasUnlinkedItem: true });
  await expect(editLotIdentifier(editProductRow(page, 'REC-03 Café'))).toHaveValue('REC-03-CAFE');
  const explanation = page.getByText('No se puede guardar porque hay productos de la recepción sin vincular a la orden de compra.', { exact: true });
  await expect(explanation).toBeVisible();
  const save = button(page, 'Guardar');
  await expect(save).toBeDisabled();
  await save.scrollIntoViewIfNeeded();
  const { left, right, centerY } = await renderedBox(save);
  await page.mouse.click((left + right) / 2, centerY);
  await expect(save).toBeDisabled();
  await expect(explanation).toBeVisible();
  expect(writes).toEqual([]);
});

test('Edit Products displays the exact status-only PUT rejection and retains notes', async ({ page }) => {
  // The reception was pending when opened but no longer qualifies when saved.
  const status = 'Only pending reception orders can be updated.';
  const { endpoint, writes } = await openEditProducts(page, { errors: { status } });
  const notes = desktopCreateNotes(page);
  const draft = 'REC-03 NOTAS TRAS RECHAZO DE ESTADO';
  await notes.fill(draft);
  const save = button(page, 'Guardar');
  await save.click();
  await expect(page.getByText(status, { exact: true }).filter({ visible: true }).first()).toBeVisible();
  await expect(notes).toHaveValue(draft);
  await expect(save).toBeEnabled();
  await expect(button(page, 'Guardando…')).toHaveCount(0);
  expect(writes).toEqual([{ method: 'PUT', url: endpoint, body: expect.objectContaining({ notes: draft }) }]);
});

const showReceptionItems = editReceptionItems.map((item, index) => {
  const price = index === 0 ? '11.25' : '37.45';
  return {
    ...item,
    price,
    total: (Number(item.quantity) * Number(price)).toFixed(2),
    purchase_order_item: {
      ...item.purchase_order_item,
      price,
      total: (Number(item.purchase_order_item.quantity) * Number(price)).toFixed(2),
    },
  };
});
const showGrants = [...listGrants, 'reception_order.manage'];

async function openShowProducts(page: Page, grants: string[], status: 'pending' | 'completed' = 'pending', lineItems: Record<string, unknown>[] = showReceptionItems) {
  await syntheticPage(page, showPath, 'ReceptionOrders/Show/Index', () => ({
    receptionOrder: {
      id: reception.id, purchase_order_id: original.id, status, store_id: active.id, store: active,
      user, user_id: user.id, vendor, vendor_id: vendor.id, reception_date: editWebDate(date),
      created_at: reception.created_at, updated_at: reception.created_at, notes: editNotes,
      purchase_order: { id: original.id, status: original.status, order_date: original.order_date, total: '550.00', discount: '37.00', vendor },
      line_items: lineItems,
    },
  }), grants, listPath, 'YYYY-MM-DD');
  const writes: string[] = [];
  await page.route('**/*', async route => {
    const request = route.request();
    if (['GET', 'HEAD', 'OPTIONS'].includes(request.method())) return route.fallback();
    writes.push(`${request.method()} ${request.url()}`);
    await route.abort();
  });
  await page.goto(showPath);
  await expect(title(page, `Orden de Recepción #${reception.id}`)).toBeVisible();
  return writes;
}

test('Reception detail has one action row outside the cards', async ({ page }) => {
  await openShowProducts(page, showGrants);

  const main = page.locator('.layout-main');
  for (const width of [1440, 390]) {
    await page.setViewportSize({ width, height: 844 });
    for (const name of ['Cancelar', 'Editar', 'Completar']) {
      const action = button(main, name);
      await expect(action).toHaveCount(1);
      await expect(action).toBeVisible();
      await expect(main.locator('.p-card').getByRole('button', { name, exact: true })).toHaveCount(0);
      await expect.poll(() => action.evaluate(element => {
        const cards = element.closest('.layout-main')!.querySelectorAll('.p-card');
        const lastCard = cards.item(cards.length - 1);
        return element.getBoundingClientRect().top >= lastCard.getBoundingClientRect().bottom;
      })).toBe(true);
    }
  }
});

for (const [screen, open] of [
  ['Edit', openEditProducts], ['Show', (page: Page) => openShowProducts(page, showGrants)],
] as const) {
  test(`Reception ${screen} purchase order link target is at least 44 × 44 on phone and tablet`, async ({ page }) => {
    await open(page);
    const link = page.locator('.layout-main').getByRole('link', { name: `#${original.id}`, exact: true });
    for (const [device, viewport] of [
      ['phone', { width: 390, height: 844 }], ['tablet', { width: 1024, height: 768 }],
    ] as const) {
      await test.step(device, async () => {
        await page.setViewportSize(viewport);
        await expect(link).toBeVisible();
        await expect.soft.poll(async () => {
          const { left, right, height } = await renderedBox(link);
          return Math.min(right - left, height);
        }, { message: `${screen} purchase order link on ${device} is at least 44 × 44 CSS pixels` }).toBeGreaterThanOrEqual(44);
      });
    }
  });
}

const showEditAction = (scope: Locator) => button(scope, 'Editar').or(scope.getByRole('link', { name: 'Editar', exact: true }));

test('Show Products groups gross amounts and visible lots and places actions after the content', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  const writes = await openShowProducts(page, showGrants);
  const workspace = page.locator('.layout-main');
  const text = (name: string | RegExp) => workspace.getByText(name, { exact: true }).filter({ visible: true });
  await expect(text('Productos')).toBeVisible();
  const assertReadOnlyProducts = async () => {
    await Promise.all([
      ...['REC-03 Café', 'REC-03 Té', 'USD 11.25', 'USD 74.90'].map(name => expect.soft(text(name)).toHaveCount(1)),
      ...['USD 49.93', 'USD 24.97'].map(amount => expect.soft(text(amount)).toHaveCount(0)),
      ...[
        'REC-03-CAFE', '2028-01-20', /^1\s+cajas?$/i,
        'REC-03-TE-A', '2028-02-14', /^1\s+cajas?\s*\+\s*2\s+(?:paq\.?|paquetes?)$/i,
        'REC-03-TE-B', '2028-04-09', /^(?:0\s+cajas?\s*\+\s*)?4\s+(?:paq\.?|paquetes?)$/i,
      ].map(value => expect(text(value)).toBeVisible()),
    ]);
  };
  await assertReadOnlyProducts();
  const notes = text(editNotes);
  await expect(notes).toBeVisible();
  await expect.soft(text('Resumen')).toHaveCount(0);
  await expect.soft(text(active.name)).toHaveCount(1);
  await expect.soft(text(date)).toHaveCount(1);
  await expect(workspace.getByRole('link', { name: `#${original.id}`, exact: true })).toHaveAttribute('href', new RegExp(`${purchasePath}$`));
  const cancel = button(workspace, 'Cancelar');
  const edit = showEditAction(workspace);
  const complete = button(workspace, 'Completar');
  const actions = [cancel, edit, complete];
  const lotText = text('REC-03-TE-B');
  for (const action of actions) await expect(action).toBeEnabled();
  await expect.soft.poll(async () => {
    const [pageBounds, noteBounds, lastLot, left, editBounds, right] = await Promise.all([
      workspace, notes, lotText, cancel, edit, complete,
    ].map(item => renderedBox(item)));
    const center = (pageBounds.left + pageBounds.right) / 2;
    const contentBottom = Math.max(noteBounds.centerY + noteBounds.height / 2, lastLot.centerY + lastLot.height / 2);
    const footer = [left, editBounds, right];
    return footer.every(action => action.centerY - action.height / 2 >= contentBottom)
      && Math.max(...footer.map(action => action.centerY)) - Math.min(...footer.map(action => action.centerY)) <= 1
      && left.right < center && editBounds.left >= center && editBounds.right <= right.left;
  }, { message: 'Desktop footer follows products and notes, with Cancel left and Edit and Complete right' }).toBe(true);
  await capture(workspace, testInfo, 'show-products-footer-desktop-dark');

  await page.setViewportSize({ width: 390, height: 844 });
  await assertReadOnlyProducts();
  await expect(notes).toBeVisible();
  await expectNoHorizontalOverflow(page);
  for (const action of actions) {
    await action.scrollIntoViewIfNeeded();
    await expect(action).toBeInViewport();
  }
  await capture(page, testInfo, 'show-products-footer-phone-dark');
  await complete.click();
  const dialog = page.getByRole('dialog', { name: `Completar recepción #${reception.id}`, exact: true });
  await expect(dialog).toBeVisible();
  await button(dialog, 'Cancelar').click();
  await expect(dialog).toBeHidden();
  expect(writes).toEqual([]);
});

test('Show Products keeps desktop column associations and historical purchase units', async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  const [coffee, tea] = showReceptionItems;
  const writes = await openShowProducts(page, showGrants, 'pending', [
    {
      ...coffee,
      conversion_factor: 6,
      purchase_order_item: { ...coffee.purchase_order_item, unit_id: null, unit: null },
      product_variant: { ...coffee.product_variant, product: {
        ...coffee.product_variant.product, measurement_unit: splitPurchaseItem.product_variant.product.measurement_unit,
      } },
      batch_allocations: coffee.batch_allocations.map(batch => ({ ...batch, base_quantity: 6 })),
    },
    {
      ...tea,
      conversion_factor: 6,
      purchase_order_item: { ...tea.purchase_order_item, unit: { ...tea.purchase_order_item.unit, conversion_factor: 12 } },
    },
  ]);
  const table = page.getByRole('table', { name: 'Productos', exact: true });
  const gross = 'Importe bruto de la línea recibida';
  const expiry = 'Vencimiento';
  await expect(table.getByRole('columnheader')).toHaveText(['Producto', 'Recibido', 'Lote', expiry, gross]);

  const associatedColumns = (value: Locator) => value.evaluate(element => {
    const cell = element.closest('td, th');
    const table = cell?.closest('table');
    if (!(cell instanceof HTMLTableCellElement) || !table) return null;
    const headers = Array.from(table.querySelectorAll('thead th'));
    const explicit = cell.getAttribute('headers')?.match(/\S+/g);
    if (explicit) return headers.filter(header => explicit.includes(header.id)).map(header => header.textContent.trim());
    // In the native five-column grid, a cell inherits every column header it spans.
    const start = Array.from((cell.parentElement as HTMLTableRowElement).cells)
      .slice(0, cell.cellIndex).reduce((column, previous) => column + previous.colSpan, 0);
    return headers.slice(start, start + cell.colSpan).map(header => header.textContent.trim());
  });
  for (const date of ['2028-02-14', '2028-04-09']) {
    expect.soft(await associatedColumns(table.getByText(date, { exact: true })), `Expiry ${date} belongs only to its expiry column`).toEqual([expiry]);
  }
  const countColumns = await associatedColumns(table.getByText('2 lotes', { exact: true }));
  expect.soft(countColumns).not.toBeNull();
  expect.soft(countColumns ?? [], 'The lot count is not under the expiry header').not.toContain(expiry);
  const coffeeRow = table.getByRole('row').filter({ has: page.getByText('REC-03 Café', { exact: true }) });
  await Promise.all([
    expect.soft(table.getByText('1 Caja = 6 paq', { exact: true })).toBeVisible(),
    expect.soft(table.getByText('1 Caja = 12 paq', { exact: true })).toHaveCount(0),
    expect.soft(coffeeRow.getByText('1 Unidad de Compra', { exact: true })).toBeVisible(),
    expect.soft(coffeeRow.getByText('1 Paquete', { exact: true })).toHaveCount(0),
  ]);
  expect(writes).toEqual([]);
});

test('Show Products honors action grants and hides mutations on completed receptions', async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
  const workspace = page.locator('.layout-main');
  const view = 'reception_order.view';
  const edit = 'reception_order.edit';
  const manage = 'reception_order.manage';
  for (const { status, grants, mayEdit, mayManage } of [
    { status: 'pending', grants: [view], mayEdit: false, mayManage: false },
    { status: 'pending', grants: [view, edit], mayEdit: true, mayManage: false },
    { status: 'pending', grants: [view, manage], mayEdit: false, mayManage: true },
    { status: 'completed', grants: showGrants, mayEdit: false, mayManage: false },
  ] as const) {
    await test.step(`${status}: ${grants.join(', ')}`, async () => {
      const writes = await openShowProducts(page, [...grants], status);
      await expect.soft(workspace.locator('[aria-current="step"]')).toHaveCount(0);
      const statusLabel = status === 'pending' ? 'Pendiente' : 'Completado';
      await expect(workspace.locator('.p-tag').getByText(statusLabel, { exact: true })).toBeVisible();
      await expect(workspace.getByText('REC-03-TE-B', { exact: true })).toBeVisible();
      await expect(workspace.getByText(editNotes, { exact: true })).toBeVisible();
      for (const [action, allowed] of [
        [showEditAction(workspace), mayEdit], [button(workspace, 'Completar'), mayManage], [button(workspace, 'Cancelar'), mayManage],
      ] as const) {
        if (allowed) await expect(action).toBeEnabled();
        else await expect(action).toHaveCount(0);
      }
      expect(writes).toEqual([]);
    });
  }
});

test('an archived destination remains in history, not in eligibility controls', async ({ page }, testInfo) => {
  const permissions = [...listGrants, 'reception_order.manage'];
  await page.setViewportSize({ width: 1024, height: 768 });
  await syntheticPage(page, editPath, 'ReceptionOrders/Edit/Index', () => ({ receptionOrder: reception, stores: [active] }), permissions, listPath);
  await syntheticPage(page, showPath, 'ReceptionOrders/Show/Index', () => ({ receptionOrder: reception }), permissions, listPath);
  await page.goto(editPath);
  await expect(title(page, `Editar Orden de Recepción #${reception.id}`)).toBeVisible();
  const destination = combo(page, /^Tienda Destino/);
  await expect(page.getByText(`Sucursal actual: ${historical.name}`, { exact: true })).toBeVisible();
  await expect(page.getByText('La sucursal actual no es un destino habilitado. Selecciona una sucursal habilitada.', { exact: true })).toBeVisible();
  await expect(destination).toHaveText('Seleccionar Tienda');
  await expectDarkContrast(page, testInfo, 'reception-edit-purchase-dark', [
    page.getByRole('link', { name: `#${original.id}`, exact: true }),
    page.getByText('(no se puede cambiar)', { exact: true }),
  ]);
  await destination.press('Enter');
  const options = page.getByRole('listbox').getByRole('option');
  await expect(options).toHaveText([active.name]);
  await page.keyboard.press('Escape');
  await expectNoHorizontalOverflow(page);
  await capture(page, testInfo, 'reception-edit-historical-store-tablet-dark');

  await page.setViewportSize({ width: 1600, height: 1000 });
  await page.goto(showPath);
  await lightTheme(page);
  await expect(title(page, 'Orden de Recepción #8201')).toBeVisible();
  await expect(page.getByText(historical.name, { exact: true }).first()).toBeVisible();
  const complete = button(page, 'Completar');
  await expect(complete).toBeVisible();
  await expect(complete).toBeDisabled();
  await expect(page.getByText('REC-03-LOTE', { exact: true })).toBeVisible();
  await expect(page.getByText('USD 10.00', { exact: true })).toBeVisible();
  await expectNoHorizontalOverflow(page);
  await capture(page, testInfo, 'reception-detail-historical-store-desktop-light');
  const writes = observeRequests(page, `${showPath}/cancel`, 'PATCH');
  await button(page, 'Cancelar').press('Enter');
  const dialog = page.getByRole('dialog', { name: 'Cancelar Orden de Recepción', exact: true });
  await expect(dialog.getByRole('textbox', { name: 'Razón de Cancelación', exact: true })).toBeVisible();
  await capture(dialog, testInfo, 'reception-cancel-dialog-desktop-light');
  const keepPending = button(dialog, 'Mantener la recepción pendiente');
  await expect(keepPending).toBeVisible();
  await expect(keepPending).toHaveText('Mantener la recepción pendiente');
  await keepPending.click();
  await expect(dialog).toBeHidden();
  await expect(page).toHaveURL(/\/reception-orders\/8201$/);
  expect(writes).toEqual([]);
});
