import { expect, test, type Locator, type Page } from '@playwright/test';
import { login } from './helpers';

const productPath = '/products/8201';
const editPath = `${productPath}/edit`;
const valuePath = `${productPath}/options/1/values`;
const removalPath = `${valuePath}/2`;
const mediaPath = '/products/media/pending';
const writeValue = `POST ${valuePath}`;
const readEdit = `GET ${editPath}`;
const zeroWidthAzul = '\u200bAzul\u200b';
const recoveryCopy = 'No pudimos confirmar el guardado de «Azul». Actualizá los valores para comprobar si se guardó correctamente.';
const lengthError = 'El valor no puede tener más de 50 caracteres.';
const removalError = 'No se pudo quitar Verde.';
const button = (page: Page, name: string) => page.getByRole('button', { name, exact: true });
const addColor = (page: Page) => button(page, 'Agregar valor a Color');
const valueInput = (page: Page) => page.getByLabel('Valores de la Opción', { exact: true });
const description = (page: Page) => page.getByLabel('Descripción', { exact: true });
const mainSave = (page: Page) => page.locator('button, [role="button"]').filter({ hasText: /^Guardar$/ });
const refresh = (page: Page) => button(page, 'Actualizar valores');
const recovery = (page: Page) => page.getByRole('alert').filter({ hasText: recoveryCopy });
const fieldCount = (page: Page) => page.getByText('Hay 1 campo pendiente de completar', { exact: true });
const pendingVariant = (page: Page) => page.getByText('Color: Rojo', { exact: true }).filter({ visible: true });
const image = (page: Page) => page.getByRole('img', { name: 'Imagen del producto', exact: true });

type WriteOutcome = 'lost-after-persistence' | 'json-422' | 'saved' | 'validation';
type EditOutcome = 'complete' | 'missing-option' | 'login' | 500 | 403 | 404;

interface Scenario {
  writes?: WriteOutcome[];
  refreshes?: EditOutcome[];
  holdWrite?: Promise<void>;
}

interface InertiaPage {
  props: Record<string, unknown>;
}

async function openEditor(page: Page, { writes = [], refreshes = [], holdWrite }: Scenario = {}) {
  await login(page);
  const origin = new URL(page.url()).origin;
  const brand = { id: 1, name: 'Browser Brand' };
  const category = { id: 1, name: 'Browser Category' };
  const colors = [{ id: 1, value: 'Rojo' }, { id: 2, value: 'Verde' }, { id: 3, value: 'azul' }];
  const product = {
    id: 8201, name: 'Browser Product', description: 'Original', status: 'active',
    brand_id: brand.id, categories: [category], measurement_unit_id: 1,
    options: [{ id: 1, name: 'Color', values: colors }], variants: [], media: [], has_variants: true,
  };
  let editPage: InertiaPage | undefined;
  const requests: string[] = [];
  const postedValues: string[] = [];
  const inertia = (errors: Record<string, string> = {}, currentProduct = product) => ({
    headers: { 'x-inertia': 'true' },
    json: { ...editPage, props: { ...editPage?.props, product: currentProduct, errors } },
  });

  // Start with the real authenticated shell. Later edit requests return a full
  // Inertia page, regardless of whether the request asks for partial props.
  await page.route(url => url.origin === origin && url.pathname === editPath, async route => {
    const method = route.request().method();
    if (!editPage && method === 'GET' && route.request().isNavigationRequest()) {
      const response = await route.fetch({ url: new URL('/products/create', origin).href });
      expect(response.status()).toBe(200);
      const script = /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/;
      const body = await response.text();
      expect(body).toMatch(script);
      await route.fulfill({ response, body: body.replace(script, (_match, open, json, close) => {
        const shell: InertiaPage = JSON.parse(json);
        editPage = { ...shell, ...{ component: 'Products/Edit/Index', url: editPath },
          props: { ...shell.props, product, brands: [brand], categories: [category],
            canAddProductOption: true, baseUnitChangeNeedsConversionReview: false } };
        return open + JSON.stringify(editPage).replace(/</g, '\\u003c') + close;
      }) });
      return;
    }
    requests.push(`${method} ${editPath}`);
    if (!editPage || method !== 'GET') return route.abort();
    const outcome = refreshes.shift();
    if (typeof outcome === 'number') return route.fulfill({ status: outcome, body: `HTTP ${outcome}` });
    if (!outcome) return route.abort();
    if (outcome === 'login') {
      // Model the final Inertia response to a refresh redirected to login.
      return route.fulfill({ headers: { 'x-inertia': 'true' }, json: {
        ...editPage, component: 'Auth/Login', url: '/login',
        props: { businessName: 'Browser Store', auth: { user: null }, errors: {} },
      } });
    }
    return route.fulfill(inertia({}, outcome === 'missing-option' ? { ...product, options: [] } : product));
  });

  await page.route(url => url.origin === origin && (url.pathname === productPath
    || (url.pathname.startsWith(`${productPath}/`) && url.pathname !== editPath)), async route => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    const action = `${request.method()} ${path}`;
    requests.push(action);
    // Return the Inertia page the application sees after the Laravel redirect.
    // Bare JSON 422 deliberately bypasses that contract.
    if (action === `DELETE ${removalPath}`) return route.fulfill(inertia({ optionValueRemoval: removalError }));
    if (action !== writeValue) return route.abort();
    const { value } = request.postDataJSON() as { value: string };
    postedValues.push(value);
    await holdWrite;
    const outcome = writes.shift();
    if (outcome === 'lost-after-persistence' || outcome === 'saved') {
      // Laravel trims the U+200B boundaries in this fixture before storing it.
      colors.push({ id: 4, value: value === zeroWidthAzul ? 'Azul' : value });
    }
    if (outcome === 'lost-after-persistence' || !outcome) return route.abort('failed');
    if (outcome === 'json-422') return route.fulfill({ status: 422, json: { errors: { value: [lengthError] } } });
    return route.fulfill(inertia(outcome === 'validation' ? { value: 'The value field must not be greater than 50 characters.' } : {}));
  });

  await page.goto(editPath);
  await expect(page.getByRole('heading', { name: 'Editar Producto' })).toBeVisible();
  await button(page, 'Editar Opciones').click();
  return { requests, postedValues };
}

