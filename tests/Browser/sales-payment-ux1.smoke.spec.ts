import { expect, test, type Page, type Request } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const saleId = 61501;
const receiptId = 61502;
const showPath = `/sales-orders/${saleId}`;
const paymentPath = `${showPath}/pay`;
const phone = { width: 390, height: 844 };
const wide = { width: 1180, height: 820 };
const referenceName = /^Referencia(?: del pago)?(?: \(opcional\))?$/i;

async function openCollection(page: Page) {
  await login(page);
  await page.setViewportSize(phone);
  await hydrate(page, showPath, 'SalesOrders/Show/Index', {
    order: {
      id: saleId, store_id: 1, store: { id: 1, name: 'Tienda de prueba' },
      status: 'fulfilled', payment_status: 'partially_paid', created_at: '2025-01-01T12:00:00Z',
      outstanding_balance: 5.12, // Current precision is two; retain the exact historical debt instead.
      exact: { total: '10.125', sub_total: '10.125', applied_amount: '5.00', outstanding_balance: '5.125' },
      items: [],
      payments: [{ id: receiptId, payment_method: 'credit_card', amount: 5, exact: { amount: '5.00' } }],
    },
    canReceivePayments: true,
    canExceptionallyCancel: false,
    collection: { can_collect: true, effective_business_date: '2025-01-01', monetary_precision: 2, business_timezone: 'America/La_Paz' },
    reassignable_receipt_ids: [],
    receipt_reassignment_targets: [],
  }, 2);

  // Never send even a regressed submission to the server.
  const writes: Request[] = [];
  await page.route(url => url.pathname === paymentPath, route => {
    const request = route.request();
    if (request.method() === 'POST') writes.push(request);
    return route.abort();
  });
  await page.goto(showPath);
  const trigger = page.getByRole('button', { name: 'Registrar pago', exact: true });
  const receipt = page.getByRole('listitem').filter({
    has: page.getByRole('button', { name: new RegExp(`^Ver datos del recibo (?:#|n\\.º\\s+)${receiptId}$`, 'i') }),
  });
  await expect(receipt.getByText(/^Tarjeta de crédito$/i)).toBeVisible();
  await trigger.press('Enter');
  const dialog = page.getByRole('dialog', { name: 'Registrar pago', exact: true });
  await expect(dialog).toBeVisible();

  return { dialog, receipt, trigger, writes };
}

