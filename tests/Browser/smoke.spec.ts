import { expect, test, type Locator, type Page } from '@playwright/test';
import { login } from './helpers';

const createUnit = (page: Page) => page.getByRole('button', { name: /^Agregar unidad de medida$/i });
const unitRow = (page: Page, name: string) => page.getByRole('row').filter({ has: page.getByRole('cell', { name, exact: true }) });
const moreActions = (row: Locator) => row.getByRole('button', { name: /^Más acciones\b/i });
const unitSearch = (page: Page) => page.getByRole('textbox', { name: /Buscar/ }).or(page.getByRole('searchbox', { name: /Buscar/ }));

function isUnitListRequest(page: Page, url: URL) {
  return url.origin === new URL(page.url()).origin && url.pathname === '/measurement-units';
}

test('desktop defaults to all and applies or clears a draft status independently of search', async ({ page }) => {
  await login(page);
  const active = unitRow(page, 'Browser Metre');
  const archived = unitRow(page, 'Browser Archived');
  await expect(active.getByText('Activo', { exact: true })).toBeVisible();
  await expect(archived.getByText('Archivado', { exact: true })).toBeVisible();

  const search = unitSearch(page);
  await search.fill('Browser');
  await expect(page).toHaveURL(/filter=Browser/);
  const filters = page.getByRole('button', { name: /Filtros/ });
  await expect(filters).toHaveText('Filtros');
  const results = page.getByRole('region', { name: 'Unidades de Medida', exact: true });
  await expect.soft.poll(async () => {
    const [area, field, button] = await Promise.all([results.boundingBox(), search.boundingBox(), filters.boundingBox()]);
    return area && field && button
      ? Math.max(Math.abs(field.x - area.x), Math.abs(button.x + button.width - (area.x + area.width))) : Infinity;
  }, { message: 'Desktop search aligns left and labeled Filters aligns right' }).toBeLessThanOrEqual(2);
  const appliedCount = page.getByRole('main').locator('.p-badge').filter({ hasText: /^\d+$/ });
  await expect(appliedCount).toHaveCount(0);
  await filters.click();
  const status = page.getByRole('combobox', { name: 'Estado' });
  await expect(status).toHaveText('Todos');
  await status.click();
  await page.getByRole('option', { name: 'Activo', exact: true }).click();
  await expect(archived).toBeVisible();
  await expect(appliedCount).toHaveCount(0);
  expect(new URL(page.url()).searchParams.get('status')).toBeNull();
  await page.getByRole('button', { name: 'Aplicar', exact: true }).click();
  await expect(page).toHaveURL(/status=active/);
  await expect(active).toBeVisible();
  await expect(archived).toHaveCount(0);
  await expect(appliedCount).toHaveText('1');

  await page.reload();
  await expect(search).toHaveValue('Browser');
  await expect(archived).toHaveCount(0);
  await filters.click();
  await page.getByRole('button', { name: 'Limpiar', exact: true }).click();
  await expect(status).toHaveText('Todos');
  await expect(page).toHaveURL(/status=active/);
  await expect(appliedCount).toHaveText('1');
  await page.getByRole('button', { name: 'Aplicar', exact: true }).click();
  await expect(search).toHaveValue('Browser');
  await expect(archived).toBeVisible();
  await expect(appliedCount).toHaveCount(0);
  await expect(page).toHaveURL(url => url.searchParams.get('filter') === 'Browser' && !url.searchParams.has('status'));
});

test('keeps server sort, page size and navigation in the applied query', async ({ page }) => {
  await login(page);
  await page.goto('/measurement-units?filter=Browser&per_page=1&order_by=name&order_direction=desc');
  const table = page.getByRole('table');
  await expect(table.getByRole('columnheader', { name: 'Nombre', exact: true })).toHaveAttribute('aria-sort', 'descending');
  await expect(unitRow(page, 'Browser Metre')).toBeVisible();
  await expect(unitRow(page, 'Browser Archived')).toHaveCount(0);
  await page.getByRole('button', { name: /^(?:Siguiente|Página siguiente|Siguiente página|Next Page)$/i }).click();
  await expect(page).toHaveURL(url => url.searchParams.get('page') === '2' && url.searchParams.get('per_page') === '1'
    && url.searchParams.get('order_direction') === 'desc');
  await expect(unitRow(page, 'Browser Archived')).toBeVisible();
  await expect(unitRow(page, 'Browser Metre')).toHaveCount(0);

  const pageSize = page.getByRole('navigation', { name: 'Paginación' }).getByRole('combobox', { name: 'Por página' });
  await pageSize.click();
  await page.getByRole('option', { name: '10', exact: true }).click();
  await expect(page).toHaveURL(url => url.searchParams.get('per_page') === '10' && url.searchParams.get('filter') === 'Browser'
    && url.searchParams.get('order_direction') === 'desc' && !url.searchParams.has('page'));
  await expect(table.getByRole('columnheader', { name: 'Nombre', exact: true })).toHaveAttribute('aria-sort', 'descending');
  await expect(unitRow(page, 'Browser Metre')).toBeVisible();
  await expect(unitRow(page, 'Browser Archived')).toBeVisible();
  const pagination = page.getByRole('navigation', { name: 'Paginación' });
  await expect(pagination.getByText('Mostrando 1–2 de 2', { exact: true })).toBeVisible();
  await expect(pagination.getByRole('button', { name: /^(?:Siguiente|Página siguiente|Siguiente página|Next Page)$/i })).toBeDisabled();
});

test('shows filtered recovery separately from a failed list update and retries the same query', async ({ page }) => {
  await login(page);
  const search = unitSearch(page);
  const query = 'Unmatched VIS-02';
  let release!: () => void;
  const pending = new Promise<void>(resolve => { release = resolve; });
  await page.route(url => isUnitListRequest(page, url) && url.searchParams.get('filter') === query, async route => {
    await pending;
    await route.abort('failed');
  }, { times: 1 });
  try {
    await Promise.all([
      page.waitForRequest(req => isUnitListRequest(page, new URL(req.url())) && new URL(req.url()).searchParams.get('filter') === query),
      search.fill(query),
    ]);
    await expect(page.getByRole('status').filter({ hasText: /Cargando|Actualizando/i })).toBeVisible();
    await expect(unitRow(page, 'Browser Metre')).toBeVisible();
  } finally {
    release();
  }
  const retry = page.getByRole('button', { name: 'Reintentar', exact: true });
  await expect(retry).toBeVisible();
  await expect(unitRow(page, 'Browser Metre')).toHaveCount(0);
  await expect(search).toHaveValue(query);
  await retry.click();
  await expect(page).toHaveURL(url => url.searchParams.get('filter') === query);
  await expect(page.getByText('No se encontraron resultados', { exact: true })).toBeVisible();
  await expect(retry).toBeHidden();
  await page.getByRole('button', { name: /Limpiar búsqueda/ }).click();
  await expect(search).toHaveValue('');
  await expect(unitRow(page, 'Browser Metre')).toBeVisible();
});

