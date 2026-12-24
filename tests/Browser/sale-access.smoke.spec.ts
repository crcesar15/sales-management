import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const peerDraft = {
  id: 61021,
  status: 'draft',
  payment_status: 'pending',
  user_id: 61012,
  user: { id: 61012, full_name: 'Browser Peer Cashier' },
  cash_register_shift_id: 61022,
  exact: { total: '10.00', outstanding_balance: '10.00', applied_amount: '0.00' },
  items: [],
  payments: [],
  created_at: '2026-01-15T12:00:00Z',
};

for (const canExceptionallyCancel of [false, true]) {
  test(`Sales Show exceptional POS draft cancellation: ${canExceptionallyCancel ? 'authorized' : 'consultation only'}`, async ({ page }) => {
    await login(page);
    const path = `/sales-orders/${peerDraft.id}`;
    const cancelPath = `${path}/exceptional-cancel`;
    const permissions = ['sales.view', 'sales.view_all', 'shift.view', 'shift.view_all'];
    if (canExceptionallyCancel) permissions.push('shift.manage');
    await hydrate(page, path, 'SalesOrders/Show/Index', {
      auth: { user: { id: 61011, name: 'Browser Manager', roles: [], permissions, locale: 'es' } },
      order: peerDraft,
      canReceivePayments: false,
      canExceptionallyCancel,
      reassignable_receipt_ids: [],
      receipt_reassignment_targets: [],
    }, 2);
    await page.route(`**${cancelPath}`, route => route.abort());
    await page.goto(path);
    await expect(page.getByRole('heading', { name: `Orden de Venta #${peerDraft.id}`, exact: true })).toBeVisible();
    await expect(page.getByText('Browser Peer Cashier', { exact: true })).toBeVisible();

    const action = page.getByRole('button', { name: 'Cancelar borrador POS', exact: true });
    if (!canExceptionallyCancel) {
      await expect(action).toHaveCount(0);
      return;
    }

    await expect(action).toBeVisible();
    await action.click();
    const dialog = page.getByRole('dialog', { name: 'Cancelar borrador POS', exact: true });
    const confirm = dialog.getByRole('button', { name: 'Cancelar Orden', exact: true });
    const reason = dialog.getByRole('textbox', { name: 'Razón de Cancelación', exact: true });
    await reason.fill('El cajero no está disponible para resolver el borrador.');
    await expect(confirm).toBeDisabled();
    const status = dialog.getByRole('combobox', { name: 'Estado del cajero', exact: true });
    await status.click();
    await expect(page.getByRole('option', { name: 'Bloqueado', exact: true })).toBeVisible();
    await page.getByRole('option', { name: 'Ausente', exact: true }).click();
    await expect(confirm).toBeEnabled();
    await reason.fill(' ');
    await expect(confirm).toBeDisabled();
    await reason.fill('El cajero no está disponible para resolver el borrador.');

    const [request] = await Promise.all([
      page.waitForRequest(r => new URL(r.url()).pathname === cancelPath && r.method() === 'PATCH'),
      confirm.click(),
    ]);
    expect(request.postDataJSON()).toEqual({
      cashier_status: 'ausente', reason: 'El cajero no está disponible para resolver el borrador.',
    });
  });
}

test('POS warns about aggregate debt for the selected customer and clears it when switching customers', async ({ page }) => {
  await login(page);
  const store = { id: 1, name: 'Browser Store' };
  const debtor = { id: 61031, tax_id: '61031', tax_id_name: 'Browser Debtor' };
  const noDebt = { id: 61032, tax_id: '61032', tax_id_name: 'Browser Customer' };
  const debtPath = '/api/v1/sales-orders/customer-debt';
  await hydrate(page, '/pos', 'Pos/Index', { draft: null }, 2);
  await page.route('**/pos/session', route => route.fulfill({ json: {
    store,
    register: { id: 1, name: 'Browser Register' },
    shift: { id: 1, status: 'open', opened_at: null, opening_balance: 0 },
  } }));
  await page.route('**/customers/find-by-tax-id?**', route => {
    const taxId = new URL(route.request().url()).searchParams.get('tax_id');
    const customer = [debtor, noDebt].find(candidate => candidate.tax_id === taxId);
    return customer ? route.fulfill({ json: customer }) : route.abort();
  });
  await page.route(url => url.pathname === debtPath, route => {
    const query = new URL(route.request().url()).searchParams;
    const id = query.get('customer_id');
    expect(route.request().method()).toBe('GET');
    expect(query.get('channel')).toBe('pos');
    expect(query.has('store_id')).toBe(false);
    expect([String(debtor.id), String(noDebt.id)]).toContain(id);
    return route.fulfill({ json: { data: { outstanding_balance: id === String(debtor.id) ? '37.125' : '0.00' } } });
  });
  await page.goto('/pos');

  const warning = page.getByRole('alert').filter({ hasText: /deuda/i });
  const taxId = page.getByRole('textbox', { name: 'Identificación tributaria del cliente', exact: true });
  await expect(taxId).toBeVisible();
  await expect(warning).toHaveCount(0);
  await taxId.fill(debtor.tax_id);
  await taxId.press('Enter');
  await expect(page.getByText('61031 — Browser Debtor', { exact: true })).toBeVisible();
  await expect(warning).toContainText('USD 37.125');
  await expect(warning.getByRole('link')).toHaveCount(0);
  await expect(warning.getByRole('button')).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Acciones de venta', exact: true })).toBeEnabled();

  await page.getByRole('button', { name: 'Quitar cliente', exact: true }).click();
  await expect(taxId).toBeVisible();
  await expect(warning).toHaveCount(0);
  await taxId.fill(noDebt.tax_id);
  await Promise.all([
    page.waitForResponse(response => {
      const url = new URL(response.url());
      return response.ok() && url.pathname === debtPath && url.searchParams.get('customer_id') === String(noDebt.id);
    }),
    taxId.press('Enter'),
  ]);
  await expect(page.getByText('61032 — Browser Customer', { exact: true })).toBeVisible();
  await expect(warning).toHaveCount(0);
});
