import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const shiftId = 62010;
const path = `/shifts/${shiftId}`;
const openedAt = '2026-01-15T12:00:00Z';
const closedAt = '2026-01-15T18:00:00Z';
const entry = {
  kind: 'replacement', receipt_id: 31, root_payment_id: 71, payment_id: 71, replacement_payment_id: 78,
  sales_order_id: 62001, actor_id: 12, actor_name: 'Operadora de prueba', receiving_shift_id: shiftId,
  receiving_store_id: 1, collector_id: 12, operation_id: 'before-close', version: 1, mode: 'open',
  previous_received_amount: '60.00', received_amount: '40.00', reason: 'Importe anotado por error',
  evidence: 'Comprobante del turno', registered_at: '2026-01-15T13:00:00Z',
};
const afterClose = {
  ...entry, payment_id: 78, replacement_payment_id: 80, operation_id: 'after-close', version: 2, mode: 'historical',
  previous_received_amount: '40.00', received_amount: '35.00', reason: 'Evidencia posterior al cierre',
  evidence: 'Nuevo respaldo histórico', registered_at: '2026-01-15T20:00:00Z',
};

for (const closed of [false, true]) {
  test(closed ? 'separates later corrections from the frozen close' : 'summarizes a correction next to open cash without listing it as a movement', async ({ page }) => {
    await login(page);
    const balances = { opening_balance: '50.00', closing_balance: closed ? '90.00' : null,
      expected_closing: closed ? '90.00' : null, difference: closed ? '0.00' : null };
    await hydrate(page, path, 'CashRegisterShifts/Show/Index', {
      shift: {
        id: shiftId, user_id: 12, status: closed ? 'closed' : 'open', user: { id: 12, full_name: 'Operadora de prueba' },
        opened_at: openedAt, closed_at: closed ? closedAt : null, business_timezone: 'America/La_Paz',
        ...balances, exact: balances, movements: [],
      },
      reconciliation: {
        has_frozen_breakdown: closed, open_drafts_count: 0, has_missing_receipt_evidence: false,
        exact: { opening_balance: '50.00', cash_sales: '40.00', cash_in: '0.00', cash_out: '0.00' },
      },
      receipt_corrections: closed ? [entry, afterClose] : [entry],
    }, 2);
    await page.goto(path);

    const summary = page.getByRole('region', { name: 'Resumen Financiero' });
    const cash = summary.getByText('Cobros en efectivo', { exact: true }).locator('xpath=following-sibling::dd[1]');
    const movements = page.getByRole('region', { name: 'Movimientos', exact: true });
    const trigger = summary.getByText('Ver 1 corrección de cobro', { exact: true });
    await expect(cash).toHaveText(/40\.00/);
    await expect(trigger).toBeVisible();
    await expect(page.getByText(entry.reason, { exact: true })).toBeHidden();
    await expect(movements.getByText('No hay movimientos registrados', { exact: true })).toBeVisible();
    await trigger.press('Enter');
    await expect(summary.getByText('USD 60.00', { exact: true })).toBeVisible();
    await expect(summary.getByText('USD 40.00', { exact: true })).toBeVisible();
    await expect(summary.getByRole('link', { name: 'Ver venta #62001' })).toHaveAttribute('href', /\/sales-orders\/62001$/);
    await expect(summary.getByText(entry.evidence, { exact: true })).toBeHidden();
    await summary.getByText('Ver motivo y respaldo', { exact: true }).press('Enter');
    await expect(summary.getByText(entry.reason, { exact: true })).toBeVisible();
    await expect(summary.getByText(entry.evidence, { exact: true })).toBeVisible();
    await expect(cash).toHaveText(/40\.00/);

    const later = page.getByText('Correcciones posteriores al cierre (1)', { exact: true });
    if (closed) {
      await expect(summary.getByText('USD 35.00', { exact: true })).toHaveCount(0);
      await expect(later).toBeVisible();
      await expect(page.getByText(afterClose.reason, { exact: true })).toBeHidden();
      await later.press('Enter');
      await expect(page.getByText('Estas correcciones no modifican el cierre registrado.', { exact: true })).toBeVisible();
      await expect(page.getByText('USD 35.00', { exact: true })).toBeVisible();
      await expect(cash).toHaveText(/40\.00/);
    } else {
      await expect(later).toHaveCount(0);
    }
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(trigger).toBeVisible();
    await expect.poll(() => summary.evaluate(el => el.scrollWidth <= el.clientWidth + 1)).toBe(true);
  });
}
