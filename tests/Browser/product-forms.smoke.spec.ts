import { expect, test, type Page } from '@playwright/test';
import { login } from './helpers';

const saveButton = (page: Page) => page.getByRole('button', { name: 'Guardar', exact: true });
const feedback = expect.configure({ soft: true, timeout: 1000 });

async function openCreate(page: Page) {
  await login(page);
  const response = await page.goto('/products/create');
  expect(response?.status()).toBe(200);
  await expect(page.getByRole('heading', { name: 'Agregar Producto', exact: true })).toBeVisible();
}

test('S9: Create focuses the first invalid field and counts four required controls once', async ({ page }) => {
  await openCreate(page);
  const name = page.getByRole('textbox', { name: /^Nombre/ });
  const description = page.getByRole('textbox', { name: 'Descripción', exact: true });
  const saves: string[] = [];
  page.on('request', request => {
    if (request.method() === 'POST' && new URL(request.url()).pathname === '/products') saves.push(request.url());
  });

  const configuration = page.getByRole('region', { name: 'Configuración', exact: true });
  await feedback(configuration.getByRole('combobox', { name: /^Estado/ })).toHaveAttribute('aria-required', 'true');
  await feedback(configuration.getByText(/^Estado\s*\*$/)).toBeVisible();
  await description.fill('Borrador de catálogo');
  await saveButton(page).click();
  await expect(page.getByText('Al menos una categoría es requerida', { exact: true })).toBeVisible();
  const toasts = page.locator('.p-toast').getByRole('alert');
  await feedback(toasts).toHaveText([/Hay 4 campos pendientes de completar/]);
  await feedback(name).toBeFocused();
  await feedback(name).toHaveAttribute('aria-invalid', 'true');
  await feedback(name).toHaveAccessibleDescription(/obligatorio|requerido/i);
  await feedback(page.getByText('Los campos marcados con * son obligatorios.', { exact: true })).toBeVisible();
  await expect(page.getByRole('link').and(page.locator('a[href="#name"], a[href="#categories"]'))).toHaveCount(0);
  await expect(description).toHaveValue('Borrador de catálogo');
  await expect(saveButton(page)).toBeEnabled();
  await expect(page).toHaveURL(/\/products\/create$/);
  expect(saves).toEqual([]);
});

for (const [title, fields, toastText] of [
  ['Agregar Marca', [['Nombre', /nombre es requerido/i]], /Hay 1 campo pendiente de completar/],
  ['Agregar Categoría', [['Nombre', /nombre es requerido/i]], /Hay 1 campo pendiente de completar/],
  ['Agregar Unidad de Medida', [['Nombre', /nombre es requerido/i], ['Abreviatura', /abreviatura es requerida/i]], /Hay 2 campos pendientes de completar/],
] as const) {
  test(`S9: ${title} keeps invalid feedback and focus inside the dialog`, async ({ page }) => {
    await openCreate(page);
    const scope = page.getByRole('dialog', { name: title, exact: true });
    await page.getByRole('button', { name: title, exact: true }).click();
    const name = scope.getByRole('textbox', { name: /^Nombre/ });
    const save = scope.getByRole('button', { name: 'Guardar', exact: true });
    const writes: string[] = [];
    page.on('request', request => {
      if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(request.method())) writes.push(request.url());
    });
    await save.click();
    await expect(scope.getByText(fields[0][1])).toBeVisible();

    await feedback(page.locator('.p-toast').getByRole('alert')).toHaveText([toastText]);
    await feedback(name).toBeFocused();
    for (const [label, message] of fields) {
      const field = scope.getByRole('textbox', { name: new RegExp(`^${label}`) });
      await expect(scope.getByText(message)).toBeVisible();
      await feedback(field).toHaveAttribute('aria-invalid', 'true');
      await feedback(field).toHaveAccessibleDescription(message);
      await feedback.poll(() => field.evaluate(element => element.hasAttribute('required') || element.getAttribute('aria-required') === 'true')).toBe(true);
    }
    await feedback(scope.getByText('Los campos marcados con * son obligatorios.', { exact: true })).toBeVisible();
    await expect(scope).toBeVisible();
    await expect(save).toBeEnabled();
    expect(writes).toEqual([]);
  });
}

