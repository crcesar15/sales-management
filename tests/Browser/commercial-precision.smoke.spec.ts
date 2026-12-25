import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const product = { id: 61, name: 'Precision fixture' };
const variant = { id: 61002, identifier: 'PREC-61', price: 10.05, stock: 10, product };
const store = { id: 1, name: 'Browser Store' };
const orderId = 61001;

function draft(rate: string | null) {
  return {
    id: orderId,
    store_id: store.id,
    store,
    status: 'draft',
    payment_status: 'pending',
    customer_id: null,
    notes: null,
    discount_type: 'flat',
    discount_value: 0,
    total: 10.12,
    sub_total: 10.12,
    tax_amount: 0,
    discount: 0,
    outstanding_balance: 10.12,
    exact: { sub_total: '10.125000', discount: '0', discount_value: '0', tax_amount: '0', total: '10.125000', tax_rate_snapshot: rate, monetary_precision: 3 },
    items: [{
      id: 61003,
      product_variant_id: variant.id,
      product_variant: variant,
      sale_unit_id: null,
      quantity: 1,
      unit_price: 10.12,
      line_discount: 0,
      conversion_factor: 1,
      line_total: 10.12,
      exact: { unit_price: '10.125000', line_discount: '0', line_total: '10.125000' },
    }],
    payments: [],
  };
}

test('Sales create uses precision zero and the current tax while keeping the catalog unit price', async ({ page }) => {
  await login(page);
  const path = '/sales-orders/create';
  await hydrate(page, path, 'SalesOrders/Create/Index', { stores: [store] }, 0);
  await page.route('**/variants/search?**', route => route.fulfill({ json: { data: [variant] } }));
  await page.route('**/sales-orders', route => route.request().method() === 'POST' ? route.abort() : route.fallback());
  await page.goto(path);
  await page.getByRole('button', { name: 'Agregar productos' }).click();
  const picker = page.getByRole('dialog', { name: 'Agregar productos' });
  const search = picker.getByRole('textbox', { name: 'Buscar productos' });
  await search.fill('Precision');
  await search.press('Enter');
  await picker.getByRole('button', { name: 'Agregar Precision fixture' }).click();
  await expect(page.getByRole('region', { name: 'Venta actual' }).getByText('USD 10.05', { exact: true })).toBeVisible();
  await expect(page.getByText('USD 11', { exact: true })).toBeVisible();

  const [request] = await Promise.all([
    page.waitForRequest(r => new URL(r.url()).pathname === '/sales-orders' && r.method() === 'POST'),
    page.getByRole('button', { name: 'Guardar', exact: true }).click(),
  ]);
  expect(request.postDataJSON()).toEqual({ store_id: 1, items: [{ product_variant_id: variant.id, sale_unit_id: null, quantity: 1, unit_price: '10.05', line_discount: '0' }] });
});

test('Sales edit keeps historical amounts and permits metadata only when its rate is unknown', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 1000 });
  await login(page);
  const update = `/sales-orders/${orderId}`;
  const path = `${update}/edit`;
  await hydrate(page, path, 'SalesOrders/Edit/Index', { order: draft(null), saleActions: { edit: true, manage: true, collect: true } }, 2);
  const writes: unknown[] = [];
  await page.route(`**${update}`, route => {
    writes.push(route.request().postDataJSON());
    return route.abort();
  });
  await page.goto(path);
  const summary = page.locator('aside');
  await expect(summary.getByText('USD 10.125', { exact: true }).first()).toBeVisible();
  const notes = page.getByRole('textbox', { name: 'Notas' });
  const save = page.getByRole('button', { name: 'Guardar', exact: true });
  const quickQuantity = page.getByRole('spinbutton', { name: /Precision fixture/ });
  await notes.fill('Metadata only');
  await save.click();
  await expect(page.locator('small').filter({ hasText: 'Seleccione un cliente o marque la venta como cliente sin registro' })).toBeVisible();
  expect(writes).toEqual([]);
  await page.getByRole('button', { name: 'Vender a un cliente ocasional' }).click();
  await quickQuantity.press('ArrowUp');
  await expect(page.getByText('No se puede recalcular esta orden porque se desconoce su tasa de impuesto original.', { exact: true })).toBeVisible();
  await save.click();
  expect(writes).toEqual([]);

  await quickQuantity.press('ArrowDown');
  await expect(summary.getByText('USD 10.125', { exact: true }).first()).toBeVisible();
  const [request] = await Promise.all([
    page.waitForRequest(r => new URL(r.url()).pathname === update && r.method() === 'PUT'),
    save.click(),
  ]);
  expect(request.postDataJSON()).toMatchObject({ customer_id: null, is_walk_in: true, notes: 'Metadata only', items: [{ quantity: 1, unit_price: '10.125000', line_discount: '0' }] });
});

