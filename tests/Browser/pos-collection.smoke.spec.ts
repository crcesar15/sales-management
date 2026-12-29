import { expect, test, type Page } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const orderId = 61001;
const path = `/pos/sales/${orderId}/payment`;
const complete = `/pos/sales/${orderId}/complete`;
const token = '00000000-0000-4000-8000-000000000061';

async function openCheckout(page: Page, total: string, balance: string, precision: number, canPayInCash = true) {
  await login(page);
  await hydrate(page, path, 'Pos/Payment/Index', { order: {
    id: orderId, customer: null, items: [],
    total: 10.12, sub_total: 10.12, discount: 0, tax_amount: 0, outstanding_balance: 10.12,
    exact: { total, sub_total: total, discount: '0', tax_amount: '0', outstanding_balance: balance, monetary_precision: 3 },
  } }, precision);
  await page.route('**/pos/session', route => route.fulfill({ json: {
    store: { id: 1, name: 'Browser Store' },
    register: { id: 1, name: 'Browser Register' },
    shift: { id: 1, status: 'open', opened_at: null, opening_balance: 0 },
  } }));
  await page.route(`**/pos/sales/${orderId}/handover-preview`, route => route.fulfill({ json: { data: { token, customer_id: null, allocations: [] } } }));
  const writes: unknown[] = [];
  await page.route(`**${complete}`, route => {
    writes.push(route.request().postDataJSON());
    return route.abort();
  });
  await page.goto(path);
  const submit = page.getByRole('button', { name: 'Confirmar pago y entrega' });
  await expect(submit).toBeEnabled({ enabled: canPayInCash });
  return {
    submit, writes,
    cash: page.getByRole('textbox', { name: 'Efectivo recibido (USD)', exact: true }),
    due: page.getByRole('region', { name: 'Total a pagar' }),
  };
}

for (const { balance, precision, quote, rounding } of [
  { balance: '10.120000', precision: 2, quote: '10.12', rounding: null },
  { balance: '10.121000', precision: 2, quote: '10.13', rounding: '0.009' },
  { balance: '10.120000', precision: 3, quote: '10.120', rounding: null },
  { balance: '5.125000', precision: 2, quote: '5.13', rounding: '0.005' },
]) {
  test(`POS quotes exact balance ${balance} at precision ${precision} without repricing`, async ({ page }) => {
    const { due, cash } = await openCheckout(page, '10.125000', balance, precision);
    await expect(due.getByRole('heading')).toHaveText(`USD ${quote}`);
    await expect(due.getByText('Total comercial: USD 10.125', { exact: true })).toBeVisible();
    if (balance === '5.125000') await expect(due.getByText('Saldo pendiente: USD 5.125', { exact: true })).toBeVisible();
    const roundingLabel = due.getByText('Redondeo de cobro:', { exact: true });
    if (rounding === null) await expect(roundingLabel).toHaveCount(0);
    else {
      await expect(roundingLabel).toBeVisible();
      await expect(due.getByText(`USD ${rounding}`, { exact: true })).toBeVisible();
    }
    await page.getByRole('button', { name: 'Exacto' }).click();
    await expect(cash).toHaveValue(quote);
  });
}

test('POS cash rejects underpayment and overprecise tender, then sends an exact string and shows net cash and change', async ({ page }) => {
  const { submit, writes, cash, due } = await openCheckout(page, '10.125000', '10.125000', 2);
  await expect(due.getByRole('heading')).toHaveText('USD 10.13');
  await cash.fill('10.126');
  await submit.click();
  await expect(page.getByText('El monto debe ajustarse a la precisión monetaria vigente (2 decimales).', { exact: true })).toBeVisible();
  await expect(cash).toHaveValue('10.126');
  expect(writes).toEqual([]);

  await cash.fill('10.12');
  await submit.click();
  await expect(page.getByText('El efectivo recibido debe cubrir el total', { exact: true })).toBeVisible();
  expect(writes).toEqual([]);

  await cash.fill('20.0100');
  const cashSection = page.getByRole('region', { name: 'Pago en efectivo' });
  await expect(cashSection.getByText('USD 9.88', { exact: true })).toBeVisible();
  await expect(cashSection.getByText('USD 10.13', { exact: true })).toBeVisible();
  const [request] = await Promise.all([page.waitForRequest(r => new URL(r.url()).pathname === complete && r.method() === 'POST'), submit.click()]);
  expect(request.postDataJSON()).toEqual({ payment_mode: 'cash', collection_precision: 2, cash_received: '20.01', cash_amount: null, qr_reference: null, qr_confirmed: false, handover_token: token });
});

