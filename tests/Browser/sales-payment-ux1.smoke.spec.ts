import { expect, test, type Page, type Request } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const saleId = 61501;
const receiptId = 61502;
const showPath = `/sales-orders/${saleId}`;
const paymentPath = `${showPath}/pay`;
const phone = { width: 390, height: 844 };
const wide = { width: 1180, height: 820 };
const amountName = 'Monto'; // Kept by the existing split-precision smoke contract.
const methodName = /^Método de pago$/i;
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
  const trigger = page.getByRole('button', { name: 'Pagos', exact: true });
  const receipt = page.getByRole('listitem').filter({
    has: page.getByRole('button', { name: new RegExp(`^Ver datos del recibo (?:#|n\\.º\\s+)${receiptId}$`, 'i') }),
  });
  await expect(receipt.getByText(/^Tarjeta de crédito$/i)).toBeVisible();
  await trigger.press('Enter');
  const dialog = page.getByRole('dialog', { name: 'Pagos', exact: true });
  await expect(dialog).toBeVisible();

  return { dialog, receipt, trigger, writes };
}

test('Administration keeps the sale and original debt visible while a payment split reflows', async ({ page }) => {
  const { dialog, writes } = await openCollection(page);
  const amounts = dialog.getByRole('textbox', { name: amountName, exact: true });
  await amounts.first().fill('1.25');
  await dialog.getByRole('button', { name: 'Agregar Pago', exact: true }).click();
  await expect(amounts).toHaveCount(2);
  const qrMethod = dialog.getByRole('combobox', { name: methodName }).nth(1);
  await qrMethod.click();
  await page.getByRole('listbox').getByRole('option', { name: 'QR', exact: true }).click();
  await amounts.nth(1).fill('3.00');
  const references = dialog.getByRole('textbox', { name: referenceName });
  const qrReference = references.nth(1);
  await qrReference.fill('QR-UX1');

  const saleNumber = dialog.getByText(new RegExp(`(?:#\\s*|n\\.º\\s*)${saleId}\\b`, 'i'));
  const debt = /(?:Saldo pendiente(?: original)?|Deuda por entrega)/i;
  const originalBalance = dialog.getByText(new RegExp(`^(?:${debt.source}\\s*:?\\s*)?USD 5[.,]125$`, 'i'));
  await Promise.all([
    expect.soft(saleNumber, 'sale number inside Pagos, separate from the dialog name').toBeVisible(),
    expect.soft(dialog.getByText(debt).filter({ visible: true }), 'original debt context').not.toHaveCount(0),
    expect.soft(originalBalance, 'original balance, not the rounded quote or the running remainder').toBeVisible(),
  ]);

  const rows = dialog.getByRole('group', { name: /\S/ }).filter({
    has: page.getByRole('textbox', { name: amountName, exact: true }),
  });
  await expect.soft(rows, 'each payment row is a named group').toHaveCount(2);
  if (await rows.count() === 2) {
    for (const row of [rows.first(), rows.nth(1)]) {
      await expect(row.getByRole('combobox', { name: methodName })).toBeVisible();
      await expect(row.getByRole('textbox', { name: amountName, exact: true })).toBeEditable();
      await expect(row.getByRole('textbox', { name: referenceName })).toBeEditable();
      await expect(row.getByRole('button', { name: /(?:Eliminar|Quitar)/i })).toBeVisible();
    }
  }

  for (const viewport of [wide, phone]) {
    await page.setViewportSize(viewport);
    await expect(dialog).toBeVisible();
    await expect(amounts).toHaveCount(2);
    await expect(amounts.first()).toHaveValue('1.25');
    await expect(amounts.nth(1)).toHaveValue('3.00');
    await expect(qrMethod).toHaveText('QR');
    await expect(references.first()).toHaveValue('');
    await expect(qrReference).toHaveValue('QR-UX1');
    await expect(qrReference).toBeFocused();
    await expect.poll(() => dialog.evaluate(element => {
      const { left, right } = element.getBoundingClientRect();
      return left >= -1 && right <= window.innerWidth + 1 && element.scrollWidth <= element.clientWidth + 1;
    }), 'dialog fits without horizontal overflow').toBe(true);
  }
  expect(writes).toEqual([]);

  // Submit only to the intercepted route, to verify reflow did not exchange rows or lose their data.
  await dialog.getByRole('button', { name: 'Registrar pago', exact: true }).click();
  await expect.poll(() => writes.map(request => request.postDataJSON())).toEqual([{ payments: [
    { payment_method: 'cash', amount: '1.25', reference: null },
    { payment_method: 'qr', amount: '3.00', reference: 'QR-UX1' },
  ] }]);
});

test('Administration explains invalid raw precision at the amount without posting or changing history', async ({ page }) => {
  const { dialog, receipt, trigger, writes } = await openCollection(page);
  const amount = dialog.getByRole('textbox', { name: amountName, exact: true });
  const precisionError = /Escribe un importe mayor que cero con hasta (?:dos|2) decimales\./i;
  const explanation = dialog.getByText(precisionError);
  const reference = dialog.getByRole('textbox', { name: referenceName });
  await amount.fill('1.251'); // Below the collection balance; only precision is invalid.
  await dialog.getByRole('button', { name: 'Registrar pago', exact: true }).click();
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