test('Sales keeps a fixed discount selected and refreshes its percentage after quantity changes', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 1000 });
  await login(page);
  const path = `/sales-orders/${orderId}/edit`;
  await hydrate(page, path, 'SalesOrders/Edit/Index', { order: draft('0'), saleActions: { edit: true, manage: true, collect: true } }, 3);
  await page.goto(path);
  const summary = page.locator('aside');
  await summary.getByRole('button', { name: 'USD', exact: true }).click();
  await expect.soft(summary.getByRole('button', { name: 'USD', exact: true })).toHaveAttribute('aria-pressed', 'true');
  await summary.getByRole('button', { name: '%', exact: true }).click();
  const percent = summary.getByRole('textbox', { name: 'Descuento (%)' });
  await percent.selectText();
  await percent.press('2');
  await expect(percent).toHaveValue('2');
  await percent.press('0');
  await expect(percent).toHaveValue('20');
  await expect(summary.getByText('(USD 2.025)', { exact: true })).toBeVisible();
  await page.getByRole('spinbutton', { name: /Precision fixture/ }).press('ArrowUp');
  await expect(percent).toHaveValue('10');
  await expect(summary.getByText('(USD 2.025)', { exact: true })).toBeVisible();
});

test('POS draft recalculates with a saved zero rate and sends a six-place price without rounding it', async ({ page }) => {
  await login(page);
  const update = `/pos/sales/${orderId}`;
  await hydrate(page, `${update}/edit`, 'Pos/Index', { draft: draft('0') }, 2);
  await page.route('**/pos/session', route => route.fulfill({ json: {
    store,
    register: { id: 1, name: 'Browser Register' },
    shift: { id: 1, status: 'open', opened_at: null, opening_balance: 0 },
  } }));
  await page.route(`**${update}`, route => route.abort());
  await page.goto(`${update}/edit`);
  const summary = page.getByRole('region', { name: 'Resumen de venta' });
  await expect(summary.getByText('USD 10.125', { exact: true }).first()).toBeVisible();
  await page.getByRole('button', { name: 'Editar producto: Precision fixture' }).click();
  const editor = page.getByRole('dialog', { name: 'Editar producto' });
  await editor.getByRole('textbox', { name: 'Precio Unitario' }).fill('10.125001');
  await editor.locator('#pos-line-discount').fill('1.234');
  await editor.getByRole('button', { name: 'Aplicar' }).click();
  await expect(editor.getByText('El descuento fijo debe ajustarse a la precisión monetaria vigente (2 decimales).', { exact: true })).toBeVisible();
  await editor.locator('#pos-line-discount').fill('0');
  await editor.getByRole('button', { name: 'Aplicar' }).click();
  await expect(editor).toBeHidden();
  await expect(summary.getByText('USD 10.13', { exact: true }).first()).toBeVisible();
  await page.getByRole('button', { name: 'Acciones de venta' }).click();
  const [request] = await Promise.all([
    page.waitForRequest(r => new URL(r.url()).pathname === update && r.method() === 'PUT'),
    page.getByRole('menuitem', { name: 'Guardar como borrador' }).click(),
  ]);
  expect(request.postDataJSON()).toMatchObject({ intent: 'save', discount_value: '0', items: [{ unit_price: '10.125001', line_discount: '0' }] });
});
