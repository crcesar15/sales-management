import { expect, test, type Page } from '@playwright/test';
import { login } from './helpers';

const button = (page: Page, name: string) => page.getByRole('button', { name, exact: true });
const select = async (page: Page, name: string, option: string) => {
  await page.getByRole('combobox', { name, exact: true }).click();
  await page.getByRole('option', { name: option, exact: true }).click();
};

test.beforeEach(async ({ page }) => {
  await login(page);
  await page.goto('/activity-logs');
  await expect(button(page, 'Ver cambios').first()).toBeVisible();
  await page.evaluate(() => document.fonts.ready);
});

test('wide toolbar, contextual heading and filter draft preserve search and change the results', async ({ page }) => {
  await expect(page.getByRole('heading', { level: 1, name: 'Registro de Actividad' })).toHaveCount(1);
  const search = page.getByRole('searchbox', { name: 'Buscar registros de actividad' });
  const filters = button(page, 'Filtros');
  expect((await search.boundingBox())!.x).toBeLessThan((await filters.boundingBox())!.x);
  await search.fill('MeasurementUnit');
  await expect(page).toHaveURL(/filter=MeasurementUnit/);
  await filters.click();
  await select(page, 'Evento', 'Eliminado');
  await expect(button(page, 'Ver cambios')).toHaveCount(2);
  await button(page, 'Aplicar').click();
  await expect(page.getByText('Ninguna actividad coincide con los filtros')).toBeVisible();
  await expect(page.getByRole('navigation', { name: 'Paginación' })).toHaveCount(0);
  await expect(filters).toBeFocused();
  await filters.click();
  await button(page, 'Limpiar').click();
  await expect(page).toHaveURL(/event=deleted/);
  await button(page, 'Aplicar').click();
  await expect(button(page, 'Ver cambios')).toHaveCount(2);
  await expect(search).toHaveValue('MeasurementUnit');
});

test('tablet keeps visible actions and returns keyboard focus from the detail dialog', async ({ page }) => {
  await page.setViewportSize({ width: 768, height: 1024 });
  const action = page.getByRole('listitem').filter({ hasText: 'MeasurementUnit' }).first().getByRole('button', { name: 'Ver cambios' });
  await expect(action).toBeInViewport({ ratio: 1 });
  await expect(action.locator('.fa-eye')).toBeVisible();
  await action.press('Enter');
  await expect(page.getByRole('dialog', { name: 'Cambios' })).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(action).toBeFocused();
});

test('narrow phones show complete identifiers and apply filter, sort and size once', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 640 });
  const trigger = button(page, 'Filtrar y ordenar');
  await expect(trigger).toBeVisible();
  const record = page.getByText(/^MeasurementUnit #/).first();
  await expect(record).toBeVisible();
  expect(await record.evaluate(el => {
    const text = document.createRange();
    text.selectNodeContents(el);
    return text.getClientRects().length;
  })).toBe(1);
  await page.getByRole('searchbox').fill('MeasurementUnit');
  await expect(page).toHaveURL(/filter=MeasurementUnit/);
  const requests: string[] = [];
  page.on('request', request => { if (request.headers()['x-inertia']) requests.push(request.url()); });
  await trigger.click();
  const sheet = page.getByRole('dialog', { name: 'Filtrar y ordenar' });
  await expect(sheet).toBeVisible();
  await expect(page.getByRole('combobox', { name: 'Evento' })).toHaveText('Todos los Eventos');
  await select(page, 'Evento', 'Creado');
  await select(page, 'Ordenar por', 'Nombre del registro');
  const sort = page.getByRole('combobox', { name: 'Ordenar por' });
  expect(await sort.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true);
  await select(page, 'Dirección', 'Ascendente');
  await select(page, 'Por página', '25');
  expect(requests).toHaveLength(0);
  await button(page, 'Aplicar').click();
  await expect(page).toHaveURL(/order_by=log_name/);
  expect(requests).toHaveLength(1);
  const params = new URL(page.url()).searchParams;
  expect(params.get('event')).toBe('created');
  expect(params.get('filter')).toBe('MeasurementUnit');
  expect(params.get('order_direction')).toBe('asc');
  expect(params.get('per_page')).toBe('25');
  await expect(trigger).toBeFocused();
  await expect(page.getByRole('main').locator('.p-badge')).toHaveText('1');
  await trigger.click();
  await button(page, 'Restablecer').click();
  await expect(sort).toHaveText('Fecha');
  await expect(page.getByRole('combobox', { name: 'Por página' })).toHaveText('15');
  expect(requests).toHaveLength(1);
  await button(page, 'Aplicar').click();
  await expect(page).toHaveURL(/order_by=created_at/);
  await expect(page).not.toHaveURL(/event=created/);
  await expect(page.getByRole('searchbox')).toHaveValue('MeasurementUnit');
  await expect(page.getByRole('main').locator('.p-badge')).toHaveCount(0);
});

