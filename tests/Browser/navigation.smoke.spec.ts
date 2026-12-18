import { expect, test, type Locator, type Page } from '@playwright/test';
import { login } from './helpers';

const sidebarKey = 'app-sidebar-collapsed';
const navigation = (page: Page) => page.getByRole('navigation', { name: 'Navegación principal', exact: true });
const button = (scope: Page | Locator, name: string) => scope.getByRole('button', { name, exact: true });
const destination = (scope: Locator, path: string) => scope.locator(`a[href$="${path}"]`);
const more = (page: Page) => button(navigation(page), 'Más');
const sheet = (page: Page) => page.getByRole('dialog', { name: 'Más', exact: true });
const account = (scope: Page | Locator) => button(scope, 'Browser Admin');
const back = (page: Page) => page.getByRole('button', { name: /^(Volver|Atrás)$/ })
  .or(page.getByRole('link', { name: /^(Volver|Atrás)$/ }));
const viewList = (page: Page) => button(page, 'Ver listado')
  .or(page.getByRole('link', { name: 'Ver listado', exact: true }));
const productTitle = (page: Page) => page.getByRole('heading', { level: 1, name: 'Agregar Producto', exact: true });
const productSearch = (page: Page) => page.getByRole('textbox', { name: /Buscar/ })
  .or(page.getByRole('searchbox', { name: /Buscar/ }));
const resize = (page: Page, width: number, height = 844) => page.setViewportSize({ width, height });

async function expectShortcuts(page: Page, labels: string[]) {
  const nav = navigation(page);
  await expect(nav.getByRole('link')).toHaveText(labels);
  for (const label of labels) await expect(nav.getByRole('link', { name: label, exact: true })).toBeVisible();
  await expect(nav.getByRole('button')).toHaveText(['Más']);
  await expect(nav.locator('[disabled], [aria-disabled="true"]')).toHaveCount(0);
}

test('wide defaults to labeled navigation; only its own toggle remembers a preference', async ({ page }) => {
  await resize(page, 1280);
  await login(page);
  const nav = navigation(page);
  const collapse = button(page, 'Contraer barra lateral');
  const expand = button(page, 'Expandir barra lateral');
  await expect(collapse).toBeVisible();
  await expect(destination(nav, '/home')).toHaveText(/^(Panel|Inicio)$/);
  await expect(nav.getByRole('link', { name: 'Punto de Venta', exact: true })).toBeVisible();
  await expect(page.getByRole('banner')).toHaveCount(0);
  await expect(more(page)).toBeHidden();
  await expect(page.locator('html')).toHaveClass(/\bapp-dark\b/);

  await collapse.click();
  await expect.poll(() => page.evaluate(key => localStorage.getItem(key), sidebarKey)).toBe('true');
  await page.reload();
  for (const width of [1280, 1281, 1366, 1440, 1920]) {
    await resize(page, width);
    await expect(expand).toBeVisible();
  }
  await expect(page.getByText('Browser Metre', { exact: true })).toBeVisible();
  await expand.click();
  await expect(collapse).toBeVisible();
  await expect.poll(() => page.evaluate(key => localStorage.getItem(key), sidebarKey)).toBe('false');
});

