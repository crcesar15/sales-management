import { expect, test, type Locator, type Request } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const saleId = 61601;
const salePath = `/sales-orders/${saleId}`;
const editPath = `${salePath}/edit`;
const fulfillPath = `${salePath}/fulfill`;
const previewPath = `/api/v1${salePath}/handover-preview`;
const product = 'Café molido de altura de cosecha seleccionada y tostado artesanal para preparación tradicional';
const store = { id: 1, name: 'Centro de prueba' };
const itemId = 61603;
const variant = { id: 61604, identifier: 'UX1-CAFÉ', product: { id: 61605, name: product, measurement_unit: { name: 'bolsas' } } };
const saleUnit = { id: 61606, name: 'caja', conversion_factor: 6 };
const order = {
  id: saleId, origin: 'administration', status: 'validated', payment_status: 'pending',
  store_id: store.id, store, customer_id: 61602, customer: { id: 61602, display_name: 'Despensa de prueba' },
  created_at: '2025-01-01T12:00:00Z', discount_type: 'flat', discount_value: 0,
  sub_total: 24, tax_amount: 0, total: 24, outstanding_balance: 24,
  exact: { sub_total: '24', discount: '0', discount_value: '0', tax_amount: '0', total: '24', applied_amount: '0', outstanding_balance: '24' },
  items: [{
    id: itemId, product_variant_id: variant.id, product_variant: variant, sale_unit_id: saleUnit.id, sale_unit: saleUnit,
    quantity: 2, conversion_factor: 6, unit_price: 12, line_total: 24, stock_allocations: [],
  }],
  payments: [], receipt_corrections: [],
};
const original = {
  sales_order_item_id: itemId, product, variant: variant.identifier, brand: null, base_unit: 'bolsas', quantity: 12,
  batch_id: 61607, batch_identifier: 'CAF-UX1-A', location_code: 'PASILLO-A-ESTANTE-07', expiry_date: '2027-04-23',
};
const revised = { ...original, batch_id: 61608, batch_identifier: 'CAF-UX1-B', expiry_date: '2027-05-24' };
const previews = [
  { token: 'synthetic-handover-original', allocations: [original] },
  { token: 'synthetic-handover-revised', allocations: [revised] },
];

// An ellipsized name is still visible to a locator. Measure the text fragments
// against the dialog and clipping ancestors without forbidding vertical scroll.
async function unclippedText(locator: Locator) {
  return locator.evaluate(element => {
    const range = document.createRange();
    range.selectNodeContents(element);
    const lines = Array.from(range.getClientRects());
    const dialog = element.closest('[role="dialog"]');
    if (!dialog || lines.length === 0) return false;
    for (let node: Element | null = element; node; node = node.parentElement) {
      const box = node.getBoundingClientRect();
      const { overflowX, overflowY } = getComputedStyle(node);
      if ((node === dialog || overflowX !== 'visible') && lines.some(line => line.left < box.left - 1 || line.right > box.right + 1)) return false;
      if (['hidden', 'clip'].includes(overflowY) && lines.some(line => line.top < box.top - 1 || line.bottom > box.bottom + 1)) return false;
      if (node === dialog) break;
    }
    return lines.every(line => line.left >= -1 && line.right <= window.innerWidth + 1);
  });
}

