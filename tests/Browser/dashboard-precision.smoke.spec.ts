import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

for (const touch of [false, true]) {
  test.describe(touch ? 'touch' : 'keyboard', () => {
    test.use({ hasTouch: touch, viewport: touch ? { width: 390, height: 844 } : { width: 1366, height: 900 } });
    test('Dashboard distinguishes a positive sub-cent cost and reveals all twelve places', async ({ page }) => {
      await login(page);
      const path = '/dashboard-precision';
      const now = new Date().toISOString();
      await hydrate(page, path, 'Dashboard/Index', {
        stores: [],
        dashboard: {
          store_count: 1, generated_at: now, capabilities: { sales: true, all_sales: true },
          filters: { store_id: null, from: now.slice(0, 10), to: now.slice(0, 10) },
          period: {
            start: now, end: now, timezone: 'UTC', segments: [], comparison_segments: [],
            elapsed_only: false, timezone_changed: false, reference_before: null,
          }, comparison: null, links: { sales: null, shifts: null },
          sales: {
            order_count: 2, exact: { net_sales: '20.25', average_sale: '10.125' },
            profitability: { complete: true, margin: 100, exact: { gross_profit: '20.249999999999', known_cost: '0.000000000001' } },
          },
        },
      }, 2);
      await page.goto(path);
      await expect(page.getByText('USD 10.125', { exact: true })).toBeVisible();
      await expect(page.getByText(/Costo histórico:.*< USD 0\.01/)).toBeVisible();
      const disclosure = page.getByText('Ver costo exacto', { exact: true });
      const cost = page.getByText('USD 0.000000000001', { exact: true });
      await expect(cost).toBeHidden();
      if (touch) await disclosure.tap();
      else await disclosure.press('Enter');
      await expect(cost).toBeVisible();
    });
  });
}
