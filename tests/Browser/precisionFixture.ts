import { expect, type Page } from '@playwright/test';

// Use the real isolated Inertia shell with browser-only drafts so legacy rate
// evidence and exact/legacy response differences are deterministic.
export async function hydrate(page: Page, path: string, component: string, props: Record<string, unknown>, precision: number) {
  await page.route(`**${path}`, async route => {
    const response = await route.fetch({ url: new URL('/sales-orders', route.request().url()).href, maxRedirects: 0 });
    expect(response.status()).toBe(200);
    const script = /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/;
    const html = await response.text();
    expect(html).toMatch(script);
    const body = html.replace(script, (_, open, json, close) => {
      const data = JSON.parse(json);
      const settings = data.props.auth.settings;
      data.component = component;
      data.url = path;
      data.props = { ...data.props, ...props };
      data.props.auth.settings = {
        ...settings,
        finance: { ...settings?.finance, decimal_precision: String(precision), currency: 'USD' },
        tax: { ...settings?.tax, tax_rate: '10' },
      };
      return open + JSON.stringify(data).replace(/</g, '\\u003c') + close;
    });
    await route.fulfill({ response, body });
  });
}
