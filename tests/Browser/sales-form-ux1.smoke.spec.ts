import { expect, test, type Locator, type Page } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const phone = { width: 390, height: 844 };
const wide = { width: 1440, height: 960 };
const listPath = '/sales-orders';
const createPath = `${listPath}/create`;
const orderId = 61201;
const editPath = `${listPath}/${orderId}/edit`;
const store = { id: 1, name: 'Tienda original de prueba' };
const creator = { id: 61202, full_name: 'Elena Creadora' };
const variant = { id: 61203, identifier: 'UX1-SHELL', price: 10, stock: 7, product: { id: 61204, name: 'Café de prueba' } };
const draft = {
  id: orderId, origin: 'administration', status: 'draft', payment_status: 'pending',
  store_id: store.id, store, user: creator, customer_id: null, notes: null,
  discount_type: 'flat', discount_value: 0, discount: 0,
  sub_total: 10, tax_amount: 0, total: 10, outstanding_balance: 10,
  exact: { sub_total: '10', discount: '0', discount_value: '0', tax_amount: '0', total: '10', outstanding_balance: '10', tax_rate_snapshot: '0', monetary_precision: 2 },
  items: [{
    id: 61205, product_variant_id: variant.id, product_variant: variant, sale_unit_id: null,
    quantity: 1, unit_price: 10, conversion_factor: 1, line_discount: 0, line_total: 10,
    exact: { unit_price: '10', line_discount: '0', line_total: '10' },
  }],
  payments: [],
};

const save = (page: Page) => page.getByRole('button', { name: 'Guardar', exact: true });
const back = (page: Page) => page.getByRole('button', { name: /^(Volver|Atrás)$/ });
const viewList = (page: Page) => page.getByRole('button', { name: 'Ver listado', exact: true })
  .or(page.getByRole('link', { name: 'Ver listado', exact: true }));
const title = (page: Page) => page.getByRole('heading', { level: 1 });
const taxId = (page: Page) => page.getByRole('textbox', { name: 'Identificación tributaria del cliente', exact: true });
const walkIn = (page: Page) => page.getByRole('button', { name: 'Vender a un cliente ocasional', exact: true });
const unsaved = 'Tienes cambios sin guardar. ¿Salir de esta página sin guardarlos?';

async function mockCreateVisit(page: Page, stores: (typeof store)[]) {
  // Keep the real Inertia transition and supply the synthetic authorized stores only.
  await page.route(`**${createPath}`, async route => {
    expect(route.request().headers()['x-inertia']).toBe('true');
    const response = await route.fetch({ maxRedirects: 0 });
    expect(response.status()).toBe(200);
    const inertia = await response.json();
    return route.fulfill({ response, json: { ...inertia, props: { ...inertia.props, stores } } });
  });
}

async function openEdit(page: Page, order: Record<string, unknown> = draft) {
  await hydrate(page, editPath, 'SalesOrders/Edit/Index', {
    order, saleActions: { edit: true, manage: true, collect: true }, canReceivePayments: false,
  }, 2);
  await page.goto(editPath);
}

async function expectSaveAfterContent(page: Page, ...content: Locator[]) {
  const action = save(page);
  await expect(action).toHaveCount(1);
  await expect(action).toBeVisible();
  for (const section of content) await expect(section).toBeVisible();
  await expect.poll(async () => {
    const button = await action.boundingBox();
    const sections = await Promise.all(content.map(section => section.boundingBox()));
    return button !== null && sections.every(section => section !== null && button.y >= section.y + section.height);
  }, { message: 'Save must render below the product content and the end of the summary/form' }).toBe(true);

  // A docked wrapper could happen to land below the summary at this viewport.
  expect(await action.evaluate(element => {
    for (let node: Element | null = element; node && node !== document.body; node = node.parentElement) {
      if (['absolute', 'fixed', 'sticky'].includes(getComputedStyle(node).position)) return false;
    }
    return true;
  }), 'Save and its wrappers must remain in document flow, outside the sticky header').toBe(true);
}