test('compact escape closes listbox before settings and resizing dismisses the draft', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  const trigger = button(page, 'Filtrar y ordenar');
  await trigger.click();
  await page.getByRole('combobox', { name: 'Evento' }).click();
  await page.keyboard.press('Escape');
  await expect(page.getByRole('listbox')).toBeHidden();
  await expect(page.getByRole('dialog')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(trigger).toBeFocused();
  await trigger.click();
  await select(page, 'Evento', 'Eliminado');
  await page.setViewportSize({ width: 1280, height: 900 });
  await expect(page.getByRole('dialog')).toBeHidden();
  await expect(button(page, 'Filtros')).toBeFocused();
  await expect(page).not.toHaveURL(/event=deleted/);
});

test('reports single-page range and centers it above compact navigation', async ({ page }) => {
  const count = await page.getByRole('table').getByRole('button', { name: 'Ver cambios' }).count();
  const range = page.getByText(`Mostrando 1–${count} de ${count}`, { exact: true });
  await expect(range).toBeVisible();
  await expect(page.getByRole('combobox', { name: 'Por página' })).toBeVisible();
  await page.setViewportSize({ width: 390, height: 844 });
  await expect(button(page, 'Filtrar y ordenar')).toBeVisible();
  const nav = page.getByRole('navigation', { name: 'Paginación' });
  const box = (await range.boundingBox())!;
  const area = (await nav.boundingBox())!;
  expect(Math.abs(box.x + box.width / 2 - area.x - area.width / 2)).toBeLessThan(2);
  expect(box.y + box.height).toBeLessThanOrEqual((await nav.getByRole('button').first().boundingBox())!.y);
});

test('out-of-range recovery preserves the applied audit query', async ({ page }) => {
  await page.goto('/activity-logs?filter=MeasurementUnit&event=created&page=99');
  await expect(page.getByText('Esta página ya no está disponible')).toBeVisible();
  await expect(page.getByText(/^Mostrando/)).toHaveCount(0);
  await button(page, 'Volver a la primera página').click();
  await expect(button(page, 'Ver cambios')).toHaveCount(2);
  const params = new URL(page.url()).searchParams;
  expect(params.get('filter')).toBe('MeasurementUnit');
  expect(params.get('event')).toBe('created');
  expect(params.get('page')).toBe('1');
});


test('shows a valid page size from the URL in both layouts', async ({ page }) => {
  await page.goto('/activity-logs?per_page=10');
  const size = page.getByRole('combobox', { name: 'Por página' });
  await expect.soft(size).toHaveText('10');
  await page.setViewportSize({ width: 390, height: 844 });
  await button(page, 'Filtrar y ordenar').click();
  await expect(size).toHaveText('10');
});

test('a search during an event request retains the pending event', async ({ page }) => {
  let release!: () => void;
  const gate = new Promise<void>(resolve => { release = resolve; });
  await page.route('**/activity-logs?**', async route => { await gate; await route.continue(); }, { times: 1 });
  await button(page, 'Filtros').click();
  await select(page, 'Evento', 'Creado');
  await button(page, 'Aplicar').click();
  try {
    await expect(page.locator('[aria-busy=true]')).toBeVisible();
    await page.getByRole('searchbox').fill('MeasurementUnit');
    await expect(page).toHaveURL(/filter=MeasurementUnit/);
    await expect(page).toHaveURL(/event=created/);
    await expect(button(page, 'Ver cambios')).toHaveCount(2);
  } finally { release(); }
});

test('a pending sort cannot desynchronize navigation from the displayed page', async ({ page }) => {
  await page.goto('/activity-logs?per_page=1');
  let release!: () => void;
  const gate = new Promise<void>(resolve => { release = resolve; });
  await page.route('**/activity-logs?**', async route => { await gate; await route.continue(); }, { times: 1 });
  await page.getByRole('columnheader', { name: /Fecha/ }).click();
  const nav = page.getByRole('navigation', { name: 'Paginación' });
  const next = nav.locator('.p-paginator-next');
  try {
    await expect(page.locator('[aria-busy=true]')).toBeVisible();
    const box = (await next.boundingBox())!;
    await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
  } finally { release(); }
  await expect(page).toHaveURL(/order_direction=asc/);
  await expect(nav.locator('[aria-current=page]')).toHaveText('1');
  await expect(nav.getByText(/^Mostrando 1–1 de/)).toBeVisible();
  await next.click();
  await expect(page).toHaveURL(/page=2/);
  await expect(nav.getByText(/^Mostrando 2–2 de/)).toBeVisible();
});

test('closing details after reflow focuses the same record in the new layout', async ({ page }) => {
  await button(page, 'Ver cambios').first().click();
  await expect(page.getByRole('dialog')).toBeVisible();
  await page.setViewportSize({ width: 390, height: 844 });
  await expect(page.locator('main li').first()).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(button(page, 'Ver cambios').first()).toBeFocused();
});
