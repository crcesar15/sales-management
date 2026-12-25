import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

test('compact Show preserves original receipts and discloses their facts independently', async ({ page }) => {
  await login(page);
  await page.setViewportSize({ width: 390, height: 844 });

  const saleId = 61401;
  const showPath = `/sales-orders/${saleId}`;
  const cardId = 61402;
  const transferId = 61403;
  const noTargetId = 61404;
  const annulledId = 61405;
  const effectiveAt = '2025-01-01T12:15:00Z';
  const registeredAt = '2025-01-02T14:30:00Z';
  const target = { id: 61406, exact_outstanding_balance: '80.00' };
  await hydrate(page, showPath, 'SalesOrders/Show/Index', {
    order: {
      id: saleId, store_id: 1, store: { id: 1, name: 'Tienda de prueba' },
      status: 'fulfilled', payment_status: 'partially_paid', created_at: '2025-01-01T12:00:00Z',
      items: [], exact: { total: '100.00', sub_total: '100.00', applied_amount: '55.50', outstanding_balance: '44.50' },
      payments: [
        {
          id: cardId, payment_method: 'credit_card', amount: 40.13, exact: { amount: '40.125' },
          reference: 'AUT-61402', user_name: 'Operadora de prueba', receiving_store_name: 'Tienda receptora Norte',
          effective_at: effectiveAt, created_at: registeredAt,
        },
        { id: transferId, payment_method: 'transfer', amount: 10.38, exact: { amount: '10.375' }, reference: 'TRF-61403' },
        { id: noTargetId, payment_method: 'transfer', amount: 5, exact: { amount: '5.00' } },
        { id: annulledId, payment_method: 'credit_card', amount: 7, exact: { amount: '7.00' }, application_status: 'annulled' },
      ],
    },
    canReceivePayments: false,
    canExceptionallyCancel: false,
    reassignable_receipt_ids: [cardId, noTargetId, annulledId],
    receipt_reassignment_targets: [cardId, transferId, annulledId].map(receipt_id => ({ receipt_id, targets: [target] })),
  }, 2);
  await page.goto(showPath);

  const details = (id: number) => page.getByRole('button', {
    name: new RegExp(`^(?:Ver|Ocultar) datos del recibo (?:#|n\\.º\\s+)${id}$`, 'i'),
  });
  const cardDetails = details(cardId);
  const transferDetails = details(transferId);
  const card = page.getByRole('listitem').filter({ has: cardDetails });
  const transfer = page.getByRole('listitem').filter({ has: transferDetails });
  const cardReference = card.getByText('AUT-61402', { exact: true });
  const transferReference = transfer.getByText('TRF-61403', { exact: true });

  await expect(cardDetails).toHaveAttribute('aria-expanded', 'false');
  await expect(transferDetails).toHaveAttribute('aria-expanded', 'false');
  for (const [row, id, method, amount] of [
    [card, cardId, /Tarjeta de crédito/i, 'USD 40.125'],
    [transfer, transferId, /Transferencia/i, 'USD 10.375'],
  ] as const) {
    await expect(row.getByText(method)).toBeVisible();
    await expect(row.getByText(new RegExp(`Recibo (?:#|n\\.º\\s+)${id}\\b`, 'i'))).toBeVisible();
    await expect(row.getByText(amount, { exact: true })).toBeVisible();
    await expect.poll(() => row.evaluate(element => {
      const { left, right } = element.getBoundingClientRect();
      return left >= -1 && right <= window.innerWidth + 1 && element.scrollWidth <= element.clientWidth + 1;
    })).toBe(true);
  }
  await expect(cardReference).toBeHidden();
  await expect(transferReference).toBeHidden();

  await cardDetails.focus();
  await page.keyboard.press('Shift+Tab');
  await page.keyboard.press('Tab');
  await expect(cardDetails).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(cardDetails).toHaveAttribute('aria-expanded', 'true');
  await expect(cardReference).toBeVisible();
  await expect(card.getByText(/^(?:Cobrado por|Registrado por)$/i)).toBeVisible();
  await expect(card.getByText('Operadora de prueba', { exact: true }).filter({ visible: true })).not.toHaveCount(0);
  await expect(card.getByText('Tienda receptora Norte', { exact: true })).toBeVisible();
  await expect(card.getByText('Turno receptor', { exact: true })).toBeHidden();
  await expect(card.locator(`time[datetime="${effectiveAt}"]`).filter({ visible: true })).not.toHaveCount(0);
  await expect(card.locator(`time[datetime="${registeredAt}"]`).filter({ visible: true })).not.toHaveCount(0);
  await expect(transferDetails).toHaveAttribute('aria-expanded', 'false');
  await expect(transferReference).toBeHidden();

  await transferDetails.press('Space');
  await expect(transferDetails).toHaveAttribute('aria-expanded', 'true');
  await expect(transferReference).toBeVisible();
  await expect(cardReference).toBeVisible();
  await expect(transfer.getByText(/^(?:Cobrado por|Registrado por|Tienda receptora|Turno receptor|Fecha de cobro|Fecha efectiva|Fecha de registro|Registrado)$/i).filter({ visible: true })).toHaveCount(0);

  // Existing controls: target without flag, flag without target, and annulled despite both.
  const reassign = page.getByRole('button', { name: /^Reasignar recibo n\.º \d+$/ });
  await expect(reassign).toHaveCount(1);
  await expect(reassign).toHaveAccessibleName(`Reasignar recibo n.º ${cardId}`);
  await expect(reassign).toBeEnabled();
  await expect(page.getByText('Aplicación anulada', { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: /^(?:Pagos|Registrar pago)$/i })).toHaveCount(0);

  await page.setViewportSize({ width: 320, height: 844 });
  await expect(cardDetails).toHaveAttribute('aria-expanded', 'true');
  await expect(transferDetails).toHaveAttribute('aria-expanded', 'true');
  await expect(cardReference).toBeVisible();
  await expect(transferReference).toBeVisible();
  await cardDetails.press('Enter');
  await expect(cardDetails).toHaveAttribute('aria-expanded', 'false');
  await expect(cardReference).toBeHidden();
  await expect(transferDetails).toHaveAttribute('aria-expanded', 'true');
  await expect(transferReference).toBeVisible();

  const totals = page.getByRole('region', { name: 'Totales de pago' });
  const measureTotals = () => totals.evaluate(element => {
    const frame = element.getBoundingClientRect();
    return Array.from(element.children, row => {
      const bounds = row.getBoundingClientRect();
      return { leftGap: Math.round(bounds.left - frame.left), rightGap: Math.round(frame.right - bounds.right), width: Math.round(bounds.width) };
    });
  });
  await page.setViewportSize({ width: 430, height: 844 });
  await expect.poll(async () => (await measureTotals()).map(({ leftGap, rightGap }) => [leftGap, rightGap])).toEqual([[0, 0], [0, 0]]);

  await page.setViewportSize({ width: 1440, height: 960 });
  await expect.poll(async () => (await measureTotals()).map(({ rightGap, width }) => [rightGap, width])).toEqual([[0, 320], [0, 320]]);
});