test('S9: a non-422 brand failure explains the problem without field feedback or a focus jump', async ({ page }) => {
  await openCreate(page);
  const brandStore = (url: URL) => url.pathname === '/api/v1/brands';
  const rawError = 'Synthetic upstream name error';
  await page.route(brandStore, async route => {
    expect(route.request().method()).toBe('POST');
    await route.fulfill({ status: 500, json: { errors: { name: [rawError] } } });
  }, { times: 1 });

  await page.getByRole('button', { name: 'Agregar Marca', exact: true }).click();
  const dialog = page.getByRole('dialog', { name: 'Agregar Marca', exact: true });
  const name = dialog.getByRole('textbox', { name: /^Nombre/ });
  const save = dialog.getByRole('button', { name: 'Guardar', exact: true });
  await name.fill('Borrador de marca');
  const [response] = await Promise.all([
    page.waitForResponse(response => brandStore(new URL(response.url())) && response.request().method() === 'POST'),
    save.click(),
  ]);
  expect(response.status()).toBe(500);
  await expect(save).toBeEnabled();
  await feedback(page.getByRole('alert').filter({ hasText: 'Ocurrio un error inesperado.' })).toHaveCount(1);
  await feedback(page.locator('.p-toast').getByRole('alert').filter({ hasText: /campo[s]? pendiente[s]? de completar/ })).toHaveCount(0);
  await feedback(dialog.getByText(rawError)).toHaveCount(0);
  await feedback(name).not.toHaveAttribute('aria-invalid', 'true');
  await feedback(name).not.toBeFocused();
  await expect(dialog).toBeVisible();
  await expect(name).toHaveValue('Borrador de marca');
});