test.beforeEach(async ({ page }) => {
  await login(page);
  await page.setViewportSize(phone);
});

for (const mode of ['Create', 'Edit'] as const) {
  test(`${mode} has one in-flow Save below the last form content at phone and desktop widths`, async ({ page }) => {
    if (mode === 'Create') {
      await hydrate(page, createPath, 'SalesOrders/Create/Index', { stores: [store] }, 2);
      await page.goto(createPath);
    } else {
      await openEdit(page);
    }
    const content = [page.getByRole('region', { name: 'Venta actual', exact: true }), page.getByText('Total', { exact: true })];
    if (mode === 'Edit') content.push(page.getByRole('textbox', { name: 'Notas', exact: true }));
    await expectSaveAfterContent(page, ...content);
    await page.setViewportSize(wide);
    await expectSaveAfterContent(page, ...content);
  });
}

test('direct Create offers the authorized list action but not a fallback Back', async ({ page }) => {
  // Login visited an unrelated page first. Browser history is not a sales origin.
  await hydrate(page, createPath, 'SalesOrders/Create/Index', { stores: [store] }, 2);
  await page.goto(createPath);
  await expect(title(page)).toHaveCount(1);
  await expect(title(page)).toHaveText(/^Crear (?:orden de venta|pedido de venta|venta)$/i);
  await expect(title(page)).toHaveCSS('font-size', '20px');
  await expect(back(page)).toHaveCount(0);
  await expect(viewList(page)).toBeVisible();
  await viewList(page).click();
  await expect(page).toHaveURL(listPath);
});

test('create-only users have no list action and Create has no customer selector', async ({ page }) => {
  await hydrate(page, createPath, 'SalesOrders/Create/Index', {
    stores: [store], auth: { user: { id: 61206, full_name: 'Alicia Operadora', roles: [], permissions: ['sales.create'], locale: 'es' } },
  }, 2);
  await page.goto(createPath);
  await expect(save(page)).toBeVisible();
  await expect(back(page)).toHaveCount(0);
  await expect(viewList(page)).toHaveCount(0);
  await expect(page.getByText('Identificación tributaria del cliente', { exact: true })).toHaveCount(0);
  await expect(taxId(page)).toHaveCount(0);
  await expect(page.getByRole('combobox', { name: /cliente/i })).toHaveCount(0);
  await expect(walkIn(page)).toHaveCount(0);
});

test('draft Edit identifies the record, original store and recorded creator without identity controls', async ({ page }) => {
  await openEdit(page);
  await Promise.all([
    expect.soft(title(page)).toHaveCount(1),
    expect.soft(title(page)).toHaveText(new RegExp(`^Editar (?:orden de venta|pedido de venta|venta) #${orderId}$`, 'i')),
    expect.soft(title(page)).toHaveCSS('font-size', '20px'),
    expect.soft(back(page)).toHaveCount(0),
    expect.soft(page.getByText(store.name, { exact: true })).toBeVisible(),
    expect.soft(page.getByText(creator.full_name, { exact: true })).toBeVisible(),
    ...(['combobox', 'textbox'] as const).map(role =>
      expect.soft(page.getByRole(role, { name: /tienda|creador|cread[oa] por/i })).toHaveCount(0),
    ),
  ]);
});