test('POS split uses zero precision and requires manual confirmation of the actual QR payment again after a cash edit', async ({ page }) => {
  const { submit, writes, due } = await openCheckout(page, '10.125000', '10.125000', 0);
  await expect(due.getByRole('heading')).toHaveText('USD 11');
  await expect(due.getByText('USD 0.875', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Efectivo + QR', exact: true }).click();
  const cash = page.getByRole('textbox', { name: 'Monto en efectivo (USD)', exact: true });
  const confirmed = page.getByRole('checkbox', { name: 'Pago por QR recibido' });
  const qrAmount = page.getByRole('textbox', { name: /(?:monto|importe).*QR|QR.*recibido/i });
  const qrSection = page.getByRole('region', { name: 'Pago por QR', exact: true });
  await page.getByRole('button', { name: 'Mitad' }).click();
  await expect(cash).toHaveValue('5');
  await expect(qrSection.getByText('USD 6', { exact: true })).toBeVisible();
  await qrAmount.fill('6');
  await confirmed.check();
  await cash.fill('6.1');
  await submit.click();
  await expect(page.getByText('El monto debe ajustarse a la precisión monetaria vigente (0 decimales).', { exact: true })).toBeVisible();
  await expect(cash).toHaveValue('6.1');
  expect(writes).toEqual([]);

  await cash.fill('6');
  await expect(qrSection.getByText('USD 5', { exact: true })).toBeVisible();
  await expect(confirmed).not.toBeChecked();
  await qrAmount.fill('5');
  await submit.click();
  await expect(page.getByText('Confirme que recibió el pago por QR', { exact: true })).toBeVisible();
  expect(writes).toEqual([]);

  await confirmed.check();
  const [request] = await Promise.all([page.waitForRequest(r => new URL(r.url()).pathname === complete && r.method() === 'POST'), submit.click()]);
  expect(request.postDataJSON()).toEqual({ payment_mode: 'split', collection_precision: 0, cash_received: null, cash_amount: '6', qr_amount: '5', qr_reference: null, qr_confirmed: true, handover_token: token });
});

test('POS split preserves six decimal places in the expected QR remainder and actual string checkout amount', async ({ page }) => {
  const { submit } = await openCheckout(page, '10.123456', '10.123456', 6);
  await page.getByRole('button', { name: 'Efectivo + QR', exact: true }).click();
  await page.getByRole('textbox', { name: 'Monto en efectivo (USD)', exact: true }).fill('9,990001');
  const qrSection = page.getByRole('region', { name: 'Pago por QR', exact: true });
  await expect(qrSection.getByText('USD 0.133455', { exact: true })).toBeVisible();
  await page.getByRole('textbox', { name: /(?:monto|importe).*QR|QR.*recibido/i }).fill('0.133455');
  await page.getByRole('checkbox', { name: 'Pago por QR recibido' }).check();
  const [request] = await Promise.all([page.waitForRequest(r => new URL(r.url()).pathname === complete && r.method() === 'POST'), submit.click()]);
  expect(request.postDataJSON()).toEqual({ payment_mode: 'split', collection_precision: 6, cash_received: null, cash_amount: '9.990001', qr_amount: '0.133455', qr_reference: null, qr_confirmed: true, handover_token: token });
});

test('POS QR blocks excess and explains the exact amount inline', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  const { submit, writes } = await openCheckout(page, '10.125', '10.125', 2);
  await page.getByRole('button', { name: 'QR', exact: true }).click();
  const amount = page.getByRole('textbox', { name: /(?:monto|importe).*QR|QR.*recibido/i });
  const confirmed = page.getByRole('checkbox', { name: 'Pago por QR recibido' });
  await amount.fill('10.14');
  await confirmed.check();
  await submit.click();
  await expect(amount).toHaveAttribute('aria-invalid', 'true');
  await expect(amount).toHaveAccessibleDescription(/no puede superar el importe a cobrar/i);
  await expect(amount).toHaveValue('10.14');
  expect(writes).toEqual([]);

  await amount.fill('10.13');
  await expect(confirmed).not.toBeChecked();
  await confirmed.check();
  await submit.click();
  await expect.poll(() => writes).toEqual([expect.objectContaining({ qr_amount: '10.13', qr_confirmed: true })]);
});

test('POS QR-only shows the quote and sends the actual amount with manual acknowledgement and an optional reference', async ({ page }) => {
  const { submit, writes } = await openCheckout(page, '10.125000', '10.125000', 2);
  await page.getByRole('button', { name: 'QR', exact: true }).click();
  const qrSection = page.getByRole('region', { name: 'Pago por QR', exact: true });
  await expect(qrSection.getByText('USD 10.13', { exact: true })).toBeVisible();
  await page.getByRole('textbox', { name: /(?:monto|importe).*QR|QR.*recibido/i }).fill('10.13');
  await submit.click();
  await expect(page.getByText('Confirme que recibió el pago por QR', { exact: true })).toBeVisible();
  expect(writes).toEqual([]);

  await page.getByRole('textbox', { name: 'Referencia QR' }).fill('Synthetic QR reference');
  await page.getByRole('checkbox', { name: 'Pago por QR recibido' }).check();
  const [request] = await Promise.all([page.waitForRequest(r => new URL(r.url()).pathname === complete && r.method() === 'POST'), submit.click()]);
  expect(request.postDataJSON()).toEqual({ payment_mode: 'qr', collection_precision: 2, cash_received: null, cash_amount: null, qr_amount: '10.13', qr_reference: 'Synthetic QR reference', qr_confirmed: true, handover_token: token });
});

test('POS refuses a refreshed handover for a different buyer than the one displayed', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  const { submit, writes } = await openCheckout(page, '10.125', '10.125', 2);
  await page.route(`**/pos/sales/${orderId}/handover-preview`, route => route.fulfill({
    json: { data: { token, customer_id: 42, allocations: [] } },
  }));
  await page.getByRole('button', { name: 'Actualizar lista', exact: true }).click();
  const message = 'El comprador cambió. Recargue la página antes de cobrar.';
  await expect(page.getByRole('region', { name: 'Productos por recoger' }).getByText(message, { exact: true })).toBeVisible();
  await expect(submit).toBeDisabled();
  await page.setViewportSize({ width: 390, height: 844 });
  await expect(page.getByRole('region', { name: 'Total a pagar' }).getByText(message, { exact: true })).toBeVisible();
  await expect(submit).toBeDisabled();
  expect(writes).toEqual([]);
});