async function submitAzul(page: Page, draft = '  Azul  ') {
  await addColor(page).click();
  await valueInput(page).fill(draft);
  await valueInput(page).press('Enter');
}

async function expectRejectedFocus(locator: Locator) {
  await expect(locator).toBeVisible();
  await expect.poll(() => locator.evaluate(element => {
    const control = element.closest<HTMLElement>('button, [role="button"]') ?? element as HTMLElement;
    control.focus();
    return control.ownerDocument.activeElement === control;
  })).toBe(false);
}

async function expectLocked(page: Page) {
  await expect(mainSave(page)).toBeDisabled();
  await expectRejectedFocus(page.getByLabel(/^Nombre(?:\s*\*)?$/));
  await expectRejectedFocus(description(page));
}

async function focusRefresh(page: Page) {
  await expect(recovery(page)).toHaveText(recoveryCopy);
  // Either focus the announcement before its action or enter on the action itself.
  await expect(recovery(page).or(refresh(page)).and(page.locator(':focus'))).toBeVisible();
  if (!await refresh(page).evaluate(el => el === el.ownerDocument.activeElement)) await page.keyboard.press('Tab');
  await expect(refresh(page)).toBeFocused();
}

async function stageImage(page: Page) {
  const png = await page.evaluate(() => {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 128;
    const context = canvas.getContext('2d');
    if (!context) throw new Error('Expected a 2D canvas');
    context.fillStyle = '#123456';
    context.fillRect(0, 0, 128, 128);
    return canvas.toDataURL();
  });
  await page.route(url => url.origin === new URL(page.url()).origin && url.pathname === mediaPath, async route => {
    expect(route.request().method()).toBe('POST');
    await route.fulfill({ status: 201, json: { id: 9, thumb_url: png, full_url: png } });
  });
  const chooser = page.waitForEvent('filechooser');
  await button(page, 'Elegir imagen').click();
  await (await chooser).setFiles('public/images/logo.png');
  const cropDialog = page.getByRole('dialog');
  const cropImage = cropDialog.locator('img.vue-advanced-cropper__image');
  await expect.poll(() => cropImage.evaluate(element => (element as HTMLImageElement).naturalWidth)).toBeGreaterThan(0);
  await expect(cropDialog.locator('.vue-rectangle-stencil')).toBeVisible();
  await cropDialog.getByRole('button', { name: 'Recortar y Guardar', exact: true }).click();
  await expect(image(page)).toBeVisible();
}

