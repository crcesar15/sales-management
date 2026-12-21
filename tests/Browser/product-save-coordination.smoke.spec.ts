import { expect, test, type Locator, type Page } from '@playwright/test';
import { login } from './helpers';

const productPath = '/products/8201';
const editPath = `${productPath}/edit`;
const valuePath = `${productPath}/options/1/values`;
const mainSave = (page: Page) => page.getByRole('button', { name: 'Guardar', exact: true });
const addColor = (page: Page) => page.getByRole('button', { name: 'Agregar valor a Color', exact: true });
const valueInput = (page: Page) => page.getByRole('textbox', { name: 'Valores de la Opción', exact: true });
const saveValue = (page: Page) => page.getByRole('button', { name: 'Guardar valor', exact: true });
const description = (page: Page) => page.getByRole('textbox', { name: /^Descripción/ });

test.use({ viewport: { width: 1440, height: 1440 } });

async function openEditor(page: Page, heldWrite?: 'product' | 'value') {
  await login(page);
  const brand = { id: 1, name: 'Browser Brand' };
  const category = { id: 1, name: 'Browser Category' };
  const colors = [{ id: 1, value: 'Rojo' }];
  const product = {
    id: 8201, name: 'Browser Product', description: 'Original', status: 'active',
    brand_id: brand.id, categories: [category], measurement_unit_id: 1,
    options: [{ id: 1, name: 'Color', values: colors }], variants: [], media: [], has_variants: true,
  };
  const writes: string[] = [];
  let release!: () => void;
  const gate = new Promise<void>(resolve => { release = resolve; });
  const origin = new URL(page.url()).origin;
  let editPage: { props: Record<string, unknown> } | undefined;

  // Use the real authenticated Inertia shell. Keep the saved option fixture and
  // write outcomes in this page so the shared smoke catalog remains empty.
  await page.route(url => url.origin === origin && url.pathname === editPath, async route => {
    const response = await route.fetch({ url: new URL('/products/create', origin).href });
    expect(response.status()).toBe(200);
    const script = /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/;
    const body = await response.text();
    expect(body).toMatch(script);
    await route.fulfill({ response, body: body.replace(script, (_match, open, json, close) => {
      const inertia: { props: Record<string, unknown> } = JSON.parse(json);
      editPage = { ...inertia, ...{ component: 'Products/Edit/Index', url: editPath },
        props: { ...inertia.props, product, brands: [brand], categories: [category],
          canAddProductOption: true, baseUnitChangeNeedsConversionReview: false } };
      return open + JSON.stringify(editPage).replace(/</g, '\\u003c') + close;
    }) });
  });
  await page.route(url => url.origin === origin && (url.pathname === productPath
    || (url.pathname.startsWith(`${productPath}/`) && url.pathname !== editPath)), async route => {
    const request = route.request();
    const path = new URL(request.url()).pathname;
    writes.push(`${request.method()} ${path}`);
    if ((heldWrite === 'product' && path === productPath) || (heldWrite === 'value' && path === valuePath)) await gate;
    if (path === productPath && request.method() === 'PUT') product.description = request.postDataJSON().description;
    if (path === valuePath && request.method() === 'POST') colors.push({ id: colors.length + 1, value: request.postDataJSON().value });
    await route.fulfill({ headers: { 'x-inertia': 'true' }, json: editPage });
  });
  await page.goto(editPath);
  await expect(page.getByRole('heading', { name: 'Editar Producto' })).toBeVisible();
  await page.getByRole('button', { name: 'Editar Opciones', exact: true }).click();
  return { writes, release };
}

async function center(control: Locator) {
  await expect(control).toBeInViewport();
  const box = await control.boundingBox();
  if (!box) throw new Error('Expected an on-screen control');
  return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
}

