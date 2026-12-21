import { expect, test, type Page } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

async function openShiftDetail(page: Page, returnTo?: string) {
  const path = '/shifts/61002' + (returnTo ? `?${new URLSearchParams({ return: returnTo })}` : '');
  const cashierId = 61011;
  const balances = { closing_balance: null, expected_closing: null, difference: null };
  await hydrate(page, path, 'CashRegisterShifts/Show/Index', {
    auth: { user: { id: cashierId, name: 'Browser Cashier', roles: [], permissions: ['shift.view'], locale: 'es' } },
    shift: {
      id: 61002, user_id: cashierId, status: 'open',
      user: { id: cashierId, full_name: 'Browser Cashier' },
      cash_register_id: 61013,
      cash_register: { id: 61013, name: 'Browser Register', code: 'BROWSER' },
      opened_at: '2026-01-15T12:00:00Z', closed_at: null, opening_balance: 0,
      ...balances,
      exact: { opening_balance: '0.00', ...balances },
      movements: [],
    },
    reconciliation: {
      opening_balance: 0, cash_sales: 0, cash_sales_count: 0, cash_in: 0, cash_out: 0,
      expected_closing: 0, open_drafts_count: 0, has_missing_receipt_evidence: false,
      exact: { opening_balance: '0.00', cash_sales: '0', cash_in: '0', cash_out: '0', expected_closing: '0' },
    },
  }, 2);
  await page.goto(path);
}

test('shift filters preserve an impossible date after blur and prevent applying it', async ({ page }) => {
  await login(page);
  await page.goto('/shifts');
  await page.getByRole('button', { name: 'Filtros', exact: true }).click();

  // The default synthetic runner does not seed general.date_format.
  const invalidDate = '2026-02-31';
  const from = page.getByLabel('Fecha Desde', { exact: true });
  const apply = page.getByRole('button', { name: 'Aplicar', exact: true });
  await expect(apply).toBeEnabled();
  await from.fill(invalidDate);
  await from.press('Tab');

  await expect.soft(from).toHaveValue(invalidDate);
  await expect.soft(from).toHaveAttribute('aria-invalid', 'true');
  await expect.soft(apply).toBeDisabled();
  await expect.soft(page.getByText(/^Formato(?: de fecha)?:\s*YYYY-MM-DD$/i)).toBeVisible();
});

test('shift detail identifies the shift in its sticky mobile title without changing the desktop heading', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await login(page);
  await openShiftDetail(page);
  const heading = page.getByRole('heading', { level: 1 });
  await expect(heading).toHaveText('Detalles del Turno');

  await page.setViewportSize({ width: 390, height: 844 });
  await expect(heading).toBeVisible();
  await expect.soft(heading).toHaveText(/#61002\b/);
  await expect(page.locator('.admin-page-header').filter({ has: heading })).toHaveCSS('position', 'sticky');
});

test('shift detail returns to a filtered Dashboard but ignores an external return destination', async ({ page }) => {
  await login(page);
  const dashboardPath = '/home?preset=custom&from=2026-01-15&to=2026-01-15&comparison=off';
  const dashboard = new URL(dashboardPath, page.url());
  const back = page.getByRole('button', { name: /^(Atrás|Volver)$/ });
  const list = page.getByRole('button', { name: 'Ver listado', exact: true });

  await openShiftDetail(page, `https://example.invalid${dashboardPath}`);
  await expect(back).toHaveCount(0);
  await list.click();
  await expect(page).toHaveURL('/shifts');
  await expect(page.getByRole('heading', { level: 1, name: 'Turnos', exact: true })).toBeVisible();

  await openShiftDetail(page, dashboardPath);
  await expect(back).toBeVisible();
  await back.click();
  await expect(page).toHaveURL(url => {
    if (url.origin !== dashboard.origin || url.pathname !== dashboard.pathname
      || url.searchParams.size !== dashboard.searchParams.size) return false;

    let matches = true;
    dashboard.searchParams.forEach((value, key) => {
      if (url.searchParams.get(key) !== value) matches = false;
    });
    return matches;
  });
  await expect(page.getByRole('heading', { level: 1, name: 'Panel', exact: true })).toBeVisible();
  await expect(page.getByRole('combobox', { name: 'Comparación', exact: true })).toHaveText('Sin comparación');
});
