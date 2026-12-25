import { expect, test, type Page } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const listPath = '/sales-orders';
const showComponent = 'SalesOrders/Show/Index';
const orderId = 61301;
const receiptId = 61302;
const showPath = `${listPath}/${orderId}`;
const store = { id: 1, name: 'Tienda de prueba' };
const listOrder = {
  id: orderId, store_id: store.id, store, status: 'fulfilled', payment_status: 'partially_paid',
  created_at: '2025-01-01T12:00:00Z', items_count: 0, total: 100,
};
const showProps = {
  order: {
    ...listOrder,
    items: [],
    exact: { total: '100.00', sub_total: '100.00', applied_amount: '40.00', outstanding_balance: '60.00' },
    payments: [{
      id: receiptId, payment_method: 'credit_card', amount: 40,
      exact: { amount: '40.00', received_amount: '40.00', settlement_rounding: '0.00', excess_amount: '0.00' },
    }],
  },
  canReceivePayments: false,
  canExceptionallyCancel: false,
  reassignable_receipt_ids: [],
  receipt_reassignment_targets: [],
};

const action = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true })
  .or(page.getByRole('link', { name, exact: true }));
const listAction = (page: Page) => action(page, 'Ver listado');

test.beforeEach(async ({ page }) => {
  await login(page);
  await page.setViewportSize({ width: 390, height: 844 });
});

test('direct Show has a compact sale heading and keeps the original receipt without mutation controls', async ({ page }) => {
  // Login visited an unrelated page first. Its browser history is not a Sales return context.
  // Keep the authenticated shell and its existing sales.view grant. Only the detail payload is synthetic.
  await hydrate(page, showPath, showComponent, showProps, 2);
  await page.goto(showPath);

  const saleTitle = new RegExp(`^(?:Pedido de venta|Orden de venta|Venta) #${orderId}$`, 'i');
  await expect(page.getByRole('heading', { name: saleTitle })).toBeVisible();
  const heading = page.getByRole('heading', { level: 1 });
  await Promise.all([
    expect.soft(heading).toHaveCount(1),
    expect.soft(heading).toHaveAccessibleName(saleTitle),
    expect.soft(heading).toHaveCSS('font-size', '20px'),
    expect.soft(action(page, /^(Atrás|Volver)$/)).toHaveCount(0),
    expect.soft(listAction(page)).toBeVisible(),
    expect.soft(page.getByText(/Tarjeta de crédito/i)).toBeVisible(),
    expect.soft(page.getByText(new RegExp(`Recibo (?:n\\.º\\s*|#)${receiptId}\\b`, 'i'))).toBeVisible(),
    expect.soft(action(page, /^(Pagos|Registrar pago|Cancelar borrador POS|Reasignar recibo.*)$/i)).toHaveCount(0),
    expect.soft(page.getByText(/^(Cobrado por|Tienda receptora|Turno receptor|Fecha de cobro|Fecha de registro)$/i)).toHaveCount(0),
  ]);

  await listAction(page).click();
  await expect(page).toHaveURL(listPath);
});

test('Show opened through the filtered list returns to its original search and applied status', async ({ page }) => {
  const search = String(orderId);
  const origin = `${listPath}?search=${search}&status=${listOrder.status}`;
  await hydrate(page, origin, 'SalesOrders/Index', {
    filters: { search, status: listOrder.status },
    stores: [store],
    orders: { data: [listOrder], meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 } },
  }, 2);

  // The default smoke database has no sales. Reuse a real authenticated Inertia
  // response for the synthetic Show record; don't inject permission or return state.
  const appOrigin = new URL(page.url()).origin;
  const isShow = (url: URL) => url.origin === appOrigin && url.pathname === showPath;
  await page.route(isShow, async route => {
    const request = route.request();
    expect(request.method()).toBe('GET');
    expect(request.headers()['x-inertia']).toBe('true');
    const response = await route.fetch({ url: new URL(origin, appOrigin).href, maxRedirects: 0 });
    expect(response.status()).toBe(200);
    const inertia = await response.json();
    await route.fulfill({ response, json: {
      ...inertia, component: showComponent, url: showPath, props: { ...inertia.props, ...showProps },
    } });
  });
  await page.goto(origin);
  const searchField = page.getByRole('textbox', { name: 'Buscar ventas', exact: true });
  const statusFilter = page.getByRole('button', { name: 'Quitar filtro Estado: Entregado', exact: true });
  const open = page.getByRole('button', { name: `Abrir pedido ${orderId}`, exact: true });
  await expect(searchField).toHaveValue(search);
  await expect(statusFilter).toBeVisible();

  const [visit] = await Promise.all([
    page.waitForResponse(response => isShow(new URL(response.url())) && response.request().headers()['x-inertia'] === 'true'),
    open.click(),
  ]);
  expect(visit.status()).toBe(200);
  await expect(page).toHaveURL(showPath);
  await expect(page.getByRole('heading', { name: new RegExp(`#${orderId}$`) })).toBeVisible();
  const back = action(page, 'Volver');
  await expect(back).toBeVisible();
  await expect(listAction(page)).toHaveCount(0);
  await back.click();

  await expect(page).toHaveURL(origin);
  await expect(searchField).toHaveValue(search);
  await expect(statusFilter).toBeVisible();
  await expect(open).toBeVisible();
});