test('S5: option Enter wins; repeat clicks cannot save the product and local additions stay in the draft', async ({ page }) => {
  const { writes, release } = await openEditor(page, 'value');
  await description(page).fill('Unsaved description');
  await page.getByRole('button', { name: 'Agregar otra opción', exact: true }).click();
  await page.getByRole('textbox', { name: 'Nombre de la Opción', exact: true }).last().fill('Talla');
  await page.getByRole('button', { name: 'Agregar valor a Talla', exact: true }).click();
  await valueInput(page).fill('Mediana');
  await valueInput(page).press('Enter');
  await expect(page.getByText('Mediana', { exact: true })).toBeVisible();
  expect(writes).toEqual([]);

  await addColor(page).click();
  await valueInput(page).fill('Azul');
  await mainSave(page).scrollIntoViewIfNeeded();
  const productButton = await center(mainSave(page));
  const valueButton = await center(saveValue(page));

  // Hold option validation before it can start the saved-value request.
  const start = new Date('2026-01-01T00:00:00Z');
  await page.clock.install({ time: start });
  await page.clock.pauseAt(new Date('2026-01-01T00:01:00Z'));
  try {
    await valueInput(page).press('Enter');
    await expect.soft(mainSave(page), 'Product Save is disabled while option validation is pending').toBeDisabled();
    expect(writes).toEqual([]);
    await page.mouse.dblclick(productButton.x, productButton.y);
    await page.clock.resume();
    await expect.poll(() => writes.slice()).toEqual([`POST ${valuePath}`]);
    await expect(mainSave(page)).toBeDisabled();
    await page.mouse.dblclick(productButton.x, productButton.y);
    await page.mouse.dblclick(valueButton.x, valueButton.y);
    await page.keyboard.press('Enter');
  } finally { release(); }

  await expect(page.getByText('Azul', { exact: true })).toBeVisible();
  await expect(addColor(page)).toBeFocused();
  await expect(mainSave(page)).toBeEnabled();
  await expect(description(page)).toHaveValue('Unsaved description');
  await expect(page.getByText('Mediana', { exact: true })).toBeVisible();
  expect(writes).toEqual([`POST ${valuePath}`]);
});

test('S5: product Save wins during async validation and repeated option clicks do not write', async ({ page }) => {
  const { writes, release } = await openEditor(page, 'product');
  await description(page).fill('Updated description');
  await addColor(page).click();
  await valueInput(page).fill('Azul');
  await mainSave(page).scrollIntoViewIfNeeded();
  const productButton = await center(mainSave(page));
  const valueButton = await center(saveValue(page));

  // Pause before VeeValidate's debounced schema check so native pointer input
  // can reach the page during validation without dispatching synthetic events.
  const start = new Date('2026-01-01T00:00:00Z');
  await page.clock.install({ time: start });
  await page.clock.pauseAt(new Date('2026-01-01T00:01:00Z'));
  try {
    await page.mouse.dblclick(productButton.x, productButton.y);
    await expect(mainSave(page)).toBeDisabled();
    expect(writes).toEqual([]);
    await page.mouse.dblclick(valueButton.x, valueButton.y);
    await page.clock.resume();
    await expect.poll(() => writes.slice()).toEqual([`PUT ${productPath}`]);
    const pendingValue = page.locator('input#value-saved-1');
    expect(await pendingValue.evaluate(input => input.closest<HTMLElement>('[inert]')?.inert)).toBe(true);
    expect(await pendingValue.evaluate(input => {
      input.focus();
      return input.ownerDocument.activeElement === input;
    })).toBe(false);
    await page.mouse.dblclick(valueButton.x, valueButton.y);
  } finally { release(); }

  await expect(page.getByText('Producto actualizado exitosamente', { exact: true })).toBeVisible();
  await expect(mainSave(page)).toBeEnabled();
  await expect(description(page)).toHaveValue('Updated description');
  await expect(valueInput(page)).toHaveValue('Azul');
  expect(writes).toEqual([`PUT ${productPath}`]);
});

test('S5/S7: blank option Enter keeps the associated error and focus without submitting either save', async ({ page }) => {
  const { writes } = await openEditor(page);
  await addColor(page).click();
  const input = valueInput(page);
  await input.fill('   ');
  await input.press('Enter');
  await expect(page.getByRole('alert').filter({ hasText: 'El campo valor es obligatorio.' })).toBeVisible();
  await expect(input).toHaveAccessibleDescription('El campo valor es obligatorio.');
  await expect(input).toBeFocused();
  await expect(input).toHaveValue('   ');
  await expect(mainSave(page)).toBeEnabled();
  expect(writes).toEqual([]);
});
