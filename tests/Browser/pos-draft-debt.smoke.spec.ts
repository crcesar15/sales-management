import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

test('Administration Edit warns about debt when the cashier selects a customer on their POS draft', async ({ page }) => {
  await login(page);
  const cashierId = 61041;
  const store = { id: 1, name: 'Browser Store' };
  const order = {
    id: 61042, origin: 'pos', status: 'draft', payment_status: 'pending',
    user_id: cashierId, cash_register_shift_id: 61043, store_id: store.id, store,
    customer_id: null, notes: null, discount_type: 'flat', discount_value: 0,
    total: 10, sub_total: 10, discount: 0, tax_amount: 0, outstanding_balance: 10,
    items: [{ id: 61044, product_variant_id: 61045, sale_unit_id: null, quantity: 1,
      unit_price: 10, line_discount: 0, conversion_factor: 1, line_total: 10 }],
    payments: [],
  };
  const path = `/sales-orders/${order.id}/edit`;
  const debtor = { id: 61046, tax_id: '61046', tax_id_name: 'Browser Debtor' };

  await hydrate(page, path, 'SalesOrders/Edit/Index', {
    auth: { user: {
      id: cashierId, full_name: 'Browser Cashier', roles: [], locale: 'es',
      permissions: ['pos.access', 'sales.view', 'sales.manage'],
    } },
    order,
    saleActions: { edit: true, manage: false, collect: false },
    canReceivePayments: false,
    reassignable_receipt_ids: [],
    receipt_reassignment_targets: [],
  }, 2);
  await page.route(url => url.pathname === '/api/v1/customers/find-by-tax-id', route => {
    expect(new URL(route.request().url()).searchParams.get('tax_id')).toBe(debtor.tax_id);
    return route.fulfill({ json: debtor });
  });
  await page.route(url => url.pathname === '/api/v1/sales-orders/customer-debt', route => {
    expect(route.request().method()).toBe('GET');
    const query: Record<string, string> = Object.create(null);
    new URL(route.request().url()).searchParams.forEach((value, key) => {
      query[key] = value;
    });
    expect(query).toEqual({
      channel: 'administration',
      customer_id: String(debtor.id),
      store_id: String(store.id),
      sales_order_id: String(order.id),
    });
    return route.fulfill({ json: { data: { outstanding_balance: '7.123457' } } });
  });
  await page.goto(path);

  const warning = page.getByRole('alert').filter({ hasText: 'Deuda del cliente' });
  const taxId = page.getByRole('textbox', { name: 'Identificación tributaria del cliente', exact: true });
  await expect(page.getByRole('heading', { name: `Editar Orden de Venta #${order.id}`, exact: true })).toBeVisible();
  await expect(taxId).toBeEditable();
  await expect(warning).toHaveCount(0);

  await taxId.fill(debtor.tax_id);
  await taxId.press('Enter');
  await expect(page.getByText(`${debtor.tax_id} — ${debtor.tax_id_name}`, { exact: true })).toBeVisible();
  await expect(warning).toBeVisible();
  await expect(warning).toHaveText('Deuda del cliente por ventas entregadas: USD 7.123457');
  await expect(warning.getByRole('link')).toHaveCount(0);
  await expect(warning.getByRole('button')).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Guardar', exact: true })).toBeEnabled();
  await expect(page.getByRole('button', { name: 'Validar', exact: true })).toHaveCount(0);
});
