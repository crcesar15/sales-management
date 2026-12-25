import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

for (const { precision, balance, first, remainder, quickFill } of [
  { precision: 2, balance: '10.12', first: '9.99', remainder: '0.13', quickFill: true },
  { precision: 2, balance: '10.12', first: '9.99', remainder: '0.13', quickFill: false },
  { precision: 6, balance: '10.123456', first: '9.990001', remainder: '0.133455', quickFill: true },
  { precision: 0, balance: '10', first: '9', remainder: '1', quickFill: false },
]) {
  test(`payment split at ${precision} decimals submits the exact ${quickFill ? 'quoted' : 'corrected excess'} remainder`, async ({ page }) => {
    await login(page);
    const orderPath = '/sales-orders/61001/edit';
    const paymentPath = '/sales-orders/61001/pay';
    const businessDate = '2025-01-01';
    const order = {
      id: 61001, status: 'validated', payment_status: 'pending', customer_id: null,
      total: Number(balance), sub_total: Number(balance), tax_amount: 0, discount: 0,
      outstanding_balance: Number(balance), exact: { total: balance, outstanding_balance: balance },
      items: [], payments: [], receipts: [], created_at: '2025-01-01T00:00:00Z',
    };
    await hydrate(page, orderPath, 'SalesOrders/Edit/Index', {
      order,
      saleActions: { edit: false, manage: true, collect: true },
      canReceivePayments: true,
      collection: { can_collect: true, effective_business_date: businessDate, monetary_precision: precision, business_timezone: 'America/La_Paz' },
      reassignable_receipt_ids: [], receipt_reassignment_targets: [],
    }, precision);

    await page.goto(orderPath);
    const initialPage = JSON.parse((await page.locator('script[data-page="app"]').textContent())!);
    const writes: Record<string, unknown>[] = [];
    await page.route(url => url.pathname === paymentPath, route => {
      const request = route.request();
      if (request.method() !== 'POST') return route.abort();
      writes.push(request.postDataJSON());
      if (writes.length !== 1) return route.abort();

      // Mimic the same-sale response to a confirmed partial receipt; no synthetic write reaches Laravel.
      return route.fulfill({
        headers: { 'content-type': 'application/json', 'x-inertia': 'true' },
        json: {
          ...initialPage,
          props: {
            ...initialPage.props,
            order: { ...order, payment_status: 'partially_paid', outstanding_balance: Number(remainder),
              exact: { ...order.exact, outstanding_balance: remainder } },
          },
        },
      });
    });

    const trigger = page.getByRole('button', { name: 'Registrar pago', exact: true });
    await trigger.click();
    const dialog = page.getByRole('dialog', { name: 'Registrar pago', exact: true });
    const amount = dialog.getByRole('textbox', { name: /^Importe a cobrar/ });
    const confirm = dialog.getByRole('button', { name: 'Confirmar cobro en efectivo', exact: true });
    const cash = (value: string) => ({
      operation_id: expect.stringMatching(/^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i),
      payment_method: 'cash', amount: value, tendered_amount: value, effective_business_date: businessDate,
    });

    await amount.fill(first);
    await expect(amount).toHaveValue(first);
    expect(writes).toEqual([]);
    await confirm.click();
    await expect(dialog).toBeHidden();
    expect(writes).toEqual([cash(first)]);

    await trigger.click();
    await expect(amount).toHaveValue(remainder);
    if (!quickFill) {
      await amount.fill('2');
      await confirm.click();
      await expect(amount).toHaveValue('2');
      await expect(amount).toHaveAttribute('aria-invalid', 'true');
      expect(writes).toEqual([cash(first)]);
      await amount.fill(remainder);
      await expect(amount).toHaveValue(remainder);
      await expect(amount).toHaveAttribute('aria-invalid', 'false');
    }
    expect(writes).toEqual([cash(first)]);
    await confirm.click();
    await expect.poll(() => writes).toEqual([cash(first), cash(remainder)]);
    expect(writes[1].operation_id).not.toBe(writes[0].operation_id);
  });
}
