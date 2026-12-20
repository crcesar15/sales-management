import { expect, test } from '@playwright/test';
import { login } from './helpers';

for (const { precision, balance, first, remainder, quickFill } of [
  { precision: 2, balance: 10.12, first: '9.99', remainder: 0.13, quickFill: true },
  { precision: 2, balance: 10.12, first: '9.99', remainder: 0.13, quickFill: false },
  { precision: 6, balance: 10.123456, first: '9.990001', remainder: 0.133455, quickFill: true },
  { precision: 0, balance: 10, first: '9', remainder: 1, quickFill: false },
]) {
  test(`payment split at ${precision} decimals submits the exact ${quickFill ? 'quick-fill' : 'manual cap'} remainder`, async ({ page }) => {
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
    await page.route(`**${paymentPath}`, route => route.abort());

    await page.goto(orderPath);
    await page.getByRole('button', { name: 'Pagos', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Pagos' });
    const amounts = dialog.getByRole('spinbutton');
    await amounts.first().click();
    await amounts.first().selectText();
    await page.keyboard.type(first);
    await page.keyboard.press('Tab');
    await expect(amounts.first()).toHaveAttribute('aria-valuenow', String(Number(first)));
    await dialog.getByRole('button', { name: 'Agregar Pago' }).click();
    if (quickFill) {
      // The current quick-fill buttons are icon-only; use the second row's icon.
      await dialog.locator('button:has(.fa-fill-drip)').nth(1).click();
    } else {
      await amounts.nth(1).click();
      await amounts.nth(1).selectText();
      await page.keyboard.type('2');
      await amounts.nth(1).press('Tab');
    }

    const [request] = await Promise.all([
      page.waitForRequest(request => new URL(request.url()).pathname === paymentPath && request.method() === 'POST'),
      dialog.getByRole('button', { name: 'Registrar pago' }).click(),
    ]);
    expect(request.postDataJSON()).toEqual({
      payments: [
        { payment_method: 'cash', amount: Number(first), reference: null },
        { payment_method: 'cash', amount: remainder, reference: null },
      ],
    });
  });
}