test('offers creation when the catalog is empty rather than showing search recovery', async ({ page }) => {
  await login(page);
  const search = unitSearch(page);
  await search.fill('Unmatched empty-state check');
  await expect(page.getByText('No se encontraron resultados', { exact: true })).toBeVisible();

  // A genuinely empty catalog cannot coexist with the shared seed; keep the real
  // authenticated Inertia response and replace only the empty list and its totals.
  await page.route(url => isUnitListRequest(page, url) && !url.searchParams.get('filter'), async route => {
    expect(route.request().headers()['x-inertia']).toBe('true');
    const response = await route.fetch();
    const inertia = await response.json();
    inertia.props.measurementUnits = { data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } };
    await route.fulfill({ response, json: inertia });
  }, { times: 1 });
  await page.getByRole('button', { name: /Limpiar búsqueda/ }).click();
  const empty = page.getByText('No se encontraron unidades de medida', { exact: true });
  await expect(empty).toBeVisible();
  await expect(page.getByText('No se encontraron resultados', { exact: true })).toHaveCount(0);
  const create = page.locator('.p-card').filter({ has: empty }).getByRole('button', { name: /^Agregar unidad de medida$/i });
  await create.click();
  await expect(page.getByRole('dialog').getByRole('textbox', { name: /Nombre/ })).toBeFocused();
});

