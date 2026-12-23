import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

test('cash review identifies missing receipt evidence and requires a reason for a micro-difference', async ({ page }) => {
  await login(page);
  const path = '/shifts/61001';
  const cashierId = 61011;
  await hydrate(page, path, 'CashRegisterShifts/Show/Index', {
    auth: { user: { id: cashierId, name: 'Browser Cashier', roles: [], permissions: ['shift.view', 'shift.close'], locale: 'es' } },
    shift: {
      id: 61001, user_id: cashierId, status: 'open', opened_at: new Date().toISOString(), movements: [],
      exact: { opening_balance: '0.00', closing_balance: null, expected_closing: null, difference: null },
    },
    reconciliation: {
      cash_sales_count: 2, open_drafts_count: 0, has_missing_receipt_evidence: true,
      exact: { opening_balance: '0.00', cash_sales: '15.255', cash_in: '0', cash_out: '0' },
    },
  }, 2);
  const reviews: unknown[] = [];
  await page.route(`**${path}/closing-summary`, route => {
    reviews.push(route.request().postDataJSON());
    return route.fulfill({ json: { data: {
      cash_sales_count: 2, open_drafts_count: 0, has_missing_receipt_evidence: true,
      review_token: 'counted-cash',
      exact: { opening_balance: '0.00', cash_sales: '15.255', cash_in: '0', cash_out: '0',
        expected_closing: '15.255', closing_balance: '15.255001', difference: '0.000001' },
    } } });
  });
  await page.route(`**${path}/close`, route => route.abort());
  await page.goto(path);
  await expect(page.getByText(/Algunos cobros históricos en efectivo/)).toBeVisible();
  await page.getByRole('button', { name: 'Cerrar Turno', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog.locator('#closing_balance')).toHaveValue('');
  expect(reviews).toEqual([]);
  await dialog.locator('#closing_balance').fill('15.255001');
  await dialog.getByRole('button', { name: 'Revisar cierre' }).click();
  await expect(dialog.getByText(/Algunos cobros históricos en efectivo/)).toBeVisible();
  expect(reviews).toEqual([{ closing_balance: '15.255001', exceptional: false }]);
  await expect(dialog.getByText(/0\.000001/).first()).toBeVisible();
  await dialog.locator('#discrepancy_reason').fill('Physical recount');
  const [request] = await Promise.all([
    page.waitForRequest(r => new URL(r.url()).pathname === `${path}/close` && r.method() === 'PATCH'),
    dialog.getByRole('button', { name: 'Confirmar cierre' }).click(),
  ]);
  expect(request.postDataJSON()).toMatchObject({ closing_balance: '15.255001', discrepancy_reason: 'Physical recount', review_token: 'counted-cash' });
});
