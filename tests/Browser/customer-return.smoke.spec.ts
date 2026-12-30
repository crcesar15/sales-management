import { expect, test, type Page } from '@playwright/test';
import { signIn } from './helpers';

const channels = [
  { name: 'Admin', list: '/customers', taxId: '6200141' },
  { name: 'POS', list: '/pos/customers', taxId: '6200142' },
];
const applied = {
  filter: 'José & Hijos + Cía.',
  status: 'inactive',
  order_by: 'tax_id',
  order_direction: 'desc',
  per_page: '20',
  page: '2',
};
const button = (page: Page, name: string) => page.getByRole('button', { name, exact: true });
const back = (page: Page) => button(page, 'Atrás');
const viewList = (page: Page) => button(page, 'Ver listado');
const markVisit = (query: Record<string, string> = {}) => new URLSearchParams({
  from_customer_list: '1',
  ...query,
  return_to: 'https://example.invalid/not-the-customer-list',
  redirect: '/measurement-units',
});

async function expectBackTo(page: Page, list: string, query: Record<string, string> = {}) {
  const origin = new URL(page.url()).origin;
  await back(page).click();
  await expect(page).toHaveURL(url => {
    const entries: [string, string][] = [];
    url.searchParams.forEach((value, key) => entries.push([key, value]));
    return url.pathname === list && url.origin === origin && !url.hash &&
      JSON.stringify(entries.sort()) === JSON.stringify(Object.entries(query).sort());
  });
}

for (const { name, list, taxId } of channels) {
  test(`${name} create returns only the applied customer-list query`, async ({ page }) => {
    await signIn(page);
    await page.goto(`${list}/create?${markVisit(applied)}`);
    await expectBackTo(page, list, applied);
  });

  test(`${name} edit returns only the applied customer-list query and Save stays unchanged`, async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 960 });
    await signIn(page);
    await page.goto(`${list}/create?${markVisit(applied)}`);
    await page.getByRole('textbox', { name: 'NIT/CI', exact: true }).fill(taxId);
    await page.getByRole('textbox', { name: 'Razon Social', exact: true }).fill('Browser Return Customer');
    await button(page, 'Guardar').click();
    await expect(page).toHaveURL(url => url.pathname === list && !url.search);

    const row = page.getByRole('row').filter({ hasText: taxId });
    await row.getByRole('button').filter({ has: page.locator('.fa-edit') }).click();
    await expect(page).toHaveURL(/\/\d+\/edit(?:\?|$)/);
    const editPath = new URL(page.url()).pathname;
    const markedEdit = `${editPath}?${markVisit(applied)}`;
    await page.goto(markedEdit);
    await expectBackTo(page, list, applied);
    await page.goto(markedEdit);
    await page.getByRole('textbox', { name: 'Razon Social', exact: true }).fill('Browser Return Updated');
    await button(page, 'Guardar').click();
    await expect(page).toHaveURL(url => url.pathname === list && !url.search);
    await expect(row.getByText('Browser Return Updated', { exact: true })).toBeVisible();
  });

  test(`${name} direct entry ignores unmarked list parameters and redirect targets`, async ({ page }) => {
    await signIn(page);
    const query = markVisit(applied);
    query.delete('from_customer_list');
    await page.goto(`${list}/create?${query}`);
    await expectBackTo(page, list);
  });

  test(`${name} preserves an applied custom page size`, async ({ page }) => {
    await signIn(page);
    const query = { ...applied, per_page: '125' };
    await page.goto(`${list}/create?${markVisit(query)}`);
    await expectBackTo(page, list, query);
  });

  test(`${name} marked entry discards invalid list parameters`, async ({ page }) => {
    await signIn(page);
    const query = markVisit({ status: 'archived', order_by: 'sales_orders_count', order_direction: 'sideways', per_page: '1e5', page: '1.5' });
    query.append('filter[]', 'not a scalar search');
    await page.goto(`${list}/create?${query}`);
    await expectBackTo(page, list);
  });

  test(`${name} form omits return controls without customer view permission`, async ({ page }) => {
    await signIn(page);
    const path = `${list}/create`;
    const origin = new URL(page.url()).origin;
    // Presentation-only fixture: retain the real form response and strip only the list grant.
    await page.route(url => url.origin === origin && url.pathname === path, async route => {
      const response = await route.fetch({ maxRedirects: 0 });
      expect(response.status()).toBe(200);
      const body = await response.text();
      const script = /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/;
      expect(body).toMatch(script);
      await route.fulfill({ response, body: body.replace(script, (_match, open, json, close) => {
        const inertia = JSON.parse(json);
        const { permissions } = inertia.props.auth.user as { permissions: string[] };
        expect(permissions).toContain('customer.view');
        inertia.props.auth.user.permissions = permissions.filter(permission => permission !== 'customer.view');
        return open + JSON.stringify(inertia).replace(/</g, '\\u003c') + close;
      }) });
    }, { times: 1 });
    await page.goto(`${path}?${markVisit(applied)}`);
    await expect(button(page, 'Guardar')).toBeVisible();
    await expect(back(page)).toHaveCount(0);
    await expect(viewList(page)).toHaveCount(0);
  });
}

test('compact Admin customer header keeps a single sticky task title between Back and View list', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 650 });
  await signIn(page);
  await page.goto(`/customers/create?${markVisit(applied)}`);
  const title = page.getByRole('heading', { name: 'Agregar Cliente', exact: true });
  await expect(title).toHaveCount(1);
  await expect(page.getByRole('heading', { name: 'Agregar Cliente', exact: true, level: 1 })).toBeVisible();
  await expect(title).toHaveCSS('font-size', '20px');
  for (const control of [back(page), viewList(page)]) {
    await expect(control).toHaveCSS('width', '44px');
    await expect(control).toHaveCSS('height', '44px');
  }
  await expect.poll(async () => {
    const [backBox, titleBox, listBox] = await Promise.all([back(page).boundingBox(), title.boundingBox(), viewList(page).boundingBox()]);
    return !!(backBox && titleBox && listBox && backBox.x < titleBox.x && titleBox.x < listBox.x);
  }).toBe(true);
  await button(page, 'Guardar').scrollIntoViewIfNeeded();
  await expect(title).toBeInViewport();
  await viewList(page).click();
  await expect(page).toHaveURL(url => url.pathname === '/customers' && !url.search);
});
