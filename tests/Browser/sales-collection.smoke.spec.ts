import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const saleActions = { edit: false, manage: true, collect: true };
const noReassignment = { reassignable_receipt_ids: [], receipt_reassignment_targets: [] };
const businessDate = '2025-01-01';
const collection = { can_collect: true, effective_business_date: businessDate, monetary_precision: 2, business_timezone: 'America/La_Paz' };
const collectionName = 'Registrar pago';
const confirmCash = 'Confirmar cobro en efectivo';

const partiallyPaidOrder = {
  id: 61001, status: 'validated', customer_id: null, payment_status: 'partially_paid',
  total: 10.12, sub_total: 10.12, discount: 0, tax_amount: 0, outstanding_balance: 5.12,
  exact: { total: '10.125', sub_total: '10.125', outstanding_balance: '5.125', discount: '0', tax_amount: '0' },
  items: [{ id: 1, quantity: 1, unit_price: 10.12, line_total: 10.12, line_discount: 0,
    exact: { unit_price: '10.125', line_total: '10.125', line_discount: '0' } }], payments: [{ id: 1, payment_method: 'transfer', amount: 5, exact: { amount: '5.00', received_amount: '5.00', settlement_rounding: '0.00', excess_amount: '0.00' } }],
  created_at: '2025-01-01T00:00:00Z',
};

test('Sales quotes the exact historical balance and keeps applied payments distinct from receipts', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 1000 });
  await login(page);
  const path = '/sales-orders/61001/edit';
  const paymentPath = '/sales-orders/61001/pay';
  await hydrate(page, path, 'SalesOrders/Edit/Index', { order: partiallyPaidOrder, saleActions, canReceivePayments: true, collection, ...noReassignment }, 2);
  const writes: unknown[] = [];
  await page.route(url => url.pathname === paymentPath, route => {
    if (route.request().method() === 'POST') writes.push(route.request().postDataJSON());
    return route.abort();
  });
  await page.goto(path);
  await expect(page.locator('aside').getByText('USD 10.125', { exact: true })).toHaveCount(2);
  await expect(page.getByText('USD 10.125', { exact: true }).filter({ visible: true })).toHaveCount(4);
  await expect(page.getByText('USD 5.125', { exact: true })).toBeVisible();
  await expect(page.getByRole('cell', { name: /Transferencia/ })).toBeVisible();
  await page.getByRole('button', { name: collectionName, exact: true }).click();
  const dialog = page.getByRole('dialog', { name: collectionName, exact: true });
  const methods = dialog.getByRole('group', { name: /Método de pago/i });
  await expect(methods.getByRole('radio')).toHaveCount(2);
  await expect(methods.getByRole('radio', { name: 'QR', exact: true })).toBeVisible();
  await expect(methods.getByRole('radio', { name: 'Efectivo', exact: true })).toBeChecked();
  const amount = dialog.getByRole('textbox', { name: /^Importe a cobrar/ });
  await expect(amount).toHaveValue('5.13');
  await amount.fill('5.126');
  const confirm = dialog.getByRole('button', { name: confirmCash, exact: true });
  await confirm.click();
  await expect(amount).toHaveValue('5.126');
  await expect(amount).toHaveAttribute('aria-invalid', 'true');
  expect(writes).toEqual([]);
  await amount.fill('2.00');
  await expect(dialog.getByText(/Redondeo de cobro/)).toHaveCount(0);
  await expect(dialog.getByText('USD 3.125', { exact: true })).toBeVisible();
  await amount.fill('5.13');
  await expect(dialog.getByText(/USD 0\.005/)).toBeVisible();
  expect(writes).toEqual([]);
  await confirm.click();
  await expect.poll(() => writes).toEqual([{
    operation_id: expect.stringMatching(/^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i),
    payment_method: 'cash', amount: '5.13', tendered_amount: '5.13', effective_business_date: businessDate,
  }]);
});