test('rail overlays keep a form draft and clear across mode changes', async ({ page }) => {
  await resize(page, 1024);
  await login(page);
  await page.goto('/products/create');
  const field = page.getByRole('textbox', { name: /^Nombre/ });
  await field.fill('VIS-03 unsaved name');
  const nav = navigation(page);
  const group = button(nav, 'Productos');
  const units = destination(nav, '/measurement-units');
  const expand = button(page, 'Expandir barra lateral');
  const close = button(page, 'Cerrar navegación');
  const before = (await field.boundingBox())!;

  const tooltip = page.getByRole('tooltip').filter({ hasText: /^Productos$/ });
  await group.hover();
  await expect(tooltip).toBeVisible();
  await page.mouse.move(1000, 1);
  await expect(tooltip).toBeHidden();
  await group.focus();
  await expect(tooltip).toBeVisible();
  await group.press('Enter');
  await expect(units).toBeVisible();
  await expect.poll(async () => {
    const after = await field.boundingBox();
    return after ? Math.max(Math.abs(after.x - before.x), Math.abs(after.width - before.width)) : Infinity;
  }).toBeLessThanOrEqual(2);
  await page.keyboard.press('Escape');
  await expect(units).toBeHidden();
  await expect(group).toBeFocused();

  await group.click();
  await expect(units).toBeVisible();
  await page.mouse.click(1014, 400);
  await expect(units).toBeHidden();
  await expect(group).toBeFocused();
  await expand.click();
  await expect(close).toBeVisible();
  await close.click();
  await expect(close).toBeHidden();
  await expect(expand).toBeFocused();

  await group.click();
  await expect(units).toBeVisible();
  await resize(page, 767);
  await expect(more(page)).toBeVisible();
  await more(page).click();
  await expect(sheet(page)).toBeVisible();
  for (const width of [768, 769, 820, 1279]) {
    await resize(page, width);
    await expect(expand).toBeVisible();
    await expect(sheet(page)).toBeHidden();
    await expect(units).toBeHidden();
    await expect(field).toHaveValue('VIS-03 unsaved name');
  }
  await resize(page, 1280);
  await expect(button(page, 'Contraer barra lateral')).toBeVisible();
  await expect(page).toHaveURL(/\/products\/create$/);
  await expect(field).toHaveValue('VIS-03 unsaved name');
  expect(await page.evaluate(key => localStorage.getItem(key), sidebarKey)).not.toBe('true');
});

test('intermediate groups disclose links, while direct destinations navigate without a disclosure step', async ({ page }) => {
  await resize(page, 820);
  await login(page);
  const nav = navigation(page);
  await destination(nav, '/home').click();
  await expect(page).toHaveURL(/\/home$/);
  await button(nav, 'Productos').click();
  await destination(nav, '/measurement-units').click();
  await expect(page).toHaveURL(/\/measurement-units$/);
  await expect(button(page, 'Cerrar navegación')).toBeHidden();
  await expect(page.getByText('Browser Metre', { exact: true })).toBeVisible();
});

test.describe('touch navigation', () => {
  test.use({ isMobile: true, hasTouch: true, viewport: { width: 390, height: 844 } });

  test('mobile slots stay equal and Más owns the active overflow route, focus and remaining destinations', async ({ page }) => {
    await login(page);
    await page.goto('/measurement-units?filter=Browser&per_page=1');
    const nav = navigation(page);
    const trigger = more(page);
    const dialog = sheet(page);
    const heading = dialog.getByRole('heading', { name: 'Más', exact: true });
    const close = button(dialog, 'Cerrar navegación');
    const products = button(dialog, 'Productos');
    const purchases = button(dialog, 'Compras');
    const units = destination(dialog, '/measurement-units');
    await expectShortcuts(page, ['Inicio', 'Ventas', 'Inventario', 'Productos']);
    await expect(trigger).toHaveAttribute('aria-current', /^(page|true)$/);
    await expect(nav.getByRole('link').and(nav.locator('[aria-current="page"], [aria-current="true"]'))).toHaveCount(0);
    for (const width of [320, 360, 390, 430]) {
      await resize(page, width);
      await expect.poll(() => nav.getByRole('link').or(trigger).evaluateAll(items => {
        const boxes = items.map(item => item.getBoundingClientRect());
        const widths = boxes.map(box => box.width);
        return boxes.length !== 5 || boxes.some(box => Math.min(box.width, box.height) < 44)
          ? Infinity : Math.max(...widths) - Math.min(...widths);
      })).toBeLessThanOrEqual(2);
      await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    }
    await resize(page, 844, 390);
    await expect(trigger).toBeHidden();
    await resize(page, 390);

    await trigger.press('Enter');
    await expect(heading).toBeVisible();
    await expect(products).toHaveAttribute('aria-expanded', 'true');
    await expect(purchases).toHaveAttribute('aria-expanded', 'false');
    await expect(units).toHaveAttribute('aria-current', 'page');
    await expect(units).toHaveCount(1);
    for (const path of ['/home', '/sales-orders', '/inventory', '/products']) {
      await expect(destination(dialog, path)).toHaveCount(0);
    }
    await close.focus();
    for (const key of ['Shift+Tab', 'Tab']) {
      await page.keyboard.press(key);
      await expect.poll(() => dialog.evaluate(el => el.contains(document.activeElement))).toBe(true);
    }
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(trigger).toBeFocused();

    await trigger.tap();
    await purchases.tap();
    await expect(products).toHaveAttribute('aria-expanded', 'false');
    await expect(units).toBeHidden();
    await expect(destination(dialog, '/purchase-orders')).toBeVisible();
    await close.tap();
    await expect(dialog).toBeHidden();
    await expect(trigger).toBeFocused();
    const next = page.getByRole('navigation', { name: 'Paginación', exact: true })
      .getByRole('button', { name: /^(Siguiente|Página siguiente|Siguiente página|Next Page)$/i });
    await next.tap();
    await expect(page).toHaveURL(url => url.pathname === '/measurement-units' && url.searchParams.get('page') === '2'
      && url.searchParams.get('filter') === 'Browser');
    await trigger.tap();
    await purchases.tap();
    await destination(dialog, '/purchase-orders').tap();
    await expect(page).toHaveURL(/\/purchase-orders$/);
    await expect(dialog).toBeHidden();
    await expect(trigger).toHaveAttribute('aria-current', /^(page|true)$/);
  });
});

