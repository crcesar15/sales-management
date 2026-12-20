import { expect, test } from '@playwright/test';
import { login } from './helpers';

for (const precision of ['0', '6']) {
  test(`finance settings display saved precision ${precision}`, async ({ page }) => {
    await login(page);
    // Keep finance settings local to this page; the smoke suite shares its synthetic database.
    await page.route('**/settings', async route => {
      const response = await route.fetch({ maxRedirects: 0 });
      expect(response.status()).toBe(200);
      const html = await response.text();
      const script = /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/;
      expect(html).toMatch(script);
      const body = html.replace(script, (_, open, json, close) => {
        const data = JSON.parse(json);
        data.props.settings = {
          ...data.props.settings,
          finance: { ...data.props.settings.finance, decimal_precision: precision },
        };
        return open + JSON.stringify(data).replace(/</g, '\\u003c') + close;
      });
      await route.fulfill({ response, body });
    });
    await page.goto('/settings');
    await page.getByRole('tab', { name: 'Finanzas' }).click();
    await expect(page.getByRole('tabpanel').getByRole('spinbutton')).toHaveValue(precision);
  });
}