test('Administration preserves cash and QR collection details and the sale context on reflow', async ({ page }) => {
  await login(page);
  await page.setViewportSize(phone);
  const businessDate = '2025-01-01';
  const order = {
    id: saleId, store_id: 1, store: { id: 1, name: 'Tienda de prueba' },
    status: 'fulfilled', payment_status: 'partially_paid', created_at: '2025-01-01T12:00:00Z',
    outstanding_balance: 5.12,
    exact: { total: '10.125', sub_total: '10.125', applied_amount: '5.00', outstanding_balance: '5.125' },
    items: [],
    payments: [{ id: receiptId, payment_method: 'credit_card', amount: 5, exact: { amount: '5.00' } }],
    receipts: [],
  };
  await hydrate(page, showPath, 'SalesOrders/Show/Index', {
    order,
    canReceivePayments: true,
    canExceptionallyCancel: false,
    collection: { can_collect: true, effective_business_date: businessDate, monetary_precision: 2, business_timezone: 'America/La_Paz' },
    reassignable_receipt_ids: [],
    receipt_reassignment_targets: [],
  }, 2);
  await page.goto(showPath);
  await expect(page.getByRole('list', { name: 'Pagos', exact: true }).getByText(/^Tarjeta de crédito$/i)).toBeVisible();

  const initialPage = JSON.parse((await page.locator('script[data-page="app"]').textContent())!);
  const writes: Record<string, unknown>[] = [];
  await page.route(url => url.pathname === paymentPath, route => {
    const request = route.request();
    if (request.method() !== 'POST') return route.abort();
    writes.push(request.postDataJSON());
    if (writes.length !== 1) return route.abort();

    // Advance the browser fixture only after the first explicit confirmation.
    return route.fulfill({
      headers: { 'content-type': 'application/json', 'x-inertia': 'true' },
      json: {
        ...initialPage,
        props: {
          ...initialPage.props,
          order: { ...order, outstanding_balance: 3.875,
            exact: { ...order.exact, applied_amount: '6.25', outstanding_balance: '3.875' } },
        },
      },
    });
  });

  const trigger = page.getByRole('button', { name: 'Registrar pago', exact: true });
  const dialog = page.getByRole('dialog', { name: 'Registrar pago', exact: true });
  const saleNumber = dialog.getByText(new RegExp(`(?:#\\s*|n\\.º\\s*)${saleId}\\b`, 'i'));
  const debt = /(?:Saldo pendiente(?: original)?|Deuda por entrega)/i;
  const expectContext = async (balance: RegExp) => {
    await expect.soft(saleNumber, 'sale number inside the collection dialog').toBeVisible();
    await expect.soft(dialog.getByText(debt).filter({ visible: true }), 'original debt context').not.toHaveCount(0);
    await expect.soft(dialog.getByText(balance, { exact: true }), 'exact balance before this receipt, not the rounded quote or the running remainder').toBeVisible();
  };
  const expectFit = async () => {
    await expect(dialog).toBeVisible();
    await expect.poll(() => dialog.evaluate(element => {
      const { left, right } = element.getBoundingClientRect();
      return left >= -1 && right <= window.innerWidth + 1 && element.scrollWidth <= element.clientWidth + 1;
    }), 'dialog fits without horizontal overflow').toBe(true);
  };
  const operationId = expect.stringMatching(/^[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$/i);
  const cash = {
    operation_id: operationId, payment_method: 'cash', amount: '1.25', tendered_amount: '1.25', effective_business_date: businessDate,
  };
  const qr = {
    operation_id: operationId, payment_method: 'qr', amount: '3.00', qr_confirmed: true, reference: 'QR-UX1', effective_business_date: businessDate,
  };

  await trigger.press('Enter');
  const cashAmount = dialog.getByRole('textbox', { name: /^Importe a cobrar/ });
  const cashTender = dialog.getByRole('textbox', { name: /^Efectivo entregado/ });
  const reference = dialog.getByRole('textbox', { name: referenceName });
  await cashAmount.fill('1.25');
  for (const viewport of [phone, wide, phone]) {
    await page.setViewportSize(viewport);
    await expect(cashAmount).toHaveValue('1.25');
    await expect(cashTender).toHaveValue('1.25');
    await expect(cashAmount).toBeFocused();
    await expect(dialog.getByRole('radio', { name: 'Efectivo', exact: true })).toBeChecked();
    await expect(reference).toHaveValue('');
    await expectContext(/^USD 5[.,]125$/i);
    await expectFit();
    expect(writes).toEqual([]);
  }
  await dialog.getByRole('button', { name: 'Confirmar cobro en efectivo', exact: true }).click();
  await expect(dialog).toBeHidden();
  expect(writes).toEqual([cash]);

  await trigger.press('Enter');
  const qrMethod = dialog.getByRole('radio', { name: 'QR', exact: true });
  await qrMethod.check();
  const qrAmount = dialog.getByRole('textbox', { name: /^Importe recibido por QR/ });
  await qrAmount.fill('3.00');
  await reference.fill('QR-UX1');
  for (const viewport of [phone, wide, phone]) {
    await page.setViewportSize(viewport);
    await expect(qrMethod).toBeChecked();
    await expect(qrAmount).toHaveValue('3.00');
    await expect(reference).toHaveValue('QR-UX1');
    await expect(reference).toBeFocused();
    await expectContext(/^USD 3[.,]875$/i);
    await expectFit();
    expect(writes).toEqual([cash]);
  }

  const qrConfirmation = dialog.getByRole('checkbox', { name: /Verifiqué que se recibió/i });
  const recordQr = dialog.getByRole('button', { name: 'Registrar cobro por QR', exact: true });
  await recordQr.click();
  await expect(qrConfirmation).toHaveAttribute('aria-invalid', 'true');
  expect(writes).toEqual([cash]);
  await qrConfirmation.check();
  expect(writes).toEqual([cash]);
  await recordQr.click();
  await expect.poll(() => writes).toEqual([cash, qr]);
  expect(writes[1].operation_id).not.toBe(writes[0].operation_id);
});

test('Administration explains invalid raw precision at the amount without posting or changing history', async ({ page }) => {
  const { dialog, receipt, trigger, writes } = await openCollection(page);
  const amount = dialog.getByRole('textbox', { name: /^Importe a cobrar/ });
  const precisionError = /Ingresá un importe positivo con hasta 2 decimales\./i;
  const explanation = dialog.getByText(precisionError);
  const reference = dialog.getByRole('textbox', { name: referenceName });
  await amount.fill('1.251'); // Below the collection balance; only precision is invalid.
  await dialog.getByRole('button', { name: 'Confirmar cobro en efectivo', exact: true }).click();
  await expect(amount).toHaveValue('1.251');
  await expect(amount).toHaveAttribute('aria-invalid', 'true');
  await Promise.all([
    expect.soft(amount, 'rejected submit returns focus to the invalid amount').toBeFocused(),
    expect.soft(explanation, 'show the approved precision guidance in the dialog').toBeVisible(),
    expect.soft(amount, 'explanation is associated with the amount field').toHaveAccessibleDescription(precisionError),
  ]);

  await reference.focus();
  await page.setViewportSize(wide);
  await expect(amount).toHaveValue('1.251');
  await Promise.all([
    expect.soft(explanation, 'explanation survives blur and wider reflow').toBeVisible(),
    expect.soft(amount).toHaveAccessibleDescription(precisionError),
  ]);
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(trigger).toBeFocused();
  await page.setViewportSize(phone);
  await expect(receipt.getByText(/^Tarjeta de crédito$/i)).toBeVisible();
  await expect(receipt.getByText('USD 5.00', { exact: true })).toBeVisible();
  expect(writes).toEqual([]);
});