test('pilot pages reachable without record fixtures render a single semantic title', async ({ page }) => {
  await resize(page, 390);
  await login(page);
  const pages = [
    ['/home', 'Panel'], ['/measurement-units', 'Unidades de Medida'], ['/products', 'Productos'],
    ['/inventory', 'Inventario'], ['/inventory/alerts', 'Alertas de Stock'],
    ['/purchase-orders', 'Órdenes de Compra'], ['/purchase-orders/create', 'Crear Orden de Compra'],
  ];
  for (const [path, title] of pages) {
    await test.step(path, async () => {
      const response = await page.goto(path);
      expect.soft(response?.status()).toBe(200);
      await expect.soft(page.getByRole('heading', { level: 1 })).toHaveText([title], { timeout: 2000 });
    });
  }
});

test('direct product form marks its parent shortcut, offers only its authorized list, and keeps Save in flow', async ({ page }) => {
  await resize(page, 390);
  await login(page);
  await page.goto('/products/create');
  await expect(productTitle(page)).toBeVisible();
  await expect(navigation(page).getByRole('link', { name: 'Productos', exact: true })).toHaveAttribute('aria-current', 'page');
  await expect(back(page)).toHaveCount(0);
  await expect(viewList(page)).toBeVisible();
  const save = button(page, 'Guardar');
  const images = page.getByRole('region', { name: /^Im[aá]genes$/ });
  await expect.poll(async () => {
    const [section, action] = await Promise.all([images.boundingBox(), save.boundingBox()]);
    return Boolean(section && action && action.y >= section.y + section.height);
  }).toBe(true);
  await expect(save).not.toHaveCSS('position', 'fixed');
  await expect(save).not.toHaveCSS('position', 'sticky');
  await save.scrollIntoViewIfNeeded();
  await expect(save).toBeInViewport();
  await expect(productTitle(page)).toBeInViewport();
  await viewList(page).click();
  await expect(page).toHaveURL(/\/products$/);
});

test('Volver and native Back both restore the filtered list that opened the form', async ({ page }) => {
  await resize(page, 390);
  await login(page);
  await page.goto('/products?filter=VIS-03&per_page=15');
  const openForm = button(page, 'Agregar Producto');
  for (const returnMethod of ['Volver', 'browser'] as const) {
    await expect(productSearch(page)).toHaveValue('VIS-03');
    const origin = page.url();
    await openForm.click();
    await expect(page).toHaveURL(/\/products\/create(?:\?|$)/);
    await expect(viewList(page)).toHaveCount(0);
    if (returnMethod === 'Volver') {
      await button(page, 'Volver').or(page.getByRole('link', { name: 'Volver', exact: true })).click();
    } else {
      await page.goBack();
    }
    await expect(page).toHaveURL(origin);
    await expect(productSearch(page)).toHaveValue('VIS-03');
    await expect(page.getByText('Ningún producto coincide con los filtros', { exact: true })).toBeVisible();
  }
});