test.describe('touch', () => {
  test.use({ isMobile: true, hasTouch: true, viewport: { width: 390, height: 844 } });

  test('mobile dark mode shows stacked results and a touch-accessible editor', async ({ page }) => {
    await login(page);
    await page.goto('/measurement-units?filter=Browser');
    await expect(page.locator('html')).toHaveClass(/app-dark/);
    const main = page.getByRole('main');
    await expect(main.getByRole('heading', { name: 'Unidades de Medida', exact: true })).toBeVisible();
    await expect(main.getByRole('table')).toHaveCount(0);
    for (const fact of ['Browser Metre', 'BM', 'Activo', 'Browser Archived', 'BA', 'Archivado']) {
      await expect(main.getByText(fact, { exact: true })).toBeVisible();
    }
    const edit = main.getByRole('button', { name: 'Editar', exact: true });
    await expect(edit).toHaveText('');
    await expect(createUnit(page)).toHaveText(/^(?:\+\s*)?Agregar$/i);
    await expect.poll(async () => (await edit.boundingBox())?.height ?? 0).toBeGreaterThanOrEqual(44);
    await expect.poll(async () => (await edit.boundingBox())?.width ?? 0).toBeGreaterThanOrEqual(44);
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    await createUnit(page).tap();
    await expect(page.getByRole('dialog').getByRole('textbox', { name: /Nombre/ })).toBeFocused();
  });

  test('compact results center the range above touch-sized navigation when paginated', async ({ page }) => {
    await login(page);
    await page.goto('/measurement-units?filter=Browser&per_page=1');
    const main = page.getByRole('main');
    const range = main.getByText('Mostrando 1–1 de 2', { exact: true });
    const navigation = main.getByRole('navigation', { name: 'Paginación' });
    const next = navigation.getByRole('button', { name: /^(?:Siguiente|Página siguiente|Siguiente página|Next Page)$/i });
    await expect(range).toBeVisible();
    await expect(next).toBeEnabled();
    await expect.soft.poll(() => resultTextOffset(range)).toBeLessThanOrEqual(2);
    const controls = await navigation.getByRole('button').evaluateAll(buttons => buttons.map(button => {
      const { left, right, top, width, height } = button.getBoundingClientRect();
      return { left, right, top, width, height };
    }).filter(button => button.width && button.height));
    expect(controls.length).toBeGreaterThan(0);
    const bounds = (await range.boundingBox())!;
    const controlsCenter = (Math.min(...controls.map(button => button.left)) + Math.max(...controls.map(button => button.right))) / 2;
    const results = (await main.getByRole('region', { name: 'Unidades de Medida', exact: true }).boundingBox())!;
    expect.soft(Math.abs(controlsCenter - (results.x + results.width / 2))).toBeLessThanOrEqual(2);
    expect.soft(Math.min(...controls.map(button => Math.min(button.width, button.height)))).toBeGreaterThanOrEqual(44);
    expect.soft(Math.min(...controls.map(button => button.top))).toBeGreaterThanOrEqual(bounds.y + bounds.height - 1);

    await next.tap();
    await expect(page).toHaveURL(url => url.searchParams.get('page') === '2' && url.searchParams.get('per_page') === '1'
      && url.searchParams.get('filter') === 'Browser');
    await expect(main.getByText('Mostrando 2–2 de 2', { exact: true })).toBeVisible();
    await expect(main.getByText('Browser Metre', { exact: true })).toBeVisible();
    await expect(main.getByText('Browser Archived', { exact: true })).toHaveCount(0);
  });

  test('compact row titles and primary and secondary actions share a vertical center', async ({ page }) => {
    await login(page);
    await page.goto('/measurement-units?filter=Browser');
    for (const [name, primary] of [['Browser Metre', 'Editar'], ['Browser Archived', 'Restaurar']]) {
      const title = page.getByRole('heading', { name, exact: true });
      const row = page.getByRole('listitem').filter({ has: title });
      await expect(title).toBeVisible();
      await expect.soft(title).toHaveCSS('margin-bottom', '0px');
      const controls = [row.getByRole('button', { name: primary, exact: true })];
      if (primary === 'Editar') controls.push(moreActions(row));
      for (const control of controls) {
        await expect(control).toBeVisible();
        await expect.soft.poll(async () => {
          const heading = (await title.boundingBox())!;
          const button = (await control.boundingBox())!;
          return Math.abs(heading.y + heading.height / 2 - (button.y + button.height / 2));
        }).toBeLessThanOrEqual(2);
      }
    }
  });

  test('compact filter and sort applies once, dismisses drafts and preserves search through reset', async ({ page }) => {
    await login(page);
    const main = page.getByRole('main');
    const search = unitSearch(page);
    const trigger = page.getByRole('button', { name: /^Filtrar y ordenar\b/i });
    const sheet = page.getByRole('dialog').filter({ has: page.getByRole('combobox', { name: 'Estado', exact: true }) });
    const count = page.getByRole('main').locator('.p-badge').filter({ hasText: /^\d+$/ });
    const archived = page.getByText('Browser Archived', { exact: true });
    const navigation = page.getByRole('navigation', { name: 'Paginación' });
    await expect(trigger).toBeVisible();
    await expect.poll(async () => {
      const box = await trigger.boundingBox();
      return Math.min(box?.width ?? 0, box?.height ?? 0);
    }).toBeGreaterThanOrEqual(44);
    const triggerBox = (await trigger.boundingBox())!;
    const searchBox = (await search.boundingBox())!;
    expect(triggerBox.y).toBeLessThan(searchBox.y + searchBox.height);
    expect(searchBox.y).toBeLessThan(triggerBox.y + triggerBox.height);
    await expect(navigation.getByRole('combobox', { name: /Por página/i })).toHaveCount(0);

    await search.fill('Browser');
    await expect(page).toHaveURL(url => url.searchParams.get('filter') === 'Browser');
    const range = main.getByText('Mostrando 1–2 de 2', { exact: true });
    await expect.soft.poll(async () => await range.isVisible() ? resultTextOffset(range) : Infinity, { message: 'centered compact range: Mostrando 1–2 de 2' }).toBeLessThanOrEqual(2);
    const visits: URL[] = [];
    page.on('request', request => {
      const url = new URL(request.url());
      if (request.method() === 'GET' && request.headers()['x-inertia'] === 'true' && isUnitListRequest(page, url)) visits.push(url);
    });
    const choose = async (name: string | RegExp, option: string | RegExp) => {
      await sheet.getByRole('combobox', { name, exact: typeof name === 'string' }).click();
      await page.getByRole('option', { name: option, exact: typeof option === 'string' }).click();
      await expect(page.getByRole('listbox')).toBeHidden();
    };
    const status = sheet.getByRole('combobox', { name: 'Estado', exact: true });
    const apply = sheet.getByRole('button', { name: 'Aplicar', exact: true });

    await trigger.press('Enter');
    await choose('Estado', 'Activo');
    await expect(status).toHaveText('Activo');
    await expect(count).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(sheet).toBeHidden();
    await expect(trigger).toBeFocused();
    await expect(archived).toBeVisible();
    expect(visits).toHaveLength(0);

    await trigger.press('Enter');
    await expect(status).toHaveText('Todos');
    await choose('Estado', 'Activo');
    await choose('Ordenar por', 'Abreviatura');
    await choose('Dirección', /Descendente|Z\s*[–-]\s*A/i);
    await choose(/Por página|Filas por página/i, '10');
    await expect(archived).toBeVisible();
    expect(visits).toHaveLength(0);
    await apply.press('Enter');
    await expect(sheet).toBeHidden();
    await expect(trigger).toBeFocused();
    await expect(page).toHaveURL(url => url.searchParams.get('filter') === 'Browser' && url.searchParams.get('status') === 'active'
      && url.searchParams.get('order_by') === 'abbreviation' && url.searchParams.get('order_direction') === 'desc'
      && url.searchParams.get('per_page') === '10');
    await expect(archived).toHaveCount(0);
    await expect.soft(main.getByText('Mostrando 1–1 de 1', { exact: true })).toBeVisible();
    await expect(count).toHaveText('1');
    expect(visits).toHaveLength(1);

    await trigger.press('Enter');
    await expect(status).toHaveText('Activo');
    await expect(sheet.getByRole('combobox', { name: 'Ordenar por', exact: true })).toHaveText('Abreviatura');
    await expect(sheet.getByRole('combobox', { name: 'Dirección', exact: true })).toContainText(/Descendente|Z\s*[–-]\s*A/i);
    await expect(sheet.getByRole('combobox', { name: /Por página|Filas por página/i })).toHaveText('10');
    await sheet.getByRole('button', { name: 'Restablecer', exact: true }).click();
    await expect(status).toHaveText('Todos');
    await expect(count).toHaveText('1');
    expect(visits).toHaveLength(1);
    await apply.click();
    await expect(sheet).toBeHidden();
    await expect(page).toHaveURL(url => url.searchParams.get('filter') === 'Browser' && !url.searchParams.has('status')
      && (url.searchParams.get('order_by') ?? 'name') === 'name' && (url.searchParams.get('order_direction') ?? 'asc') === 'asc'
      && (url.searchParams.get('per_page') ?? '20') === '20');
    await expect(search).toHaveValue('Browser');
    await expect(archived).toBeVisible();
    await expect(count).toHaveCount(0);
    expect(visits).toHaveLength(2);
  });

  test('compact secondary actions identify the unit in a sheet before centered delete confirmation', async ({ page }) => {
    await login(page);
    await page.goto('/measurement-units?filter=Browser');
    const active = page.getByRole('listitem').filter({ has: page.getByText('Browser Metre', { exact: true }) });
    const archived = page.getByRole('listitem').filter({ has: page.getByText('Browser Archived', { exact: true }) });
    const more = moreActions(active);
    await expect(more).toHaveAccessibleName(/Más acciones.*(?:Browser Metre|BM)/i);
    await expect(active.getByRole('button', { name: 'Editar', exact: true })).toBeVisible();
    await expect(active.getByRole('button', { name: 'Eliminar', exact: true })).toHaveCount(0);
    await expect(archived.getByRole('button', { name: 'Restaurar', exact: true })).toBeVisible();
    await expect(moreActions(archived)).toHaveCount(0);

    await more.tap();
    const sheet = page.getByRole('dialog').filter({ has: page.getByRole('button', { name: 'Eliminar', exact: true }) });
    await expect(sheet.getByText('Browser Metre', { exact: true })).toBeVisible();
    const info = sheet.getByText('Abreviatura: BM', { exact: true });
    const remove = sheet.getByRole('button', { name: 'Eliminar', exact: true });
    await expect(info).toBeVisible();
    await expect(remove).toBeVisible();
    await expect.soft(remove).toHaveClass(/\bp-button-danger\b/);
    await expect.soft(remove).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await expect.soft.poll(async () => (await remove.boundingBox())?.height ?? 0).toBeGreaterThanOrEqual(48);
    const content = sheet.locator('.p-dialog-content');
    const actionBounds = (await remove.boundingBox())!;
    const infoBounds = (await info.boundingBox())!;
    const geometry = await content.evaluate((element, { action, informationBottom }) => {
      const rect = element.getBoundingClientRect();
      const style = getComputedStyle(element);
      const left = rect.left + parseFloat(style.borderLeftWidth) + parseFloat(style.paddingLeft);
      const right = rect.right - parseFloat(style.borderRightWidth) - parseFloat(style.paddingRight);
      const between = (y: number) => y - informationBottom >= 15 && action.y - y >= 15;
      const spacedDivider = Array.from(element.querySelectorAll('*')).some(child => {
        const bounds = child.getBoundingClientRect();
        if (bounds.width < (right - left) / 2) return false;
        const css = getComputedStyle(child);
        const border = (width: string, style: string) => parseFloat(width) > 0 && !['none', 'hidden'].includes(style);
        return (child.matches('hr,[role="separator"]') && bounds.height > 0 && between(bounds.top))
          || (border(css.borderTopWidth, css.borderTopStyle) && between(bounds.top))
          || (border(css.borderBottomWidth, css.borderBottomStyle) && between(bounds.bottom));
      });
      return { edgeError: Math.max(Math.abs(action.x - left), Math.abs(action.x + action.width - right)), spacedDivider };
    }, { action: actionBounds, informationBottom: infoBounds.y + infoBounds.height });
    expect.soft(geometry.edgeError, 'Delete spans the sheet content width').toBeLessThanOrEqual(1);
    expect.soft(geometry.spacedDivider, 'Visible divider with approximately 16px on each side').toBe(true);
    await remove.tap();
    await expect(sheet).toBeHidden();
    const confirmation = page.getByRole('alertdialog');
    await expect.soft(confirmation).toHaveAccessibleName('Eliminar');
    await expect(confirmation.getByText('Browser Metre', { exact: true })).toBeVisible();
    await expect(confirmation.getByText('Abreviatura: BM', { exact: true })).toBeVisible();
    await expect(confirmation.getByText('¿Estás seguro de que deseas eliminar esta unidad de medida?', { exact: true })).toBeVisible();
    await expect(confirmation.getByText('La unidad pasará a la lista de archivadas.', { exact: true })).toBeVisible();
    const commit = confirmation.getByRole('button', { name: 'Eliminar', exact: true });
    await expect.soft(commit).toHaveClass(/\bp-button-danger\b/);
    await expect.soft(commit).not.toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await expect.poll(() => confirmation.evaluate(dialog => {
      const { top, height } = dialog.getBoundingClientRect();
      return Math.abs(top + height / 2 - window.innerHeight / 2);
    })).toBeLessThanOrEqual(8);
    const cancel = confirmation.getByRole('button', { name: 'Cancelar', exact: true });
    await expect(cancel).toBeFocused();
    await cancel.tap();
    await expect(confirmation).toBeHidden();
    await expect(more).toBeFocused();
    await expect(active.getByText('Activo', { exact: true })).toBeVisible();
  });
});