test('Sales rejects QR above the rounded maximum and accepts a partial QR', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await login(page);
  const path = '/sales-orders/61001/edit';
  await hydrate(page, path, 'SalesOrders/Edit/Index', { order: partiallyPaidOrder, saleActions, canReceivePayments: true, collection, ...noReassignment }, 2);
  const writes: unknown[] = [];
  await page.route('**/sales-orders/61001/pay', route => {
    writes.push(route.request().postDataJSON());
    return route.abort();
  });
  await page.goto(path);
  await page.getByRole('button', { name: collectionName, exact: true }).click();
  const dialog = page.getByRole('dialog', { name: collectionName, exact: true });
  await dialog.getByRole('radio', { name: 'QR', exact: true }).check();
  const amount = dialog.getByRole('textbox', { name: /(?:monto|importe).*QR|QR.*recibido/i });
  const confirmed = dialog.getByRole('checkbox', { name: /QR/ });
  const submit = dialog.getByRole('button', { name: 'Registrar cobro por QR', exact: true });

  await amount.fill('5.14');
  await confirmed.check();
  await submit.click();
  await expect(amount).toHaveAttribute('aria-invalid', 'true');
  await expect(amount).toHaveAccessibleDescription(/no puede superar el importe a cobrar/i);
  await expect(amount).toHaveValue('5.14');
  expect(writes).toEqual([]);

  await amount.fill('2.00');
  await confirmed.check();
  await submit.click();
  await expect.poll(() => writes).toEqual([expect.objectContaining({ amount: '2.00', payment_method: 'qr', qr_confirmed: true })]);
});

test('Sales explains an overflowing receipt and allows an exact partial amount', async ({ page }) => {
  await login(page);
  const path = '/sales-orders/61001/edit';
  const paymentPath = '/sales-orders/61001/pay';
  const order = {
    id: 61001, status: 'validated', customer_id: null, payment_status: 'pending',
    total: 10.12, sub_total: 10.12, discount: 0, tax_amount: 0, outstanding_balance: 5.12,
    exact: { total: '9999999999.999999', sub_total: '9999999999.999999', outstanding_balance: '9999999999.999999', discount: '0', tax_amount: '0' },
    items: [{ id: 1, quantity: 1, unit_price: 10.12, line_total: 10.12, line_discount: 0,
      exact: { unit_price: '9999999999.999999', line_total: '9999999999.999999', line_discount: '0' } }], payments: [],
    created_at: '2025-01-01T00:00:00Z',
  };
  await hydrate(page, path, 'SalesOrders/Edit/Index', { order, saleActions, canReceivePayments: true, collection }, 2);
  await page.route(`**${paymentPath}`, route => route.abort());
  await page.goto(path);
  await page.getByRole('button', { name: collectionName, exact: true }).click();
  const dialog = page.getByRole('dialog', { name: collectionName, exact: true });
  const warning = dialog.getByText('El importe supera el máximo por pago. Divida el cobro.', { exact: true });
  await expect(warning).toBeVisible();
  const amount = dialog.getByRole('textbox', { name: /^Importe a cobrar/ });
  await expect(amount).toHaveAttribute('aria-invalid', 'true');
  await amount.fill('1');
  await expect(warning).toHaveCount(0);
  await expect(amount).toHaveAttribute('aria-invalid', 'false');
  await expect(dialog.getByText('USD 9999999998.999999', { exact: true })).toBeVisible();
});

test('Sales preserves payment history but hides collection without a receiving shift', async ({ page }) => {
  await page.setViewportSize({ width: 1920, height: 1000 });
  await login(page);
  const path = '/sales-orders/61001/edit';
  await hydrate(page, path, 'SalesOrders/Edit/Index', {
    order: partiallyPaidOrder, saleActions, canReceivePayments: false,
    collection: { ...collection, can_collect: false, effective_business_date: null }, ...noReassignment,
  }, 2);
  await page.goto(path);

  await expect(page.getByRole('cell', { name: /Transferencia/ })).toBeVisible();
  await expect(page.getByRole('button', { name: collectionName, exact: true })).toHaveCount(0);

  await page.setViewportSize({ width: 390, height: 844 });
  const compactReceipt = page.getByRole('list', { name: 'Pagos', exact: true }).getByRole('listitem');
  await expect(compactReceipt.getByText('Transferencia', { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: collectionName, exact: true })).toHaveCount(0);
});