test('draft Edit preserves the real customer, aggregate debt warning and walk-in option', async ({ page }) => {
  const customer = { id: 61207, tax_id: '61207', tax_id_name: 'Cliente de prueba' };
  await page.route(url => url.pathname === '/api/v1/sales-orders/customer-debt', route => {
    const query = new URL(route.request().url()).searchParams;
    expect(route.request().method()).toBe('GET');
    expect(query.get('channel')).toBe('administration');
    expect(query.get('store_id')).toBe(String(store.id));
    expect(query.get('sales_order_id')).toBe(String(orderId));
    expect(query.get('customer_id')).toBe(String(customer.id));
    return route.fulfill({ json: { data: { outstanding_balance: '37.25' } } });
  });
  await openEdit(page, { ...draft, customer_id: customer.id, customer });
  await expect(page.getByText('61207 — Cliente de prueba', { exact: true })).toBeVisible();
  const warning = page.getByRole('alert').filter({ hasText: /deuda del cliente/i });
  await expect(warning).toHaveText('Deuda del cliente por ventas entregadas: USD 37.25');
  await expect(warning.getByRole('link')).toHaveCount(0);
  await expect(warning.getByRole('button')).toHaveCount(0);
  await expect(save(page)).toBeEnabled();

  await page.getByRole('button', { name: 'Quitar cliente', exact: true }).click();
  await expect(taxId(page)).toBeVisible();
  await expect(warning).toHaveCount(0);
  await walkIn(page).click();
  await expect(page.getByText('Cliente ocasional', { exact: true })).toBeVisible();
  await expect(warning).toHaveCount(0);
});

test('Back from a dirty Create can keep the draft or restore the actual filtered list', async ({ page }) => {
  const origin = `${listPath}?search=61201`;
  await hydrate(page, origin, 'SalesOrders/Index', { stores: [store], filters: { search: '61201' } }, 2);
  await mockCreateVisit(page, [store]);
  await page.route('**/variants/search?**', route => route.fulfill({ json: { data: [variant] } }));
  await page.goto(origin);
  await page.getByRole('button', { name: 'Agregar pedido de venta', exact: true }).click();
  await expect(page).toHaveURL(createPath);
  await expect(back(page)).toBeVisible();
  await expect(viewList(page)).toHaveCount(0);
  const [arrow, heading] = await Promise.all([back(page).boundingBox(), title(page).boundingBox()]);
  expect(arrow?.width).toBeGreaterThanOrEqual(44);
  expect(arrow?.height).toBeGreaterThanOrEqual(44);
  expect(arrow && heading && arrow.x + arrow.width <= heading.x, 'Back sits to the left of the task title').toBe(true);

  await page.getByRole('button', { name: 'Agregar productos', exact: true }).click();
  const picker = page.getByRole('dialog', { name: 'Agregar productos', exact: true });
  const search = picker.getByRole('textbox', { name: 'Buscar productos', exact: true });
  await search.fill(variant.product.name);
  await search.press('Enter');
  await picker.getByRole('button', { name: `Agregar ${variant.product.name}`, exact: true }).click();
  await expect(picker).toBeHidden();
  const line = page.getByRole('region', { name: 'Venta actual', exact: true }).getByText(variant.product.name, { exact: true });
  await expect(line).toBeVisible();

  const prompts: string[] = [];
  let discard = false;
  page.on('dialog', async dialog => {
    prompts.push(dialog.message());
    if (discard) await dialog.accept();
    else await dialog.dismiss();
  });
  await back(page).click();
  expect(prompts).toEqual([unsaved]);
  await expect(page).toHaveURL(createPath);
  await expect(line).toBeVisible();

  discard = true;
  await back(page).click();
  await expect(page).toHaveURL(origin);
  const restoredSearch = page.getByRole('textbox', { name: 'Buscar ventas', exact: true })
    .or(page.getByRole('searchbox', { name: 'Buscar ventas', exact: true }));
  await expect(restoredSearch).toHaveValue('61201');
  expect(prompts).toEqual([unsaved, unsaved]);
});

test('Edit asks before leaving when only an unapplied invalid line quantity changed', async ({ page }) => {
  const customer = { id: 61207, tax_id: '61207', tax_id_name: 'Cliente de prueba' };
  await page.route('**/sales-orders/customer-debt?**', route =>
    route.fulfill({ json: { data: { outstanding_balance: '0.00' } } }),
  );
  await openEdit(page, { ...draft, customer_id: customer.id, customer });
  const pencil = page.getByRole('button', { name: `Editar ${variant.product.name}`, exact: true });
  const line = page.getByRole('listitem').filter({ has: pencil });
  const sheet = page.getByRole('dialog', { name: variant.product.name, exact: true });
  const quantity = sheet.getByLabel(/^Cantidad\b/);
  await pencil.click();
  await expect(quantity).toHaveValue('1');
  await quantity.fill('0');
  await sheet.getByRole('button', { name: 'Cerrar edición del producto', exact: true }).click();
  await expect(sheet).toBeHidden();
  await expect(line.getByText('Cant. 1', { exact: true })).toBeVisible();
  await expect(viewList(page)).toBeEnabled();

  const prompts: string[] = [];
  page.once('dialog', async dialog => {
    prompts.push(dialog.message());
    await dialog.dismiss();
  });
  await viewList(page).click();
  expect(prompts).toEqual([unsaved]);
  await expect(page).toHaveURL(editPath);
  await pencil.click();
  await expect(quantity).toHaveValue('0');
});