async function resultTextOffset(label: Locator) {
  return label.evaluate(element => {
    const resultSection = element.closest('section')!.getBoundingClientRect();
    const range = document.createRange();
    range.selectNodeContents(element);
    const text = range.getBoundingClientRect();
    return Math.abs(text.left + text.width / 2 - (resultSection.left + resultSection.width / 2));
  });
}

for (const width of [1280, 390]) {
  test(`${width}px retains named, tooltip-labelled, touch-sized direct action icons and confirms Restore`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await login(page);
    await page.goto('/measurement-units?filter=Browser');
    const main = page.getByRole('main');
    const directActions = width === 1280 ? ['Editar', 'Eliminar', 'Restaurar'] : ['Editar', 'Restaurar'];
    for (const name of directActions) {
      const action = main.getByRole('button', { name, exact: true });
      await expect(action).toBeVisible();
      await expect.soft(action).toHaveText('');
      await expect.soft.poll(async () => {
        const box = await action.boundingBox();
        return Math.min(box?.width ?? 0, box?.height ?? 0);
      }).toBeGreaterThanOrEqual(44);
      await action.hover();
      const tooltip = page.getByRole('tooltip').filter({ hasText: new RegExp(`^${name}$`) });
      await expect(tooltip).toBeVisible();
      await page.mouse.move(0, 0);
      await expect(tooltip).toBeHidden();
    }
    const restore = main.getByRole('button', { name: 'Restaurar', exact: true });
    await restore.press('Enter');
    const confirmation = page.getByRole('alertdialog');
    await expect.soft(confirmation).toHaveAccessibleName('Restaurar');
    await expect(confirmation.getByText('Browser Archived', { exact: true })).toBeVisible();
    await expect(confirmation.getByText('Abreviatura: BA', { exact: true })).toBeVisible();
    await expect(confirmation.getByText('¿Estás seguro de que deseas restaurar esta unidad de medida?', { exact: true })).toBeVisible();
    await expect(confirmation.getByText('La unidad volverá a la lista de activas.', { exact: true })).toBeVisible();
    await expect.soft(confirmation.getByRole('button', { name: 'Restaurar', exact: true })).toBeVisible();
    await confirmation.getByRole('button', { name: 'Cancelar', exact: true }).press('Enter');
    await expect(confirmation).toBeHidden();
    await expect(restore).toBeFocused();
  });
}

async function dialogSurfaceContrast(control: Locator, property: 'outline-color' | 'border-top-color' | 'color') {
  return control.evaluate((element, colorProperty) => {
    const dialog = element.closest('[role=dialog]')!;
    const surface = getComputedStyle(dialog).backgroundColor;
    const color = getComputedStyle(element).getPropertyValue(colorProperty);
    // Resolve rendered CSS colors to sRGB, compositing any transparency over the dialog.
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 1;
    const pixel = canvas.getContext('2d')!;
    const luminance = () => {
      const [r, g, b] = Array.from(pixel.getImageData(0, 0, 1, 1).data.slice(0, 3), (channel) => {
        const srgb = channel / 255;
        return srgb <= 0.04045 ? srgb / 12.92 : ((srgb + 0.055) / 1.055) ** 2.4;
      });
      return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    };
    pixel.fillStyle = surface;
    pixel.fillRect(0, 0, 1, 1);
    const adjacent = luminance();
    pixel.fillStyle = color;
    pixel.fillRect(0, 0, 1, 1);
    const indicator = luminance();
    return (Math.max(indicator, adjacent) + 0.05) / (Math.min(indicator, adjacent) + 0.05);
  }, property);
}

test('reflows the workspace across representative widths without clipping the results', async ({ page }) => {
  await login(page);
  await page.goto('/measurement-units?filter=Browser');
  const main = page.getByRole('main');
  const results = main.locator('.p-card').filter({ has: page.getByText('Browser Metre', { exact: true }) });
  for (const [width, height] of [[1280, 900], [1024, 768], [768, 1024], [320, 800]]) {
    await test.step(`${width} × ${height}`, async () => {
      await page.setViewportSize({ width, height });
      await expect(main.getByRole('heading', { name: 'Unidades de Medida', exact: true })).toBeVisible();
      for (const name of ['Editar', 'Restaurar']) {
        const action = results.getByRole('button', { name, exact: true });
        await expect(action).toBeVisible();
        await expect.poll(() => action.evaluate(element => {
          const { left, right } = element.getBoundingClientRect();
          return left >= 0 && right <= window.innerWidth;
        })).toBe(true);
      }
      await expect.poll(() => results.evaluate(element => ({
        cardFits: element.scrollWidth <= element.clientWidth + 1,
        pageFits: document.documentElement.scrollWidth <= window.innerWidth,
      }))).toEqual({ cardFits: true, pageFits: true });
    });
  }
});

test('keeps required fields, keyboard focus and validation feedback accessible in the editor', async ({ page }) => {
  await login(page);
  const create = createUnit(page);
  await expect(create).toHaveText(/^(?:\+\s*)?Agregar$/i);
  await create.press('Enter');
  const dialog = page.getByRole('dialog', { name: /Unidad de Medida/i });
  const name = dialog.getByRole('textbox', { name: /Nombre/ });
  const abbreviation = dialog.getByRole('textbox', { name: /Abreviatura/ });
  await expect(dialog.getByRole('textbox')).toHaveCount(2);
  await expect(name).toBeFocused();
  for (const field of [name, abbreviation]) {
    await expect.poll(() => field.evaluate(element => element.hasAttribute('required') || element.getAttribute('aria-required') === 'true')).toBe(true);
  }
  await expect(abbreviation).toHaveAccessibleDescription(/Forma corta/);
  const help = dialog.getByText('Forma corta (ej. kg, ltr, pcs)', { exact: true });
  await expect.poll(() => dialogSurfaceContrast(help, 'color')).toBeGreaterThanOrEqual(4.5);

  await abbreviation.fill('VIS02');
  await dialog.getByRole('button', { name: 'Guardar', exact: true }).click();
  await expect(name).toBeFocused();
  await expect(name).toHaveAttribute('aria-invalid', 'true');
  await expect(name).toHaveAccessibleDescription(/El nombre es requerido/);
  await expect(abbreviation).toHaveValue('VIS02');
  await dialog.getByRole('button', { name: 'Cancelar', exact: true }).press('Enter');
  await expect(dialog).toBeHidden();
  await expect(create).toBeFocused();
});