// Browser presentation only: the fixture stays logged in as the same admin. Change
// only the shared permission array; never use these responses as server-gate evidence.
async function replaceNextPermissions(page: Page, path: string, permissions: string[]) {
  const origin = new URL(page.url()).origin;
  await page.route(url => url.origin === origin && url.pathname === path, async route => {
    const response = await route.fetch({ maxRedirects: 0 });
    expect(response.status()).toBe(200);
    if (route.request().headers()['x-inertia'] === 'true') {
      const inertia = await response.json();
      inertia.props.auth.user.permissions = permissions;
      await route.fulfill({ response, json: inertia });
    } else {
      const body = await response.text();
      const script = /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/;
      expect(body).toMatch(script);
      await route.fulfill({ response, body: body.replace(script, (_match, open, json, close) => {
        const inertia = JSON.parse(json);
        inertia.props.auth.user.permissions = permissions;
        // Keep JSON inside its HTML script element (the real app uses this envelope).
        return open + JSON.stringify(inertia).replace(/</g, '\\u003c') + close;
      }) });
    }
  }, { times: 1 });
}

for (const { name, permissions, labels } of [
  { name: 'restricted', permissions: ['customer.view', 'vendor.view', 'purchase_order.view', 'product.view'],
    labels: ['Inicio', 'Productos', 'Compras', 'Clientes'] },
  { name: 'no permission-gated shortcuts', permissions: [], labels: ['Inicio'] },
]) {
  test(`synthetic props: ${name} keeps catalog order and account choices`, async ({ page }) => {
    await resize(page, 390);
    await login(page);
    await replaceNextPermissions(page, '/home', permissions);
    await page.goto('/home');
    await expectShortcuts(page, labels);
    await more(page).click();
    const dialog = sheet(page);
    await expect(dialog).toBeVisible();
    if (permissions.length) {
      await button(dialog, 'Compras').click();
      await expect(destination(dialog, '/vendors')).toBeVisible();
      await expect(destination(dialog, '/purchase-orders')).toHaveCount(0);
    } else {
      await expect(dialog.getByRole('link')).toHaveCount(0);
      for (const group of ['Ventas', 'Inventario', 'Compras', 'Productos', 'Administración']) {
        await expect(button(dialog, group)).toHaveCount(0);
      }
    }
    await expect(destination(dialog, '/inventory')).toHaveCount(0);
    await account(dialog).click();
    for (const name of ['Perfil', 'Modo Claro', 'Idioma', 'Cerrar Sesión']) {
      await expect(page.getByText(name, { exact: true })).toBeVisible();
    }
  });
}

test('synthetic refreshed props remove revoked list navigation and contextual actions', async ({ page }) => {
  await resize(page, 390);
  await login(page);
  await page.goto('/products?filter=VIS-03');
  await expect(navigation(page).getByRole('link', { name: 'Productos', exact: true })).toBeVisible();
  await replaceNextPermissions(page, '/products/create', ['product.create']);
  await button(page, 'Agregar Producto').click();
  await expect(productTitle(page)).toBeVisible();
  await expectShortcuts(page, ['Inicio']);
  await expect(back(page)).toHaveCount(0);
  await expect(viewList(page)).toHaveCount(0);
});

test('synthetic props: stock.adjust exposes Ajustes as the stock adjustments destination', async ({ page }) => {
  await resize(page, 390);
  await login(page);
  await replaceNextPermissions(page, '/home', ['stock.adjust']);
  await page.goto('/home');

  await expectShortcuts(page, ['Inicio', 'Ajustes']);
  const adjustments = navigation(page).getByRole('link', { name: 'Ajustes', exact: true });
  expect(await adjustments.evaluate(link => (link as HTMLAnchorElement).href))
    .toBe(new URL('/stock-adjustments', page.url()).href);
});

test('Más keeps account and destination groups mutually exclusive', async ({ page }) => {
  await resize(page, 390);
  await login(page);
  await more(page).click();

  const dialog = sheet(page);
  const products = button(dialog, 'Productos');
  const purchases = button(dialog, 'Compras');
  const accountGroup = account(dialog);
  await expect(products).toHaveAttribute('aria-expanded', 'true');
  await expect(accountGroup).toHaveAttribute('aria-expanded', 'false');

  await accountGroup.click();
  await expect(accountGroup).toHaveAttribute('aria-expanded', 'true');
  await expect.soft(products).toHaveAttribute('aria-expanded', 'false');

  await purchases.click();
  await expect(purchases).toHaveAttribute('aria-expanded', 'true');
  await expect(accountGroup).toHaveAttribute('aria-expanded', 'false');
});

