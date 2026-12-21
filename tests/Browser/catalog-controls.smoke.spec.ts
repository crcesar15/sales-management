import { expect, test, type Locator, type Page } from '@playwright/test';
import type { ProductListResponse } from '../../resources/js/Types/product-types';
import { login } from './helpers';

const product: ProductListResponse = {
  id: 9001,
  name: 'Browser Catalog Sample',
  description: null,
  status: 'active',
  brand: { id: 9001, name: 'Browser Brand' },
  measurement_unit: { id: 9001, name: 'Browser Unit' },
  categories: [],
  media: [],
  variants: [],
  variants_count: 0,
  stock: 0,
  price_min: null,
  price_max: null,
  deleted_at: null,
  created_at: '2026-01-01T00:00:00Z',
};
const moreName = `Más acciones: ${product.name}`;
const viewName = `Ver producto: ${product.name}`;
const transparent = 'rgba(0, 0, 0, 0)';
const button = (scope: Page | Locator, name: string) => scope.getByRole('button', { name, exact: true });
const icon = (control: Locator) => control.locator('.p-button-icon');

test.use({ reducedMotion: 'reduce' });

async function openProductsWithSample(page: Page) {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page);
  const origin = new URL(page.url()).origin;
  // Replace only the initial Products props in the browser. The smoke catalog stays empty.
  await page.route(url => url.origin === origin && url.pathname === '/products', async route => {
    expect(route.request().method()).toBe('GET');
    const response = await route.fetch({ maxRedirects: 0 });
    expect(response.status()).toBe(200);
    const body = await response.text();
    const envelope = /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/;
    expect(body).toMatch(envelope);
    await route.fulfill({ response, body: body.replace(envelope, (_match, open, json, close) => {
      const inertia = JSON.parse(json);
      inertia.props.products.data = [product];
      Object.assign(inertia.props.products.meta, { current_page: 1, last_page: 1, total: 1 });
      return open + JSON.stringify(inertia).replace(/</g, '\\u003c') + close;
    }) });
  }, { times: 1 });
  await page.goto('/products');
  await expect(page.getByRole('heading', { name: product.name, exact: true })).toBeVisible();
}

async function selectTheme(page: Page, theme: 'light' | 'dark') {
  // Scope theme selection to this document; the preference control persists to the server.
  const root = page.locator('html');
  await root.evaluate((element, dark) => element.classList.toggle('app-dark', dark), theme === 'dark');
  if (theme === 'dark') await expect(root).toHaveClass(/\bapp-dark\b/);
  else await expect(root).not.toHaveClass(/\bapp-dark\b/);
}

async function moreIconColor(page: Page) {
  const reference = icon(button(page, moreName));
  await expect(reference).toBeVisible();
  return reference.evaluate(async element => {
    const control = element.closest('button');
    if (!control) throw new Error('Expected the ellipsis icon inside its button');
    const style = getComputedStyle(element, '::before');
    // Flush the theme change before waiting for transitions on the button and icon.
    void style.color;
    await Promise.allSettled(control.getAnimations({ subtree: true }).map(animation => animation.finished));
    return style.color;
  });
}

for (const theme of ['light', 'dark'] as const) {
  test(`S19: Products row icons match the secondary ellipsis at rest (${theme})`, async ({ page }) => {
    await openProductsWithSample(page);
    await selectTheme(page, theme);
    const neutral = await moreIconColor(page);
    await expect.soft(icon(button(page, viewName)), 'Compact View icon').toHaveCSS('color', neutral, { pseudo: 'before' });

    await page.setViewportSize({ width: 1440, height: 900 });
    const row = page.getByRole('row').filter({ hasText: product.name });
    for (const name of [viewName, `Editar: ${product.name}`, `Eliminar: ${product.name}`]) {
      await expect.soft(icon(button(row, name)), `Desktop ${name}`).toHaveCSS('color', neutral, { pseudo: 'before' });
    }
  });

  for (const name of ['Filtrar y ordenar', moreName]) {
    test(`S19: Products ${name} sheet has a neutral round close control (${theme})`, async ({ page }) => {
      await openProductsWithSample(page);
      await selectTheme(page, theme);
      const neutral = await moreIconColor(page);
      await button(page, name).press('Enter');
      const sheet = page.getByRole('dialog', { name, exact: true });
      const close = button(sheet, 'Cerrar');
      await expect(close).toBeVisible();
      await expect.soft(close).toHaveCSS('color', neutral);
      await expect.soft(close).toHaveCSS('background-color', transparent);
      await expect.soft.poll(() => close.evaluate(element => {
        const { width, height } = element.getBoundingClientRect();
        const style = getComputedStyle(element);
        const corners = [style.borderTopLeftRadius, style.borderTopRightRadius, style.borderBottomRightRadius, style.borderBottomLeftRadius];
        const round = corners.every(radius => parseFloat(radius) >= (radius.endsWith('%') ? 50 : Math.min(width, height) / 2));
        return { round, wideEnough: width >= 44, tallEnough: height >= 44 };
      })).toEqual({ round: true, wideEnough: true, tallEnough: true });
      await close.click();
      await expect(sheet).toBeHidden();
    });
  }

  test(`S22: Product Create fields have transparent editable surfaces (${theme})`, async ({ page }) => {
    await login(page);
    await page.goto('/products/create');
    await expect(page.getByRole('heading', { name: 'Agregar Producto', exact: true })).toBeVisible();
    await selectTheme(page, theme);
    const workspace = page.locator('.layout-main');
    for (const name of ['Nombre', 'Descripción']) {
      await expect.soft(workspace.getByRole('textbox', { name, exact: true }), name).toHaveCSS('background-color', transparent);
    }
    for (const name of ['Categorías', 'Marca', 'Unidad de Medida', 'Estado']) {
      // The background is painted by the wrapper, not the accessible combobox inside it.
      const field = workspace.locator('.p-select, .p-multiselect').filter({ has: page.getByRole('combobox', { name, exact: true }) });
      await expect.soft(field, name).toHaveCSS('background-color', transparent);
    }
  });
}