test('S6/S7: lost response after persistence locks the editor; a read confirms presence and preserves the draft', async ({ page }) => {
  let releaseWrite!: () => void;
  const holdWrite = new Promise<void>(resolve => { releaseWrite = resolve; });
  const { requests, postedValues } = await openEditor(page, {
    writes: ['lost-after-persistence'], refreshes: ['complete'], holdWrite,
  });
  await description(page).fill('Descripción sin guardar');
  await button(page, 'Confirmar Opciones').click();
  await button(page, 'Agregar Variante').click();
  const picker = page.getByRole('region', { name: 'Seleccionar combinaciones', exact: true });
  await picker.getByRole('button', { name: 'Rojo', exact: true }).click();
  await picker.getByRole('button', { name: 'Cerrar', exact: true }).click();
  await expect(pendingVariant(page)).toBeVisible();
  await stageImage(page);
  await button(page, 'Editar Opciones').click();
  await button(page, 'Quitar Verde de Color').click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Quitar Verde', exact: true }).click();
  await expect(page.getByText(removalError, { exact: true })).toBeVisible();
  const beforeSave = [`DELETE ${removalPath}`];
  expect(requests).toEqual(beforeSave);

  try {
    await submitAzul(page);
    await expect.poll(() => requests.slice()).toEqual([...beforeSave, writeValue]);
    await expect(page.getByRole('status').or(page.getByRole('alert')).filter({ hasText: /guardando/i })).toBeVisible();
    await expect(mainSave(page)).toBeDisabled();
    await expectRejectedFocus(page.locator('[aria-label="Agregar Marca"]'));
    await expectRejectedFocus(page.locator('#status'));
  } finally { releaseWrite(); }

  await focusRefresh(page);
  await expectLocked(page);
  await expectRejectedFocus(page.getByText('Agregar otra opción', { exact: true }));
  await expectRejectedFocus(page.getByText('Elegir imagen', { exact: true }));
  await expectRejectedFocus(page.locator('[aria-label="Quitar de pendientes: Color: Rojo"], [aria-label="Remover del borrador: Color: Rojo"]').filter({ visible: true }));
  await expect(description(page)).toHaveValue('Descripción sin guardar');
  await expect(fieldCount(page)).toBeHidden();
  expect(requests).toEqual([...beforeSave, writeValue]);
  await page.keyboard.press('Enter');
  await expect(page.getByText('Azul', { exact: true })).toBeVisible();
  await expect(addColor(page)).toBeFocused();
  await expect(mainSave(page)).toBeEnabled();
  await expect(page.getByRole('heading', { name: 'Editar Producto' })).toBeVisible();
  await expect(description(page)).toHaveValue('Descripción sin guardar');
  await expect(pendingVariant(page)).toBeVisible();
  await expect(image(page)).toBeVisible();
  await expect(page.getByText(removalError, { exact: true })).toBeVisible();
  await expect(page.getByText('Valor guardado', { exact: true })).toBeHidden();
  await addColor(page).click();
  await expect(valueInput(page)).toHaveValue('');
  expect(postedValues).toEqual(['Azul']);
  expect(requests).toEqual([...beforeSave, writeValue, readEdit]);
});