test('the rail account has a tooltip and Escape dismisses its popup before the rail', async ({ page }) => {
  await resize(page, 1024);
  await login(page);
  const trigger = account(page);
  const expand = button(page, 'Expandir barra lateral');
  const close = button(page, 'Cerrar navegación');
  const tooltip = page.getByRole('tooltip').filter({ hasText: /^Browser Admin$/ });

  await trigger.hover();
  await expect.soft(tooltip).toBeVisible({ timeout: 1500 });
  await page.mouse.move(1000, 1);
  await expect(tooltip).toBeHidden();
  await trigger.focus();
  await expect.soft(tooltip).toBeVisible({ timeout: 1500 });

  await expand.click();
  await expect(close).toHaveAttribute('aria-expanded', 'true');
  await trigger.click();
  const popup = page.getByRole('menu').filter({ has: page.getByRole('menuitem', { name: 'Perfil', exact: true }) });
  await expect(popup).toBeFocused();
  await page.keyboard.press('Escape');
  await expect(popup).toBeHidden();
  await expect(trigger).toBeFocused();
  await expect(close).toHaveAttribute('aria-expanded', 'true');

  await page.keyboard.press('Escape');
  await expect(expand).toHaveAttribute('aria-expanded', 'false');
  await expect(expand).toBeFocused();
});

test('measurement unit sortable headers fit without horizontal overflow across rail and wide layouts', async ({ page }) => {
  await resize(page, 1024, 720);
  await login(page);
  const table = page.getByRole('region', { name: 'Unidades de Medida', exact: true }).getByRole('table');

  for (const width of [1024, 1280, 1366, 1440]) {
    await test.step(`${width}×720`, async () => {
      await resize(page, width, 720);
      await expect(button(page, width === 1024 ? 'Expandir barra lateral' : 'Contraer barra lateral')).toBeVisible();
      await expect(table.getByRole('columnheader', { name: 'Fecha de Actualización', exact: true })).toBeVisible();
      await page.evaluate(async () => { await document.fonts.ready; });

      await expect.soft.poll(() => table.evaluate(el => {
        const issues: string[] = [];
        const pageRoot = document.documentElement;
        const container = el.closest('.p-datatable-table-container');
        if (pageRoot.scrollWidth > pageRoot.clientWidth + 1) issues.push('page scrolls horizontally');
        if (!container || container.scrollWidth > container.clientWidth + 1) issues.push('table scrolls horizontally');

        const sortableHeaders = el.querySelectorAll('th[data-p-sortable-column="true"]');
        if (!sortableHeaders.length) issues.push('no sortable headers found');
        for (const cell of Array.from(sortableHeaders)) {
          const title = cell.querySelector('.p-datatable-column-title');
          const icon = cell.querySelector('.p-datatable-sort-icon');
          if (!title || !icon) {
            issues.push(`${cell.textContent?.trim()}: missing label or sort icon`);
            continue;
          }
          const range = document.createRange();
          range.selectNodeContents(title);
          const parts = [
            { kind: 'label', node: title, rects: Array.from(range.getClientRects()) },
            { kind: 'sort icon', node: icon, rects: [icon.getBoundingClientRect()] },
          ];
          for (const { kind, node, rects } of parts) {
            const boundaries: { left: number; right: number }[] = [cell.getBoundingClientRect()];
            for (let parent: Element | null = node; parent && cell.contains(parent); parent = parent.parentElement) {
              if (parent.clientWidth && getComputedStyle(parent).overflowX !== 'visible') {
                const left = parent.getBoundingClientRect().left + parent.clientLeft;
                boundaries.push({ left, right: left + parent.clientWidth });
              }
            }
            if (getComputedStyle(node).visibility !== 'visible' || !rects.length || rects.some(rect =>
              rect.width <= 0 || rect.height <= 0 || boundaries.some(edge => rect.left < edge.left - 1 || rect.right > edge.right + 1))) {
              issues.push(`${title.textContent?.trim()}: clipped ${kind}`);
            }
          }
        }
        return issues;
      }), { message: `${width}px: sortable labels and icons fit their cells without scrolling` }).toEqual([]);
    });
  }
});
