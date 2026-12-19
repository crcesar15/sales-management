import { expect, test, type Locator, type Page, type TestInfo } from '@playwright/test';
import { login } from './helpers';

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
  propsFor: (url: URL, inertiaVisit: boolean) => Record<string, unknown>,
  permissions: string[],
  templatePath = path,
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
    const replacePage = (inertia: { component: string; url: string; props: { auth: { user: { permissions: string[] } } } }) => ({
      ...inertia, component, url: url.pathname + url.search,
      props: { ...inertia.props, ...propsFor(url, inertiaVisit), auth: {
        ...inertia.props.auth, user: { ...inertia.props.auth.user, permissions },
      } },
    });
    if (inertiaVisit) {
      await route.fulfill({ response, json: replacePage(await response.json()) });
    } else {
      const body = await response.text();
      const script = /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/;
      expect(body).toMatch(script);
      await route.fulfill({ response, body: body.replace(script, (_match, open, json, close) =>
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

async function openList(page: Page, permissions: string[], visits: string[] = [], query = '') {
  await syntheticPage(page, listPath, 'ReceptionOrders/Index', (url, inertiaVisit) => {
    const status = url.searchParams.get('status') || '';
    if (inertiaVisit) visits.push(status);
    const data = [reception, completed].filter(order => !status || order.status === status);
    return {
      receptionOrders: { data, meta: { current_page: 1, last_page: 1, per_page: 25, total: data.length } },
      filters: { status, filter: url.searchParams.get('filter') || '', order_by: 'created_at', order_direction: 'desc' },
      stores: [active, historical], vendors: [vendor],
    };
  }, permissions);
  await page.goto(`${listPath}${query}`);
  await expect(title(page, 'Órdenes de Recepción')).toBeVisible();
}

const listRow = (page: Page, status: string) => page.getByRole('row').or(page.getByRole('listitem'))
  .filter({ has: page.getByText(status, { exact: true }) });

test.beforeEach(async ({ page }) => {
  await login(page);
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

async function openCreate(page: Page, stores: typeof active[]) {
  await syntheticPage(page, createPath, 'ReceptionOrders/Create/Index', () => ({
    purchaseOrders: [original, replacement], stores,
  }), ['reception_order.create', 'reception_order.view']);
  await page.goto(createPath);
  await expect(title(page, 'Crear Orden de Recepción')).toBeVisible();
}

async function selectPurchase(page: Page, id: number) {
  await combo(page, /^Orden de Compra/).click();
  await page.getByRole('option').filter({ hasText: `#${id}` }).click();
}

test('declining a purchase switch keeps edited lots; confirming replaces them with the new available quantity', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await openCreate(page, [active]);
  const selector = combo(page, /^Orden de Compra/);
  const identifier = page.getByRole('textbox', { name: 'Identificador de Lote', exact: true });
  const quantity = page.getByRole('spinbutton', { name: 'Caja', exact: true });
  const decision = page.getByRole('alertdialog').or(page.getByRole('dialog'))
    .filter({ has: button(page, /^(Cancelar|No)$/) });

  await selectPurchase(page, original.id);
  await expect(quantity).toHaveValue('3');
  await identifier.fill('REC-03-EDITADO');
  await quantity.fill('1');
  await quantity.press('Tab');
  await expect(quantity).toHaveValue('1');
  await selectPurchase(page, replacement.id);
  await expect(decision).toBeVisible({ timeout: 3000 });
  await expect(decision).toHaveAccessibleName(/\S/);
  await capture(decision, testInfo, 'purchase-switch-confirmation-phone-dark');
  await button(decision, /^(Cancelar|No)$/).press('Enter');
  await expect(decision).toBeHidden();
  await expect(selector).toContainText('#8101');
  await expect(page.getByText('REC-03 Café', { exact: true })).toBeVisible();
  await expect(identifier).toHaveValue('REC-03-EDITADO');
  await expect(quantity).toHaveValue('1');

  await selectPurchase(page, replacement.id);
  await button(decision, /^(Cambiar|Confirmar|Descartar|Sí)(\b|,)/).click();
  await expect(decision).toBeHidden();
  await expect(selector).toContainText('#8102');
  await expect(page.getByText('REC-03 Café', { exact: true })).toHaveCount(0);
  await expect(page.getByText('REC-03 Té', { exact: true })).toBeVisible();
  await expect(identifier).toHaveValue('');
  await expect(quantity).toHaveValue('2');
  await expect(page).toHaveURL(/\/reception-orders\/create$/);
  await identifier.scrollIntoViewIfNeeded();
  await expectNoHorizontalOverflow(page);
  await capture(page, testInfo, 'reception-create-replacement-lots-phone-dark');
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
  await openCreate(page, [active]);
  await selectPurchase(page, original.id);
  const store = combo(page, /^Tienda Destino/);
  const date = combo(page, 'Fecha de Recepción');
  const notes = page.getByRole('textbox', { name: 'Notas', exact: true });
  const lot = page.getByRole('textbox', { name: 'Identificador de Lote', exact: true });
  await store.click();
  await page.getByRole('option', { name: active.name, exact: true }).click();
  await lot.fill('REC-03-ENVIADO');
  const endpoint = new URL(listPath, page.url()).href;
  let release!: () => void;
  const pending = new Promise<void>(resolve => { release = resolve; });
  await page.route(endpoint, async route => {
    if (route.request().method() !== 'POST') return route.fallback();
    await pending;
    await route.abort();
  });

  try {
    await Promise.all([
      page.waitForRequest(request => request.url() === endpoint && request.method() === 'POST'),
      button(page, 'Guardar').click(),
    ]);
    for (const control of [button(page, 'Guardando…'), combo(page, /^Orden de Compra/), store, date, notes, lot]) {
      await expect.soft(control).toBeDisabled();
    }
    await expect(lot).toHaveValue('REC-03-ENVIADO');
  } finally {
    release();
  }
});

test('create explains when there are no eligible destinations', async ({ page }) => {
  await openCreate(page, []);
  await expect(page.getByText('No hay sucursales habilitadas como destino', { exact: true })).toBeVisible();
  await expect(combo(page, /^Tienda Destino/)).not.toContainText(historical.name);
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