test('Create offers only the plain list fallback when the report store is no longer authorized', async ({ page }) => {
  const reportPeriod = 'browser-signed-report-fixture';
  const origin = `${listPath}?report_period=${reportPeriod}`;
  // Model the frontend view of server-resolved signed report filters; no token validation runs here.
  await hydrate(page, origin, 'SalesOrders/Index', {
    stores: [store], filters: { report_period: reportPeriod, store_id: store.id },
  }, 2);
  await mockCreateVisit(page, [{ id: 2, name: 'Otra tienda autorizada' }]);
  await page.goto(origin);
  await expect(page).toHaveURL(origin);
  await expect(page.getByRole('button', { name: `Quitar filtro Tienda: ${store.name}`, exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Agregar pedido de venta', exact: true }).click();
  await expect(page).toHaveURL(createPath);
  await expect(save(page)).toBeEnabled();
  await expect(back(page)).toHaveCount(0);
  await expect(viewList(page)).toBeEnabled();
  await viewList(page).click();
  await expect(page).toHaveURL(listPath);
});

for (const failure of ['transport failure', 'non-Inertia HTTP 500'] as const) {
  test(`failed Edit save unlocks navigation and preserves the draft after ${failure}`, async ({ page }) => {
    const updatePath = `${listPath}/${orderId}`;
    let release!: () => void;
    const held = new Promise<void>(resolve => { release = resolve; });
    await page.route(url => url.pathname === updatePath, async route => {
      if (route.request().method() !== 'PUT') return route.abort();
      await held;
      if (failure === 'transport failure') return route.abort('failed');
      return route.fulfill({ status: 500, contentType: 'text/html', body: '<p>Fallo de guardado simulado</p>' });
    });
    await openEdit(page);
    await walkIn(page).click();
    const selectedCustomer = page.getByText('Cliente ocasional', { exact: true });
    const notes = page.getByRole('textbox', { name: 'Notas', exact: true });
    const draftNotes = 'Notas de la venta sin guardar';
    await notes.fill(draftNotes);
    await expect(viewList(page)).toBeEnabled();

    const [request] = await Promise.all([
      page.waitForRequest(request => request.method() === 'PUT' && new URL(request.url()).pathname === updatePath),
      save(page).click(),
    ]);
    try {
      expect(request.postDataJSON()).toMatchObject({ is_walk_in: true, notes: draftNotes });
      await expect(viewList(page)).toBeDisabled();
      await expect(page.getByRole('button', { name: 'Guardando…', exact: true })).toBeDisabled();
    } finally {
      release();
    }
    const response = await request.response();
    if (failure === 'transport failure') {
      expect(response).toBeNull();
    } else {
      expect(response?.status()).toBe(500);
      // Dismiss Inertia's default error overlay if shown; restoring the form must not depend on it.
      const errorDialog = page.getByRole('dialog');
      await expect(errorDialog.or(save(page)).first()).toBeVisible();
      if (await errorDialog.isVisible()) {
        await page.keyboard.press('Escape');
        await expect(errorDialog).toBeHidden();
      }
    }

    await expect(viewList(page)).toBeEnabled();
    await expect(save(page)).toBeEnabled();
    await expect(page).toHaveURL(editPath);
    await expect(notes).toHaveValue(draftNotes);
    await expect(selectedCustomer).toBeVisible();
  });
}
