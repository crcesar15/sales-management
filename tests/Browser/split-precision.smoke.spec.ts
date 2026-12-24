import { expect, test } from '@playwright/test';
import { login } from './helpers';

for (const { precision, balance, first, remainder, quickFill } of [
  { precision: 2, balance: 10.12, first: '9.99', remainder: 0.13, quickFill: true },
  { precision: 2, balance: 10.12, first: '9.99', remainder: 0.13, quickFill: false },
  { precision: 6, balance: 10.123456, first: '9.990001', remainder: 0.133455, quickFill: true },
  { precision: 0, balance: 10, first: '9', remainder: 1, quickFill: false },
]) {
  test(`payment split at ${precision} decimals submits the exact ${quickFill ? 'quick-fill' : 'corrected excess'} remainder`, async ({ page }) => {
    await login(page);
    const orderPath = '/sales-orders/61001/edit';
    const paymentPath = '/sales-orders/61001/pay';
    await page.route(`**${orderPath}`, async route => {
      // Hydrate the real Edit page using the isolated app's layout and a browser-only validated order.
      const response = await route.fetch({ url: new URL('/sales-orders', route.request().url()).href, maxRedirects: 0 });
      expect(response.status()).toBe(200);
      const script = /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/;
      const html = await response.text();
      expect(html).toMatch(script);
      const body = html.replace(script, (_, open, json, close) => {
        const data = JSON.parse(json);
        data.component = 'SalesOrders/Edit/Index';
        data.url = orderPath;
        data.props.saleActions = { edit: false, manage: true, collect: true };
        data.props.canReceivePayments = true;
        const settings = data.props.auth.settings;
        data.props.auth.settings = {
          ...settings,
          finance: { ...settings?.finance, decimal_precision: String(precision), currency: 'USD' },
        };
        data.props.order = {
          id: 61001,
          status: 'validated',
          payment_status: 'pending',
          customer_id: null,
          total: balance,
          sub_total: balance,
          tax_amount: 0,
          discount: 0,
          outstanding_balance: balance,
          exact: { outstanding_balance: String(balance) },
          items: [],
          payments: [],
          created_at: '2025-01-01T00:00:00Z',
        };
        return open + JSON.stringify(data).replace(/</g, '\\u003c') + close;
      });
      await route.fulfill({ response, body });
    });
    const writes: unknown[] = [];
    await page.route(`**${paymentPath}`, route => {
      writes.push(route.request().postDataJSON());
      return route.abort();
    });

    await page.goto(orderPath);
    await page.getByRole('button', { name: 'Pagos', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Pagos' });
    const amounts = dialog.getByRole('textbox', { name: 'Monto', exact: true });
    await amounts.first().fill(first);
    await expect(amounts.first()).toHaveValue(first);
    await dialog.getByRole('button', { name: 'Agregar Pago' }).click();
    if (!quickFill) {
      await amounts.nth(1).fill('2');
      await dialog.getByRole('button', { name: 'Registrar pago' }).click();
      await expect(amounts.nth(1)).toHaveValue('2');
      await expect(amounts.nth(1)).toHaveAttribute('aria-invalid', 'true');
      expect(writes).toEqual([]);
    }
    await dialog.getByRole('button', { name: 'Aplicar restante' }).last().click();
    await expect(amounts.nth(1)).toHaveValue(String(remainder));

    const [request] = await Promise.all([
      page.waitForRequest(request => new URL(request.url()).pathname === paymentPath && request.method() === 'POST'),
      dialog.getByRole('button', { name: 'Registrar pago' }).click(),
    ]);
    expect(request.postDataJSON()).toEqual({
      payments: [
        { payment_method: 'cash', amount: first, reference: null },
        { payment_method: 'cash', amount: String(remainder), reference: null },
      ],
    });
  });
}