test('S6: JSON 422 is not Inertia validation; only a complete read showing absence allows a deliberate retry', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  const { requests, postedValues } = await openEditor(page, {
    writes: ['json-422', 'saved'], refreshes: [500, 'missing-option', 'complete'],
  });
  await submitAzul(page);
  await expect(recovery(page)).toHaveText(recoveryCopy);
  await expect(page.getByText(lengthError, { exact: true })).toBeHidden();
  await expect(fieldCount(page)).toBeHidden();
  await expectLocked(page);
  for (let reads = 1; reads <= 2; reads++) {
    await refresh(page).click();
    await expect.poll(() => requests.slice()).toEqual([writeValue, ...Array<string>(reads).fill(readEdit)]);
    await expect(recovery(page)).toHaveText(recoveryCopy);
    await expect(refresh(page)).toBeEnabled();
    await expectLocked(page);
  }

  await refresh(page).click();
  // Lowercase «azul» is already on the option and is not confirmation of «Azul».
  const input = valueInput(page);
  await expect(input).toBeFocused();
  await expect(input).toHaveValue('  Azul  ');
  await expect(mainSave(page)).toBeEnabled();
  await expect(refresh(page)).toBeHidden();
  const beforeRetry = [writeValue, readEdit, readEdit, readEdit];
  expect(requests).toEqual(beforeRetry);
  expect(postedValues).toEqual(['Azul']);
  await input.press('Enter');
  await expect(page.getByText('Azul', { exact: true })).toBeVisible();
  await expect(addColor(page)).toBeFocused();
  expect(requests).toEqual([...beforeRetry, writeValue]);
  expect(postedValues).toEqual(['Azul', 'Azul']);
});

test('S6: holding Enter to refresh does not submit when focus returns to the value input', async ({ page }) => {
  await page.clock.install();
  const { requests, postedValues } = await openEditor(page, {
    writes: ['json-422', 'saved'], refreshes: ['complete'],
  });
  await submitAzul(page);
  await focusRefresh(page);
  const input = valueInput(page);
  await page.keyboard.down('Enter');
  try {
    await expect(input).toBeFocused();
    await expect(input).toHaveValue('  Azul  ');
    // A second keydown without keyup is a repeat, now delivered to the input.
    await page.keyboard.down('Enter');
    // Let debounced validation run before changing the draft for the deliberate retry.
    await page.clock.runFor(100);
    await expect(input).toBeEnabled();
    expect(requests).toEqual([writeValue, readEdit]);
  } finally { await page.keyboard.up('Enter'); }

  await input.fill('Celeste');
  await button(page, 'Guardar valor').click();
  await expect(page.getByText('Celeste', { exact: true })).toBeVisible();
  expect(requests).toEqual([writeValue, readEdit, writeValue]);
  expect(postedValues).toEqual(['Azul', 'Celeste']);
});

test('S6: a login response to the refresh does not retain product props or replay the POST', async ({ page }) => {
  const { requests } = await openEditor(page, {
    writes: ['lost-after-persistence'], refreshes: ['login'],
  });
  await submitAzul(page);
  await expect(recovery(page)).toHaveText(recoveryCopy);
  await refresh(page).click();
  await expect(page).toHaveURL(/\/login$/);
  await expect(page.getByRole('textbox', { name: 'Nombre de Usuario' })).toBeVisible();
  await expect.poll(() => page.evaluate(() => ({
    component: history.state?.page?.component,
    hasProduct: history.state?.page?.props ? Object.hasOwn(history.state.page.props, 'product') : undefined,
  }))).toEqual({ component: 'Auth/Login', hasProduct: false });
  expect(requests).toEqual([writeValue, readEdit]);
});

test('S6: a value wrapped in U+200B is confirmed by its exact server-trimmed value', async ({ page }) => {
  const { requests } = await openEditor(page, {
    writes: ['lost-after-persistence'], refreshes: ['complete'],
  });
  await submitAzul(page, zeroWidthAzul);
  await refresh(page).click();
  await expect(page.getByText('Azul', { exact: true })).toBeVisible();
  await expect(addColor(page)).toBeFocused();
  await addColor(page).click();
  await expect(valueInput(page)).toHaveValue('');
  expect(requests).toEqual([writeValue, readEdit]);
});

for (const status of [403, 404] as const) {
  test(`S6: refresh ${status} preserves the authority lock and cannot replay the write`, async ({ page }) => {
    const { requests } = await openEditor(page, { writes: ['lost-after-persistence'], refreshes: [status] });
    await description(page).fill('Borrador sin guardar');
    await submitAzul(page);
    await expect(recovery(page)).toHaveText(recoveryCopy);
    await refresh(page).click();
    const notice = page.getByRole('alert').filter({ hasText: 'No puedes guardar este producto con tus permisos o alcance actuales.' });
    await expect(notice).toBeVisible();
    await expect(notice).toBeFocused();
    await expect(refresh(page)).toBeHidden();
    await expectLocked(page);
    await expect(description(page)).toHaveValue('Borrador sin guardar');
    await page.keyboard.press('Enter');
    expect(requests).toEqual([writeValue, readEdit]);
  });
}

