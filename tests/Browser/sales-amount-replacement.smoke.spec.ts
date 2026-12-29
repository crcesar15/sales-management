import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

test('sale counters keep corrected and annulled receipts in their original positions', async ({ page }) => {
  await login(page);
  const saleId = 62001;
  const showPath = `/sales-orders/${saleId}`;
  const registeredAt = '2026-01-01T13:30:00Z';
  const payment = (id: number, amount: string, application_status: 'active' | 'annulled') => ({
    id, payment_method: 'cash', application_status,
    exact: { amount, received_amount: amount, monetary_precision: 2 },
  });
  const receipt = (id: number, paymentId: number, amount: string) => ({
    id, sales_order_payment_id: paymentId, payment_method: 'cash', applied_amount: amount, received_amount: amount,
    monetary_precision: 2, registered_at: registeredAt, effective_business_date: '2026-01-01',
    settlement_rounding: '0.00', excess_amount: '0.00', tendered_amount: amount, change_amount: '0.00',
  });
  const correction = (version: number, paymentId: number, replacementId: number, before: string, after: string) => ({
    kind: 'replacement', mode: 'open', operation_id: `correction-${version}`, version, sales_order_id: saleId,
    receipt_id: 2, root_payment_id: 2, payment_id: paymentId, replacement_payment_id: replacementId,
    previous_received_amount: before, received_amount: after, reason: `Motivo ${version}`, evidence: `Respaldo ${version}`,
    actor_id: 1, actor_name: 'Operadora de prueba', registered_at: registeredAt,
  });
  await hydrate(page, showPath, 'SalesOrders/Show/Index', {
    order: {
      id: saleId, store_id: 1, status: 'fulfilled', payment_status: 'partially_paid', created_at: registeredAt,
      items: [], exact: { total: '150.00', sub_total: '150.00', applied_amount: '45.00', outstanding_balance: '105.00' },
      payments: [payment(2, '60.00', 'annulled'), payment(5, '40.00', 'annulled'), payment(6, '35.00', 'active'), payment(7, '10.00', 'active'), payment(9, '8.00', 'annulled')],
      receipts: [receipt(4, 7, '10.00'), receipt(13, 9, '8.00'), receipt(2, 2, '60.00')],
      receipt_corrections: [correction(2, 5, 6, '40.00', '35.00'), correction(1, 2, 5, '60.00', '40.00')],
      receipt_replacement_targets: [
        { payment_id: 2, active_payment_id: 6, expected_version: 2, mode: 'open', monetary_precision: 2 },
        { payment_id: 7, active_payment_id: 7, expected_version: 0, mode: 'open', monetary_precision: 2 },
      ],
    },
    paymentAnnulments: { 7: { can_annul: true, mode: 'open', version: 0, annulment: null } },
    canReceivePayments: false, canExceptionallyCancel: false, reassignable_receipt_ids: [], receipt_reassignment_targets: [],
  }, 2);
  await page.goto(showPath);

  await expect(page.getByText('Recibo #6', { exact: true })).toHaveCount(0);
  await expect(page.getByText('Recibo #5', { exact: true })).toHaveCount(0);
  const cards = page.getByRole('list', { name: 'Pagos', exact: true }).getByRole('article');
  await expect(cards).toHaveCount(3);
  for (const number of [1, 2, 3]) await expect(cards.nth(number - 1)).toHaveAccessibleName(`Cobro ${number}`);
  const ordinary = cards.nth(0);
  const card = cards.nth(2);
  await expect(cards.nth(1).getByText('Aplicación anulada', { exact: true })).toBeVisible();
  for (const [item, amount] of [[ordinary, 'USD 10.00'], [card, 'USD 35.00']] as const) {
    await expect(item.getByText('Importe vigente', { exact: true })).toBeVisible();
    const summaryAmount = item.getByText(amount, { exact: true }).filter({ visible: true });
    await expect(summaryAmount).toHaveCount(1);
    await expect(summaryAmount).toBeVisible();
    await expect(item.getByText('Ver detalles', { exact: true })).toBeVisible();
    await expect(item.locator('details')).toHaveJSProperty('open', false);
  }
  await expect(card.getByText('Corregido', { exact: true })).toBeVisible();
  await expect(ordinary.getByText('Corregido', { exact: true })).toHaveCount(0);
  await expect(page.getByText('USD 105.00', { exact: true })).toBeVisible();

  await expect(ordinary.getByText('Recibo #4', { exact: true })).toBeHidden();
  await ordinary.getByText('Ver detalles', { exact: true }).press('Enter');
  await expect(ordinary.getByText('Recibo #4', { exact: true })).toBeVisible();
  await expect(ordinary.getByText('Importe recibido', { exact: true })).toBeVisible();
  await expect(ordinary.getByText('Correcciones de importe de pago', { exact: true })).toHaveCount(0);
  const history = card.getByText('Ver detalles', { exact: true });
  await expect(card.getByText('Respaldo 2', { exact: true })).toBeHidden();
  await history.press('Enter');
  await expect(card.getByText('Aplicación anulada', { exact: true })).toBeVisible();
  await expect(card.getByText('Motivo 1', { exact: true })).toBeVisible();
  await expect(card.getByText('Respaldo 2', { exact: true })).toBeVisible();
  await expect(card.getByText('Operadora de prueba', { exact: true })).toHaveCount(2);
  const correctionAction = page.getByRole('button', { name: /Corregir importe/ });
  await expect(correctionAction).toHaveCount(0);
  await expect(page.getByRole('dialog', { name: /Corregir importe/ })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Anular cobro 3', exact: true })).toHaveCount(0);
  const annul = page.getByRole('button', { name: 'Anular cobro 1', exact: true });
  await annul.click();
  await expect(page.getByRole('dialog', { name: 'Anular cobro 1', exact: true })).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await expect(annul).toBeFocused();

  await page.setViewportSize({ width: 390, height: 844 });
  await expect(annul).toBeVisible();
  await expect(correctionAction).toHaveCount(0);
  await expect(card.getByText('Respaldo 2', { exact: true })).toBeVisible();
  await expect.poll(() => card.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
});