async function openConfigurableCreate(page: Page) {
  await login(page);
  await page.goto('/products');
  // These stale references fill the controls without changing the empty smoke catalog.
  await page.route(url => url.pathname === '/products/create', async route => {
    expect(route.request().headers()['x-inertia']).toBe('true');
    const response = await route.fetch({ maxRedirects: 0 });
    expect(response.status()).toBe(200);
    const inertia = await response.json();
    inertia.props.brands = [{ id: 99, name: 'Browser Brand' }];
    inertia.props.categories = [{ id: 99, name: 'Browser Category' }];
    await route.fulfill({ response, json: inertia });
  }, { times: 1 });
  await page.getByRole('cell', { name: /No se encontraron productos/ })
    .getByRole('button', { name: 'Agregar Producto', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Agregar Producto', exact: true })).toBeVisible();
  await page.getByRole('textbox', { name: /^Nombre/ }).fill('Borrador configurable');
  for (const [label, option] of [[/^Categorías/, 'Browser Category'], [/^Marca/, 'Browser Brand'], [/^Unidad de Medida/, 'Browser Metre']] as const) {
    await page.getByRole('combobox', { name: label }).press('Enter');
    await page.getByRole('option', { name: option, exact: true }).click();
    if (option === 'Browser Category') await page.keyboard.press('Escape');
  }
  await page.getByRole('button', { name: 'Con variantes', exact: true }).click();
  await page.getByRole('button', { name: 'Agregar opciones como talla o color', exact: true }).click();
}

const optionNames = (page: Page) => page.getByRole('textbox', { name: /^Nombre de la Opción/i });

async function addOptionValue(page: Page, option: string, value: string) {
  await page.getByRole('button', { name: `Agregar valor a ${option}`, exact: true }).click();
  const draft = page.getByRole('textbox', { name: 'Valores de la Opción', exact: true });
  await draft.fill(value);
  await draft.press('Enter');
}

for (const kind of ['blank', 'duplicate'] as const) {
  test(`S9: Create counts and focuses ${kind} configurable option names`, async ({ page }) => {
    await openConfigurableCreate(page);
    const options = optionNames(page);
    await options.first().fill('Talla');
    await addOptionValue(page, 'Talla', 'Mediana');
    if (kind === 'duplicate') {
      await page.getByRole('button', { name: 'Agregar otra opción', exact: true }).click();
      await options.nth(1).fill('Color');
      await addOptionValue(page, 'Color', 'Azul');
      await options.nth(1).fill('Talla');
    } else {
      await options.first().clear();
    }
    const writes: string[] = [];
    page.on('request', request => {
      if (request.method() === 'POST' && new URL(request.url()).pathname === '/products') writes.push(request.url());
    });

    await saveButton(page).click();
    await feedback(page.locator('.p-toast').getByRole('alert')).toHaveText([
      kind === 'blank' ? /Hay 1 campo pendiente de completar/ : /Hay 2 campos pendientes de completar/,
    ]);
    await feedback(options.first()).toBeFocused();
    for (const option of await options.all()) {
      await feedback(option).toHaveAttribute('aria-invalid', 'true');
      await feedback(option).toHaveAccessibleDescription(kind === 'blank' ? /requerid|obligatori/i : /Este nombre de opción ya está en uso\./);
    }
    await expect(page).toHaveURL(/\/products\/create(?:\?|$)/);
    expect(writes).toEqual([]);
  });
}

test('S9: Create associates an indexed server error with the option name', async ({ page }) => {
  await openConfigurableCreate(page);
  const option = optionNames(page).first();
  const longName = 'x'.repeat(151);
  await option.fill(longName);
  await addOptionValue(page, longName, 'Mediana');
  await page.getByRole('button', { name: 'Marcar todo', exact: true }).click();
  const createUrl = page.url();
  const [rejection] = await Promise.all([
    page.waitForResponse(response => response.url() === createUrl && response.request().redirectedFrom()?.method() === 'POST'),
    saveButton(page).click(),
  ]);
  expect(rejection.status()).toBe(200);
  const { props } = await rejection.json();
  expect(Object.keys(props.errors).sort()).toEqual(['brand_id', 'categories_ids.0', 'options.0.name']);
  await feedback(page.locator('.p-toast').getByRole('alert')).toHaveText([/Hay 3 campos pendientes de completar/]);
  await feedback(page.getByRole('combobox', { name: /^Categorías/ })).toBeFocused();
  await feedback(option).toHaveAttribute('aria-invalid', 'true');
  await feedback(option).toHaveAccessibleDescription(/150/);
  await expect(option).toHaveValue(longName);
});

test('S9: Create Save sizes by available width and stays flat, aligned and in flow', async ({ page }) => {
  await openCreate(page);
  const save = saveButton(page);
  const images = page.getByRole('region', { name: /^Im[aá]genes$/ });
  const divider = page.getByRole('separator').filter({ visible: true });
  for (const [width, height] of [[390, 844], [820, 1050], [900, 750], [1440, 900]]) {
    await test.step(`${width} × ${height}`, async () => {
      await page.setViewportSize({ width, height });
      await expect(save).toHaveText('Guardar');
      await feedback(save).toHaveCSS('text-transform', 'none');
      await feedback(save).toHaveCSS('box-shadow', 'none');
      await expect(save.locator('.fa-save')).toBeVisible();
      await expect(save).not.toHaveCSS('position', 'fixed');
      await expect(save).not.toHaveCSS('position', 'sticky');
      await feedback.poll(() => save.evaluate(element => {
        const action = element.getBoundingClientRect();
        const row = element.parentElement!.getBoundingClientRect();
        const rem = parseFloat(getComputedStyle(document.documentElement).fontSize);
        const columns = row.width < 36 * rem ? 1 : row.width < 56 * rem ? 2 : 3;
        return {
          tall: action.height >= 48,
          aligned: Math.abs(row.right - action.right) <= 1,
          widthMatches: Math.abs(row.width / columns - action.width) <= 1,
        };
      })).toEqual({ tall: true, aligned: true, widthMatches: true });
      const [imageBox, actionBox] = await Promise.all([images.boundingBox(), save.boundingBox()]);
      expect(actionBox!.y).toBeGreaterThan(imageBox!.y + imageBox!.height);
    });
  }
  await feedback.poll(async () => {
    const [imageBox, actionBox] = await Promise.all([images.boundingBox(), save.boundingBox()]);
    const lines = await divider.evaluateAll(elements => elements.map(element => {
      const { top, bottom } = element.getBoundingClientRect();
      return { top, bottom, border: parseFloat(getComputedStyle(element).borderTopWidth) };
    }));
    return lines.some(line => line.top > imageBox!.y + imageBox!.height && line.bottom < actionBox!.y && line.border === 1);
  }, { message: 'A 1px divider separates the image section from Save' }).toBe(true);
});
