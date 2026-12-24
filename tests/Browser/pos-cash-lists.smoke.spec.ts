import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const store = { id: 1, name: 'Browser Store' };
const register = { id: 1, name: 'Browser Register', code: 'REG-61', is_default: true, store };
const session = { store, register, shift: { id: 1, status: 'open', opened_at: null, opening_balance: 1.123456 } };
const cashier = { id: 61011, name: 'Browser Cashier', roles: [], locale: 'es' };
const ownSession = {
  ...session,
  shift: {
    ...session.shift,
    user_id: cashier.id,
    exact: { opening_balance: '1.123456', closing_balance: null, expected_closing: null, difference: null },
  },
};
const decimalError = 'Ingresá un importe no negativo con hasta seis decimales.';

test('POS opening keeps six-decimal cash entry as a plain decimal string', async ({ page }) => {
  await login(page);
  await hydrate(page, '/pos', 'Pos/Index', {
    draft: null,
    auth: { user: { ...cashier, permissions: ['pos.access', 'shift.open'] } },
  }, 6);
  await page.route('**/pos/session', route => route.fulfill({ json: { store: null, register: null, shift: null } }));
  await page.route('**/pos/registers', route => route.fulfill({ json: { data: [register] } }));
  await page.route('**/pos/session/shift/open', route => route.fulfill({ status: 201, json: ownSession }));
  await page.goto('/pos');

  const dialog = page.getByRole('dialog', { name: 'Seleccionar Caja' });
  const balance = dialog.locator('input#opening-balance, #opening-balance input, [data-testid="opening-balance-input"] input');
  const submit = dialog.getByRole('button', { name: 'Abrir Turno', exact: true });
  await balance.fill('1,1234567');
  await submit.click();
  await expect(dialog.getByText(decimalError, { exact: true })).toBeVisible();
  await expect(balance).toHaveValue('1,1234567');

  await balance.fill('1,123456');
  const [request] = await Promise.all([
    page.waitForRequest(r => r.method() === 'POST' && new URL(r.url()).pathname.endsWith('/pos/session/shift/open')),
    submit.click(),
  ]);
  expect(request.postDataJSON()).toEqual({ register_id: register.id, opening_balance: '1.123456', opening_notes: null });
  await expect(dialog).toBeHidden();
});

test('POS movements keep six-decimal cash entry as a plain decimal string', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await login(page);
  await hydrate(page, '/pos', 'Pos/Index', {
    draft: null,
    auth: { user: { ...cashier, permissions: ['pos.access', 'cash_movement.create'] } },
  }, 6);
  await page.route('**/pos/session', route => route.fulfill({ json: ownSession }));
  await page.route('**/pos/session/shift/movements', route => route.fulfill({ status: 201, json: ownSession }));
  await page.goto('/pos');

  await page.getByRole('button', { name: 'Movimientos de caja', exact: true }).click();
  const dialog = page.getByRole('dialog', { name: 'Agregar Movimiento' });
  const amount = dialog.locator('input#pos-movement-amount, #pos-movement-amount input');
  const submit = dialog.getByRole('button', { name: 'Guardar', exact: true });
  await dialog.getByRole('textbox', { name: 'Motivo' }).fill('Synthetic top-up');
  await amount.fill('0,1012345');
  await submit.click();
  await expect(dialog.getByText(decimalError, { exact: true })).toBeVisible();
  await expect(amount).toHaveValue('0,1012345');

  await amount.fill('0,101234');
  const [request] = await Promise.all([
    page.waitForRequest(r => r.method() === 'POST' && new URL(r.url()).pathname.endsWith('/pos/session/shift/movements')),
    submit.click(),
  ]);
  expect(request.postDataJSON()).toEqual({ type: 'cash_in', amount: '0.101234', reason: 'Synthetic top-up' });
  await expect(dialog).toBeHidden();
});

for (const kind of ['opening', 'movement'] as const) {
  test(`POS ${kind} rejects excess precision without submitting or changing the typed amount`, async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await login(page);
    const opening = kind === 'opening';
    await hydrate(page, '/pos', 'Pos/Index', {
      draft: null,
      auth: { user: { ...cashier, permissions: ['pos.access', opening ? 'shift.open' : 'cash_movement.create'] } },
    }, 2);
    await page.route('**/pos/session', route => route.fulfill({
      json: opening ? { store: null, register: null, shift: null } : ownSession,
    }));
    if (opening) await page.route('**/pos/registers', route => route.fulfill({ json: { data: [register] } }));
    const endpoint = `/pos/session/shift/${opening ? 'open' : 'movements'}`;
    const submissions: string[] = [];
    await page.route(`**${endpoint}`, route => {
      submissions.push(route.request().method());
      return route.abort();
    });
    await page.goto('/pos');

    if (!opening) await page.getByRole('button', { name: 'Movimientos de caja', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: opening ? 'Seleccionar Caja' : 'Agregar Movimiento', exact: true });
    const amount = dialog.getByRole('textbox', { name: opening ? /^Saldo de Apertura/ : /^Monto/ });
    if (!opening) await dialog.getByRole('textbox', { name: 'Motivo', exact: true }).fill('Synthetic top-up');
    await amount.fill('20,125');
    await dialog.getByRole('button', { name: opening ? 'Abrir Turno' : 'Guardar', exact: true }).click();

    await expect(amount).toHaveAccessibleDescription(/(?:2|dos) decimales/i);
    await expect(amount).toHaveValue('20,125');
    await expect(dialog).toBeVisible();
    expect(submissions).toEqual([]);
  });
}

for (const [path, component] of [['/sales-orders', 'SalesOrders/Index'], ['/pos/sales', 'Pos/Sales/Index']]) {
  test(`${component} shows the exact historical total after precision changes`, async ({ page }) => {
    if (path === '/sales-orders') await page.setViewportSize({ width: 1440, height: 960 });
    await login(page);
    await page.route('**/pos/session', route => route.fulfill({ json: session }));
    await hydrate(page, path, component, {
      orders: {
        data: [{
          id: 61001, status: 'completed', payment_status: 'paid', created_at: '2025-01-01T12:00:00Z',
          store, total: 10.12, exact: { total: '10.125000', monetary_precision: 3 },
        }],
        meta: { current_page: 1, last_page: 1, per_page: 15, total: 1 },
      },
      filters: {}, stores: [store], canViewAll: true, currentShiftId: 1, currentShiftDraftCount: 0,
    }, 2);
    await page.goto(path);
    await expect(page.getByRole('cell', { name: 'USD 10.125', exact: true })).toBeVisible();
    if (path === '/sales-orders') {
      await page.setViewportSize({ width: 390, height: 844 });
      const record = page.getByRole('article', { name: 'Pedido 61001', exact: true });
      await expect(record.getByText(/^Total: USD 10\.125$/)).toBeVisible();
    }
  });
}