test('POS blocks an overflowing single receipt but allows two representable payments', async ({ page }) => {
  const { submit, writes } = await openCheckout(page, '9999999999.999999', '9999999999.999999', 2, false);
  const warning = page.getByText('El importe supera el máximo por pago. Divida el cobro.', { exact: true });
  await expect(warning).toBeVisible();
  await page.getByRole('button', { name: 'QR', exact: true }).click();
  await expect(warning).toBeVisible();
  await expect(submit).toBeDisabled();
  expect(writes).toEqual([]);

  await page.getByRole('button', { name: 'Efectivo + QR', exact: true }).click();
  await page.getByRole('textbox', { name: 'Monto en efectivo (USD)', exact: true }).fill('1');
  await expect(warning).toHaveCount(0);
  await expect(page.getByRole('region', { name: 'Pago por QR', exact: true }).getByText('USD 9999999999.00', { exact: true })).toBeVisible();
  await page.getByRole('textbox', { name: /(?:monto|importe).*QR|QR.*recibido/i }).fill('9999999999.00');
  await page.getByRole('checkbox', { name: 'Pago por QR recibido' }).check();
  const [request] = await Promise.all([page.waitForRequest(r => new URL(r.url()).pathname === complete && r.method() === 'POST'), submit.click()]);
  expect(request.postDataJSON()).toEqual({ payment_mode: 'split', collection_precision: 2, cash_received: null, cash_amount: '1', qr_amount: '9999999999.00', qr_reference: null, qr_confirmed: true, handover_token: token });
});