test('creates once while saving, then edits, archives and restores a synthetic unit', async ({ page }) => {
  await login(page);
  const label = 'VIS-02 unit lifecycle';
  await createUnit(page).click();
  const editor = page.getByRole('dialog');
  const name = editor.getByRole('textbox', { name: /Nombre/ });
  const abbreviation = editor.getByRole('textbox', { name: /Abreviatura/ });
  const save = editor.getByRole('button', { name: 'Guardar', exact: true });
  await name.fill(label);
  await abbreviation.fill('V02');

  let release!: () => void;
  const pending = new Promise<void>(resolve => { release = resolve; });
  let creates = 0;
  const matches = (url: URL) => isUnitListRequest(page, url);
  await page.route(matches, async route => {
    if (route.request().method() !== 'POST') return route.fallback();
    creates++;
    await pending;
    await route.fallback();
  });
  try {
    await save.click();
    await expect.poll(() => creates).toBe(1);
    await expect(save).toBeDisabled();
    await name.press('Control+Enter');
  } finally {
    release();
  }
  await expect(editor).toBeHidden();
  await page.unroute(matches);
  expect(creates).toBe(1);

  const row = unitRow(page, label);
  await expect(row).toHaveCount(1);
  await expect(row.getByRole('cell', { name: 'V02', exact: true })).toBeVisible();
  await row.getByRole('button', { name: 'Editar', exact: true }).click();
  await expect(name).toHaveValue(label);
  await expect(abbreviation).toHaveValue('V02');
  await abbreviation.fill('V02E');
  await save.click();
  await expect(editor).toBeHidden();
  await expect(row.getByRole('cell', { name: 'V02E', exact: true })).toBeVisible();

  const remove = row.getByRole('button', { name: 'Eliminar', exact: true });
  await expect(remove).toBeVisible();
  await remove.press('Enter');
  const confirm = page.getByRole('alertdialog');
  await expect(confirm).toHaveAccessibleName('Eliminar');
  await expect(confirm.getByText('¿Estás seguro de que deseas eliminar esta unidad de medida?', { exact: true })).toBeVisible();
  await expect(confirm.getByText('La unidad pasará a la lista de archivadas.', { exact: true })).toBeVisible();
  await expect(confirm.getByText(label, { exact: true })).toBeVisible();
  await expect(confirm.getByText('Abreviatura: V02E', { exact: true })).toBeVisible();
  await expect(confirm.getByRole('button', { name: 'Cancelar', exact: true })).toBeFocused();
  await confirm.getByRole('button', { name: 'Cancelar', exact: true }).press('Enter');
  await expect(confirm).toBeHidden();
  await expect(remove).toBeFocused();
  await expect(row.getByText('Activo', { exact: true })).toBeVisible();
  await remove.click();
  await confirm.getByRole('button', { name: 'Eliminar', exact: true }).click();
  await expect(row.getByText('Archivado', { exact: true })).toBeVisible();
  await expect(row.getByRole('button', { name: 'Editar', exact: true })).toHaveCount(0);

  await row.getByRole('button', { name: 'Restaurar', exact: true }).click();
  await expect(confirm).toHaveAccessibleName('Restaurar');
  await expect(confirm.getByText('¿Estás seguro de que deseas restaurar esta unidad de medida?', { exact: true })).toBeVisible();
  await confirm.getByRole('button', { name: 'Restaurar', exact: true }).click();
  await expect(row.getByText('Activo', { exact: true })).toBeVisible();
  await expect(row.getByRole('button', { name: 'Restaurar', exact: true })).toHaveCount(0);
});

const themes = [
  { name: 'light', normal: 'rgb(0, 83, 155)', hover: 'rgb(0, 61, 116)', pressed: 'rgb(0, 45, 87)', text: 'rgb(255, 255, 255)', boundary: 'rgb(138, 138, 147)', separator: 'rgb(212, 212, 216)' },
  { name: 'dark', normal: 'rgb(79, 141, 188)', hover: 'rgb(146, 184, 218)', pressed: 'rgb(205, 220, 238)', text: 'rgb(24, 24, 27)', boundary: 'rgb(113, 113, 122)', separator: 'rgb(63, 63, 70)' },
];

for (const theme of themes) {
  test.describe(`${theme.name} Aura`, () => {
    test.beforeEach(async ({ page }) => {
      await login(page);
      const root = page.locator('html');
      await expect(root).toHaveClass(/\bapp-dark\b/);
      // Exercise the CSS mode without changing the shared fixture user's preference.
      if (theme.name === 'light') {
        await root.evaluate((element) => element.classList.remove('app-dark'));
        await expect(root).not.toHaveClass(/\bapp-dark\b/);
      }
    });

    test('renders solid primary normal, hover, pressed and keyboard-focus states', async ({ page }) => {
      await createUnit(page).click();
      const dialog = page.getByRole('dialog');
      const save = dialog.getByRole('button', { name: 'Guardar' });
      const colors = expect.configure({ soft: true, timeout: 1500 });
      const renderedColors = (state: string, background: string) => colors.poll(() => save.evaluate((element) => {
        const style = getComputedStyle(element);
        return { background: style.backgroundColor, text: style.color };
      }), { message: `${state} primary colors` }).toEqual({ background, text: theme.text });

      await page.mouse.move(0, 0);
      await renderedColors('normal', theme.normal);
      await save.hover();
      await renderedColors('hover', theme.hover);
      await page.mouse.down();
      try {
        await renderedColors('pressed', theme.pressed);
      } finally {
        // Release off the button so testing :active cannot submit the form.
        await page.mouse.move(0, 0);
        await page.mouse.up();
      }

      await dialog.getByRole('textbox', { name: /Abreviatura/ }).press('Tab');
      await expect(dialog.getByRole('button', { name: 'Cancelar' })).toBeFocused();
      await page.keyboard.press('Tab');
      await expect(save).toBeFocused();
      await expect(dialog.locator('button:focus-visible')).toHaveText('Guardar');
      await renderedColors('focused', theme.normal);
      await expect(save).toHaveCSS('outline-style', 'solid');
      await expect.poll(() => save.evaluate((element) => parseFloat(getComputedStyle(element).outlineWidth))).toBeGreaterThan(0);
      await expect.poll(() => dialogSurfaceContrast(save, 'outline-color')).toBeGreaterThanOrEqual(3);
    });

    test('VIS-02 S16: desktop Delete is neutral at rest and red on hover and keyboard focus', async ({ page }) => {
      const row = unitRow(page, 'Browser Metre');
      const edit = row.getByRole('button', { name: 'Editar', exact: true });
      const remove = row.getByRole('button', { name: 'Eliminar', exact: true });
      const rendered = (button: Locator) => button.evaluate(async element => {
        await Promise.all(element.getAnimations({ subtree: true }).filter(animation => animation instanceof CSSTransition)
          .map(animation => animation.finished.catch(() => undefined)));
        const style = getComputedStyle(element);
        const icon = getComputedStyle(element.querySelector('.p-button-icon') ?? element).color;
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 1;
        const pixel = canvas.getContext('2d')!;
        const channels = (color: string) => {
          pixel.clearRect(0, 0, 1, 1);
          pixel.fillStyle = color;
          pixel.fillRect(0, 0, 1, 1);
          return pixel.getImageData(0, 0, 1, 1).data;
        };
        const redStrength = (color: string) => {
          const [red, green, blue, alpha] = channels(color);
          return (red - Math.max(green, blue)) * alpha / 255;
        };
        return {
          icon, background: style.backgroundColor, foregroundRed: redStrength(icon), backgroundRed: redStrength(style.backgroundColor),
          visibleOutline: !['none', 'hidden'].includes(style.outlineStyle) && parseFloat(style.outlineWidth) > 0 && channels(style.outlineColor)[3] > 0,
          shadow: style.boxShadow,
        };
      });

      await page.mouse.move(0, 0);
      await expect(remove).toHaveClass(/\bp-button-danger\b/);
      const neutral = await rendered(edit);
      const rest = await rendered(remove);
      expect.soft({ icon: rest.icon, background: rest.background }, 'Delete matches Edit at rest').toEqual({ icon: neutral.icon, background: neutral.background });

      await remove.hover();
      await expect.soft.poll(async () => {
        const hover = await rendered(remove);
        return hover.foregroundRed > 0 && hover.backgroundRed > 0 && hover.backgroundRed < hover.foregroundRed;
      }, { message: 'Hover uses a red icon with a subtler red background' }).toBe(true);

      await page.mouse.move(0, 0);
      await edit.press('Tab');
      await expect(remove.and(page.locator(':focus-visible'))).toBeFocused();
      await expect.soft.poll(async () => (await rendered(remove)).foregroundRed, { message: 'Keyboard focus uses a red icon' }).toBeGreaterThan(0);
      await expect.soft.poll(async () => {
        const focus = await rendered(remove);
        return focus.visibleOutline || (focus.shadow !== 'none' && focus.shadow !== rest.shadow);
      }, { message: 'Keyboard focus draws a visible ring' }).toBe(true);
    });

    test('distinguishes the editable field boundary from the card separator', async ({ page }) => {
      const card = page.locator('.p-card').filter({ has: page.getByRole('table') });
      await expect.soft(card).toHaveCSS('border-top-color', theme.separator);
      await createUnit(page).click();
      const dialog = page.getByRole('dialog');
      const field = dialog.getByRole('textbox', { name: /Abreviatura/ });
      await expect(field).toBeEditable();
      await expect.soft(field).toHaveCSS('border-top-color', theme.boundary);
      await expect(field).toHaveCSS('border-top-style', 'solid');
      await expect.poll(() => field.evaluate((element) => parseFloat(getComputedStyle(element).borderTopWidth))).toBeGreaterThan(0);
      await expect.poll(() => dialogSurfaceContrast(field, 'border-top-color')).toBeGreaterThanOrEqual(3);
    });
  });
}