test('compact Administration Edit handover explains the preview and requires review of regenerated lots', async ({ page }) => {
  await login(page);
  await page.setViewportSize({ width: 390, height: 844 });
  await hydrate(page, editPath, 'SalesOrders/Edit/Index', {
    order, saleActions: { edit: false, manage: true, collect: true }, canReceivePayments: false,
    reassignable_receipt_ids: [], receipt_reassignment_targets: [],
  }, 2);

  let previewReads = 0;
  await page.route(url => url.pathname === previewPath, route => {
    if (route.request().method() !== 'GET') return route.abort();
    const data = previews[previewReads++];
    return data ? route.fulfill({ json: { data } }) : route.abort();
  });

  const writes: Request[] = [];
  const pageState: { editPage?: { props: Record<string, unknown> } } = {};
  // Register last so an unexpected write cannot reach the shell or go to Laravel.
  await page.route('**/*', route => {
    const request = route.request();
    const method = request.method();
    const path = new URL(request.url()).pathname;
    if (method === 'GET' || method === 'HEAD') return path === fulfillPath ? route.abort() : route.fallback();
    writes.push(request);
    const { editPage } = pageState;
    if (!editPage || method !== 'PATCH' || path !== fulfillPath || request.headers()['x-inertia'] !== 'true') return route.abort();
    // Model the final Inertia page after Laravel redirects back withErrors(), not an API 422.
    return route.fulfill({ headers: { 'x-inertia': 'true' }, json: {
      ...editPage, props: { ...editPage.props, errors: { fulfillment: 'The handover list is no longer available. Generate a new list.' } },
    } });
  });

  await page.goto(editPath);
  pageState.editPage = JSON.parse((await page.locator('script[data-page="app"][type="application/json"]').textContent()) ?? '');
  await page.getByRole('button', { name: 'Entrega de productos', exact: true }).click();
  const dialog = page.getByRole('dialog', { name: /^Entrega de productos(?:\s|$)/i });
  await expect(dialog).toBeVisible();
  const confirm = dialog.getByRole('button', { name: 'Confirmar entrega', exact: true });
  await expect(confirm).toBeEnabled();
  expect(previewReads).toBe(1);
  expect(writes).toEqual([]);

  await Promise.all([
    expect.soft(dialog.getByText(new RegExp(`#\\s*${saleId}\\b`)), 'record number inside handover').toBeVisible(),
    expect.soft(dialog.getByText(/La vista previa no reserva stock\./i), 'approved non-reservation note').toBeVisible(),
    ...[product, original.location_code, original.batch_identifier, '12 bolsas', original.expiry_date].map(async value => {
      const fact = dialog.getByText(value, { exact: true }).filter({ visible: true });
      await expect(fact).toBeVisible();
      await expect.soft.poll(() => unclippedText(fact), `compact text fits: ${value}`).toBe(true);
    }),
  ]);

  const patch = (token: string) => ({ method: 'PATCH', path: fulfillPath, inertia: 'true', body: { handover_token: token } });
  const capturedWrites = () => writes.map(request => ({
    method: request.method(), path: new URL(request.url()).pathname,
    inertia: request.headers()['x-inertia'], body: request.postDataJSON(),
  }));
  expect(writes).toEqual([]);
  await confirm.click();
  const regenerate = dialog.getByRole('button', { name: 'Regenerar lista de entrega', exact: true });
  await expect(regenerate).toBeEnabled();
  await expect(confirm).toHaveCount(0);
  await expect(dialog.getByText(product, { exact: true })).toHaveCount(0);
  await expect(dialog.getByText(original.batch_identifier, { exact: true })).toHaveCount(0);
  expect(capturedWrites()).toEqual([patch(previews[0].token)]);
  expect(previewReads).toBe(1);

  const recovery = /No se entregó ni se descontó ningún producto\./;
  await regenerate.focus();
  await Promise.all([
    expect.soft(dialog.getByText(recovery), 'rejection explains the unchanged delivery and stock in the dialog').toBeVisible(),
    expect.soft.poll(() => dialog.ariaSnapshot(), 'rejection explanation is available to assistive technology').toMatch(recovery),
  ]);
  await regenerate.click();
  await expect(dialog.getByText(revised.batch_identifier, { exact: true }).filter({ visible: true })).toBeVisible();
  await expect(dialog.getByText(revised.expiry_date, { exact: true }).filter({ visible: true })).toBeVisible();
  await expect(dialog.getByText(original.batch_identifier, { exact: true })).toHaveCount(0);
  await expect(confirm).toBeEnabled();
  expect(previewReads).toBe(2);
  expect(capturedWrites()).toEqual([patch(previews[0].token)]);

  await confirm.click();
  await expect(regenerate).toBeEnabled();
  expect(capturedWrites()).toEqual([patch(previews[0].token), patch(previews[1].token)]);
});