async function expectFieldError(page: Page, input: Locator) {
  await expect(input).toBeFocused();
  await expect(input).toHaveAccessibleDescription(lengthError);
  await expect(page.getByRole('alert').filter({ hasText: lengthError })).toBeVisible();
  await expect(fieldCount(page)).toHaveCount(1);
  await expect(page.getByRole('main').getByRole('link', { name: /valor|campo/i })).toHaveCount(0);
  await expect(refresh(page)).toBeHidden();
  await expect(mainSave(page)).toBeEnabled();
  await page.keyboard.press('Tab');
  await expect(input).toHaveAccessibleDescription(lengthError);
}

test('S7: normal Inertia validation keeps the input and reports one associated field error', async ({ page }) => {
  const { requests, postedValues } = await openEditor(page, { writes: ['validation'] });
  await submitAzul(page);
  const input = valueInput(page);
  await expectFieldError(page, input);
  await expect(input).toHaveValue('  Azul  ');
  expect(requests).toEqual([writeValue]);
  expect(postedValues).toEqual(['Azul']);
});

test('S7: local length validation reports one associated field error without writing', async ({ page }) => {
  const { requests } = await openEditor(page);
  await addColor(page).click();
  const input = valueInput(page);
  const tooLong = 'A'.repeat(51);
  await input.fill(tooLong);
  await input.press('Enter');
  await expectFieldError(page, input);
  await expect(input).toHaveValue(tooLong);
  expect(requests).toEqual([]);
});

test('S7: the duplicate value error survives blur until the value is edited', async ({ page }) => {
  await page.clock.install();
  const { requests } = await openEditor(page);
  await addColor(page).click();
  const input = valueInput(page);
  const duplicate = 'Este valor ya está en la opción.';
  const alert = page.getByRole('alert').filter({ hasText: duplicate });
  await input.fill('Rojo');
  await input.press('Enter');
  await expect(input).toBeFocused();
  await expect(input).toHaveAccessibleDescription(duplicate);
  await expect(alert).toBeVisible();
  await expect(fieldCount(page)).toHaveCount(1);

  await page.keyboard.press('Tab');
  await expect(input).not.toBeFocused();
  await page.clock.runFor(100);
  await expect(input).toHaveAccessibleDescription(duplicate);
  await expect(alert).toBeVisible();
  await expect(input).toHaveAttribute('aria-invalid', 'true');
  await expect(input).toHaveValue('Rojo');

  await input.fill('Celeste');
  await expect(input).not.toHaveAccessibleDescription(duplicate);
  await expect(alert).toBeHidden();
  await expect(input).not.toHaveAttribute('aria-invalid', 'true');
  await expect(input).toHaveValue('Celeste');
  expect(requests).toEqual([]);
});

test('S7: a duplicate value error stays with its draft when switching options', async ({ page }) => {
  const { requests } = await openEditor(page);
  await button(page, 'Agregar otra opción').click();
  const name = page.getByRole('textbox', { name: 'Nombre de la Opción', exact: true }).last();
  await name.fill('Talla');
  const addSize = button(page, 'Agregar valor a Talla');
  const input = valueInput(page);
  await addSize.click();
  await input.fill('Mediana');
  await input.press('Enter');
  await expect(page.getByText('Mediana', { exact: true })).toBeVisible();

  await addSize.click();
  await input.fill('Mediana');
  await input.press('Enter');
  const duplicate = 'Este valor ya está en la opción.';
  const alert = page.getByRole('alert').filter({ hasText: duplicate });
  await expect(input).toHaveAccessibleDescription(duplicate);
  await expect(alert).toBeVisible();

  await addColor(page).click();
  await expect(name).not.toHaveAttribute('aria-invalid', 'true');
  await expect(name).not.toHaveAccessibleDescription(duplicate);
  await expect(alert).toBeHidden();

  await addSize.click();
  await expect(input).toHaveValue('Mediana');
  await expect(input).toHaveAccessibleDescription(duplicate);
  expect(requests).toEqual([]);
});