test('renders the locally loaded Atkinson face in the admin heading', async ({ page, context }) => {
  await login(page);
  await expect(page.getByRole('heading', { name: 'Unidades de Medida' })).toBeVisible();
  const loadedWeights = await page.evaluate(async () => {
    const family = 'Atkinson Hyperlegible Next';
    return Promise.all([400, 500, 600, 700].map(async weight => {
      const faces = await document.fonts.load(`${weight} 16px "${family}"`, 'Áñü Il1 O0 0123456789');
      return faces.some(face => face.family.replace(/^['"]|['"]$/g, '') === family && face.status === 'loaded');
    }));
  });
  expect(loadedWeights).toEqual([true, true, true, true]);

  // The login helper blocks external resources; CDP proves the page used the webfont,
  // not just that CSS declared it or that FontFaceSet accepted a fallback.
  const session = await context.newCDPSession(page);
  try {
    await session.send('DOM.enable');
    await session.send('CSS.enable');
    const { root } = await session.send('DOM.getDocument');
    const { nodeId } = await session.send('DOM.querySelector', { nodeId: root.nodeId, selector: '.layout-main :is(h1, h2)' });
    const { fonts } = await session.send('CSS.getPlatformFontsForNode', { nodeId });
    expect(fonts.filter(font => font.glyphCount > 0)).toEqual([
      expect.objectContaining({ familyName: expect.stringMatching(/^Atkinson Hyperlegible Next/), isCustomFont: true }),
    ]);
  } finally {
    await session.detach();
  }
});

test('uses admin control and row density with a flat card and rounded dialog', async ({ page }) => {
  await login(page);
  const card = page.locator('.p-card').filter({ has: page.getByRole('table') });
  const search = unitSearch(page);
  const filters = page.getByRole('button', { name: /Filtros/ });
  const row = card.getByRole('row').filter({ hasText: 'Browser Metre' });
  const layout = expect.configure({ soft: true, timeout: 1500 });
  for (const control of [search, filters]) {
    await layout.poll(async () => (await control.boundingBox({ timeout: 1000 }))?.height ?? 0).toBeGreaterThanOrEqual(44);
    await layout(control).toHaveCSS('border-radius', '6px');
  }
  await layout.poll(async () => (await row.boundingBox({ timeout: 1000 }))?.height ?? 0).toBeGreaterThanOrEqual(48);
  await layout(card).toHaveCSS('border-width', '1px');
  await layout(card).toHaveCSS('border-style', 'solid');
  await layout(card).toHaveCSS('border-radius', '8px');
  await layout(card).toHaveCSS('box-shadow', 'none');
  await layout(card.locator('.p-card-body')).toHaveCSS('padding', '16px');

  await createUnit(page).click();
  await expect(page.getByRole('dialog')).toHaveCSS('border-radius', '12px');
});

test('shows one real admin save notification at the top center of the viewport', async ({ page }) => {
  await login(page);
  const row = page.getByRole('row').filter({ hasText: 'Browser Metre' });
  await row.getByRole('button', { name: 'Editar', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog.getByRole('textbox', { name: /Nombre/ })).toHaveValue('Browser Metre');
  await expect(dialog.getByRole('textbox', { name: /Abreviatura/ })).toHaveValue('BM');
  await dialog.getByRole('button', { name: 'Guardar' }).click();
  const detail = page.getByText('Unidad de Medida actualizada exitosamente', { exact: true });
  await expect(detail).toHaveCount(1);
  await expect(detail).toBeVisible();
  const toast = page.locator('.p-toast').filter({ has: detail });
  await expect(toast).toHaveCSS('position', 'fixed');
  await expect.poll(() => toast.evaluate((element) => {
    const { left, top, width } = element.getBoundingClientRect();
    return { centered: Math.abs(left + width / 2 - window.innerWidth / 2) <= 1, top: top >= 0 && top < window.innerHeight / 4 };
  }), { timeout: 1000 }).toEqual({ centered: true, top: true });
  await expect(toast).toHaveClass(/\bp-toast-top-center\b/);
  await expect(dialog).toBeHidden();
  await expect(row).toBeVisible();
});

test('keeps the Products empty-state action available to the seeded admin', async ({ page }) => {
  await login(page);
  await page.goto('/products');
  await expect(page.getByRole('heading', { name: 'Productos', exact: true })).toBeVisible();
  const card = page.locator('.p-card').filter({ hasText: 'No se encontraron productos' });
  await expect(card.getByText('No se encontraron productos', { exact: true })).toBeVisible();
  await expect(card.getByRole('button', { name: 'Agregar Producto' })).toBeEnabled();
});

test('renders the no-register POS dialog and shift bar at 390px', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page);
  await page.goto('/pos');
  const bar = page.getByRole('banner', { name: 'Punto de Venta' });
  await expect(bar.getByText('Sin turno', { exact: true })).toBeVisible();
  const dialog = page.getByRole('dialog', { name: 'Seleccionar Caja' });
  await expect(dialog.getByRole('heading', { name: 'No hay cajas disponibles' })).toBeVisible();
  const openShift = dialog.getByRole('button', { name: 'Abrir Turno' });
  await expect(openShift).toBeVisible();
  await expect(openShift).toBeDisabled();
});

test('wide rows show only their direct actions and return focus on Escape from Delete confirmation', async ({ page }) => {
  await login(page);
  await page.goto('/measurement-units?filter=Browser');
  const archived = unitRow(page, 'Browser Archived');
  const active = unitRow(page, 'Browser Metre');
  const remove = active.getByRole('button', { name: 'Eliminar', exact: true });
  await expect.soft(archived.getByRole('button')).toHaveCount(1);
  await expect(archived.getByRole('button', { name: 'Restaurar', exact: true })).toBeVisible();
  await expect.soft(active.getByRole('button')).toHaveCount(2);
  await expect(active.getByRole('button', { name: 'Editar', exact: true })).toBeVisible();
  await expect.soft(moreActions(active)).toHaveCount(0);
  await expect(remove).toBeVisible();
  await remove.press('Enter');
  const confirmation = page.getByRole('alertdialog');
  await expect(confirmation.getByText('Browser Metre', { exact: true })).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(confirmation).toBeHidden();
  await expect(remove).toBeFocused();
  await expect(active.getByText('Activo', { exact: true })).toBeVisible();
});

test('preserves the Inertia login’s Navy primary button and Lato styling', async ({ page }) => {
  await page.route('**/*', async (route) => {
    const url = new URL(route.request().url());
    if (url.origin === 'http://127.0.0.1:31847') await route.continue();
    else await route.abort();
  });
  await page.goto('/login');
  const signIn = page.getByRole('button', { name: 'Iniciar Sesión' });
  await expect(signIn).toBeVisible();
  await expect(signIn).toHaveCSS('background-color', 'rgb(0, 83, 155)');
  await expect(page.locator('body')).toHaveCSS('font-family', /^"?Lato"?, sans-serif$/);
});

test('VIS-02 review: Escape dismisses the keyboard status draft and returns focus', async ({ page }) => {
  await login(page);
  const filters = page.getByRole('button', { name: 'Filtros', exact: true });
  const popover = page.getByRole('dialog', { name: 'Filtros', exact: true });
  const status = popover.getByRole('combobox', { name: 'Estado', exact: true });
  const listbox = page.getByRole('listbox');

  await filters.press('Enter');
  await status.press('Enter');
  await expect(listbox).toBeVisible();
  await page.keyboard.press('ArrowDown');
  await page.keyboard.press('Enter');
  await expect(listbox).toBeHidden();
  await expect(status).toHaveText('Activo');

  await page.keyboard.press('Escape');
  await expect.soft(popover).toBeHidden();
  await expect.soft(filters).toBeFocused();
  await expect(page).toHaveURL(url => !url.searchParams.has('status'));
  await expect(unitRow(page, 'Browser Archived')).toBeVisible();
});

test('VIS-02 review: a server duplicate keeps the editor open with an accessible focused error', async ({ page }) => {
  await login(page);
  await createUnit(page).click();
  const dialog = page.getByRole('dialog', { name: 'Unidad de Medida', exact: true });
  const name = dialog.getByRole('textbox', { name: 'Nombre', exact: true });
  const abbreviation = dialog.getByRole('textbox', { name: 'Abreviatura', exact: true });
  const save = dialog.getByRole('button', { name: 'Guardar', exact: true });
  await name.fill('Browser Metre');
  await abbreviation.fill('V02DUP');

  await Promise.all([
    page.waitForResponse(response => response.request().method() === 'POST' && isUnitListRequest(page, new URL(response.url()))),
    save.click(),
  ]);

  await expect(name).toHaveAttribute('aria-invalid', 'true');
  await expect(name).toHaveAccessibleDescription(/name has already been taken|nombre ya ha sido tomado/i);
  await expect(dialog).toBeVisible();
  await expect(name).toHaveValue('Browser Metre');
  await expect(abbreviation).toHaveValue('V02DUP');
  await expect.soft(name).toBeFocused();
  await expect(save).toBeEnabled();
});

test('VIS-02 round two review: wide Restore fits within its own control and table cell', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page);
  const restoreButton = page.getByRole('button', { name: 'Restaurar', exact: true });
  const actionCell = unitRow(page, 'Browser Archived').getByRole('cell').filter({ has: restoreButton });
  const restore = actionCell.getByRole('button', { name: 'Restaurar', exact: true });
  await expect(restore).toBeVisible();
  await expect.soft.poll(() => restore.evaluate(element => element.scrollWidth - element.clientWidth), { message: 'Restore button overflow' }).toBeLessThanOrEqual(1);
  await expect.soft.poll(() => actionCell.evaluate(element => element.scrollWidth - element.clientWidth), { message: 'Restore cell overflow' }).toBeLessThanOrEqual(1);
});

test('VIS-02 round two review: resizing dismisses the wide filter and focuses the compact trigger', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page);
  const status = page.getByRole('combobox', { name: 'Estado', exact: true });
  const overlay = page.getByRole('dialog').filter({ has: status });
  await page.getByRole('button', { name: 'Filtros', exact: true }).press('Enter');
  await expect(overlay).toBeVisible();
  await expect(status).toBeFocused();

  await page.setViewportSize({ width: 390, height: 844 });
  const compactTrigger = page.getByRole('button', { name: /^Filtrar y ordenar\b/i });
  await expect(compactTrigger).toBeVisible();
  await expect.soft(overlay).toBeHidden();
  await expect.soft(compactTrigger).toBeFocused();
});

test('VIS-02 round two review: Escape closes the compact status listbox before the filter sheet', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page);
  const trigger = page.getByRole('button', { name: /^Filtrar y ordenar\b/i });
  const status = page.getByRole('combobox', { name: 'Estado', exact: true });
  const sheet = page.getByRole('dialog').filter({ has: status });
  const listbox = page.getByRole('listbox');
  await trigger.press('Enter');
  await status.press('Enter');
  await expect(listbox).toBeVisible();

  await page.keyboard.press('Escape');
  await expect.soft(listbox).toBeHidden();
  await expect(sheet).toBeVisible();
  await page.keyboard.press('Escape');
  await expect.soft(sheet).toBeHidden();
  await expect.soft(trigger).toBeFocused();
});

for (const width of [1280, 390]) {
  test(`${width}px dismisses the row action overlay when pending search removes the unit`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await login(page);
    const wide = width === 1280;
    const active = wide ? unitRow(page, 'Browser Metre') : page.getByRole('listitem').filter({ hasText: 'Browser Metre' });
    const opener = wide ? active.getByRole('button', { name: 'Eliminar', exact: true }) : moreActions(active);
    const actions = wide ? page.getByRole('alertdialog') : page.getByRole('dialog', { name: 'Browser Metre', exact: true });
    const isArchivedSearch = (url: URL) => isUnitListRequest(page, url) && url.searchParams.get('filter') === 'Archived';
    let release!: () => void;
    const pending = new Promise<void>(resolve => { release = resolve; });
    await page.route(isArchivedSearch, async route => {
      await pending;
      await route.fallback();
    }, { times: 1 });

    try {
      await Promise.all([
        page.waitForRequest(request => request.method() === 'GET' && isArchivedSearch(new URL(request.url()))),
        unitSearch(page).fill('Archived'),
      ]);
      await expect(opener).toBeVisible();
      await opener.click();
      await expect(actions.getByText('Browser Metre', { exact: true })).toBeVisible();
    } finally {
      release();
    }

    await expect(page).toHaveURL(isArchivedSearch);
    await expect(active).toHaveCount(0);
    await expect(page.getByText('Browser Archived', { exact: true })).toBeVisible();
    await expect.soft(actions).toBeHidden();
    await expect.soft(page.getByRole('alertdialog')).toHaveCount(0);
  });
}

test('wide Delete confirmation targets the selected row after an earlier cancellation', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page);
  const secondName = 'VIS-02 Delete Target';
  await createUnit(page).click();
  const editor = page.getByRole('dialog', { name: 'Unidad de Medida', exact: true });
  await editor.getByRole('textbox', { name: 'Nombre', exact: true }).fill(secondName);
  await editor.getByRole('textbox', { name: 'Abreviatura', exact: true }).fill('V02TARGET');
  await editor.getByRole('button', { name: 'Guardar', exact: true }).click();
  await expect(editor).toBeHidden();
  const confirmation = page.getByRole('alertdialog');
  for (const [name, code] of [['Browser Metre', 'BM'], [secondName, 'V02TARGET']]) {
    const row = unitRow(page, name);
    const remove = row.getByRole('button', { name: 'Eliminar', exact: true });
    await expect(remove).toBeVisible();
    await remove.click();
    await expect.soft(confirmation).toHaveAccessibleName('Eliminar');
    await expect(confirmation.getByText(name, { exact: true })).toBeVisible();
    await expect(confirmation.getByText(`Abreviatura: ${code}`, { exact: true })).toBeVisible();
    await expect(confirmation.getByText(name === secondName ? 'Browser Metre' : secondName, { exact: true })).toHaveCount(0);
    await confirmation.getByRole('button', { name: 'Cancelar', exact: true }).click();
    await expect(confirmation).toBeHidden();
    await expect(remove).toBeFocused();
    await expect(row.getByText('Activo', { exact: true })).toBeVisible();
  }
});

test('compact stale result page offers first-page recovery without losing the query', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page);
  await page.goto('/measurement-units?filter=Browser&page=2&per_page=20&order_by=name&order_direction=desc');
  const main = page.getByRole('main');
  const recover = main.getByRole('button', { name: 'Volver a la primera página', exact: true });
  await expect.soft(main.getByText('No se encontraron unidades de medida', { exact: true })).toHaveCount(0);
  await expect.soft(main.getByText('No se encontraron resultados', { exact: true })).toHaveCount(0);
  await expect.soft(main.getByText(/^(?:\d+ resultados?|Mostrando \d)/i)).toHaveCount(0);
  await expect(recover).toBeVisible();
  await recover.click();

  await expect(page).toHaveURL(url => isUnitListRequest(page, url) && (url.searchParams.get('page') ?? '1') === '1'
    && url.searchParams.get('filter') === 'Browser' && url.searchParams.get('per_page') === '20'
    && url.searchParams.get('order_by') === 'name' && url.searchParams.get('order_direction') === 'desc');
  await expect(unitSearch(page)).toHaveValue('Browser');
  await expect(main.getByRole('heading', { name: /^Browser (?:Metre|Archived)$/ })).toHaveText(['Browser Metre', 'Browser Archived']);
  const range = main.getByText('Mostrando 1–2 de 2', { exact: true });
  const pagination = main.getByRole('navigation', { name: 'Paginación' });
  await expect.soft(main.getByText('2 resultados', { exact: true })).toHaveCount(0);
  await expect.soft(range).toBeVisible();
  await expect(pagination).toBeVisible();
  for (const name of [/First Page|Primera página/i, /Previous Page|Página anterior|Anterior/i,
    /Next Page|Página siguiente|Siguiente/i, /Last Page|Última página/i]) {
    await expect(pagination.getByRole('button', { name })).toBeDisabled();
  }
  await expect(pagination.getByRole('button', { name: /^(?:Page|Página) 1$/i })).toHaveAttribute('aria-current', 'page');
  await expect.poll(() => resultTextOffset(range)).toBeLessThanOrEqual(2);
  const controls = await pagination.getByRole('button').evaluateAll(buttons => buttons.map(button => {
    const { left, right, top, width, height } = button.getBoundingClientRect();
    return { left, right, top, width, height };
  }).filter(button => button.width && button.height));
  const results = (await main.getByRole('region', { name: 'Unidades de Medida', exact: true }).boundingBox())!;
  const rangeBox = (await range.boundingBox())!;
  const center = (Math.min(...controls.map(button => button.left)) + Math.max(...controls.map(button => button.right))) / 2;
  expect.soft(Math.abs(center - (results.x + results.width / 2))).toBeLessThanOrEqual(2);
  expect.soft(Math.min(...controls.map(button => Math.min(button.width, button.height)))).toBeGreaterThanOrEqual(44);
  expect.soft(Math.min(...controls.map(button => button.top))).toBeGreaterThanOrEqual(rangeBox.y + rangeBox.height - 1);
});

test('desktop stale result page offers first-page recovery without losing the query', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await login(page);
  await page.goto('/measurement-units?filter=Browser&page=2&per_page=20');
  const main = page.getByRole('main');
  await expect(main.getByRole('button', { name: 'Filtros', exact: true })).toBeVisible();
  const recover = main.getByRole('button', { name: 'Volver a la primera página', exact: true });
  await expect.soft(main.getByText('No se encontraron unidades de medida', { exact: true })).toHaveCount(0);
  await expect.soft(main.getByText('No se encontraron resultados', { exact: true })).toHaveCount(0);
  await expect.soft(main.getByText(/^(?:\d+ resultados?|Mostrando \d)/i)).toHaveCount(0);
  await expect(recover).toBeVisible();
  await recover.click();

  await expect(page).toHaveURL(url => isUnitListRequest(page, url) && (url.searchParams.get('page') ?? '1') === '1'
    && url.searchParams.get('filter') === 'Browser' && url.searchParams.get('per_page') === '20');
  await expect(unitSearch(page)).toHaveValue('Browser');
  await expect(recover).toBeHidden();
  await expect(unitRow(page, 'Browser Archived')).toBeVisible();
  await expect(unitRow(page, 'Browser Metre')).toBeVisible();
  const pagination = main.getByRole('navigation', { name: 'Paginación' });
  await expect(pagination.getByText('Mostrando 1–2 de 2', { exact: true })).toBeVisible();
  await expect(pagination.getByRole('combobox', { name: 'Por página', exact: true })).toHaveText('20');
});
