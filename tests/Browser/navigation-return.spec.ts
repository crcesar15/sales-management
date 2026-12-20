import { expect, test, type Page } from '@playwright/test';
import { login } from './helpers';

const storeName = 'Browser Return Store';
const productName = 'Browser Return Product';
const originalIdentifier = 'VIS03-ORIGINAL';
const draftIdentifier = 'VIS03-UNSAVED';
const confirmDiscard = {
  type: 'confirm',
  message: 'Tienes cambios sin guardar. ¿Salir de esta página sin guardarlos?',
};

test('Dashboard return keeps reporting context and guards an unsaved variant identifier', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await login(page);
  const day = '2025-02-12';
  await page.goto(`/home?preset=custom&from=${day}&to=${day}&comparison=off`);

  const store = page.getByRole('combobox', { name: 'Tienda', exact: true });
  await store.click();
  await page.getByRole('option', { name: storeName, exact: true }).click();
  await page.getByRole('button', { name: 'Aplicar', exact: true }).click();
  await expect(page).toHaveURL(url => url.pathname === '/home'
    && Boolean(url.searchParams.get('store_id')) && url.searchParams.get('preset') === 'custom'
    && url.searchParams.get('from') === day && url.searchParams.get('to') === day
    && url.searchParams.get('comparison') === 'off');
  await expect(store).toHaveText(storeName);
  const origin = page.url();
  const originStore = new URL(origin).searchParams.get('store_id');
  const performance = page.getByRole('region', { name: 'Productos más vendidos', exact: true });
  const openVariant = performance.getByRole('button', { name: productName, exact: true });
  const identifier = page.getByRole('textbox', { name: 'SKU / Código Interno', exact: true });
  await openVariant.scrollIntoViewIfNeeded();
  await expect(openVariant).toBeInViewport();
  await openVariant.click();
  await expect(page).toHaveURL(url => /^\/inventory\/variants\/\d+$/.test(url.pathname)
    && url.searchParams.get('store_id') === originStore);
  const variantUrl = page.url();
  await expect(identifier).toHaveValue(originalIdentifier);
  await identifier.fill(draftIdentifier);

  const prompts: { type: string; message: string }[] = [];
  let discard = false;
  page.on('dialog', async dialog => {
    prompts.push({ type: dialog.type(), message: dialog.message() });
    if (discard) await dialog.accept();
    else await dialog.dismiss();
  });

  await page.getByRole('button', { name: 'Browser Admin', exact: true }).click();
  const profile = page.getByText('Perfil', { exact: true });
  await expect(profile).toBeVisible();
  expect(prompts).toEqual([]);
  await page.keyboard.press('Escape');
  await expect(profile).toBeHidden();
  await expect(identifier).toHaveValue(draftIdentifier);

  const namedReturn = page.getByRole('button', { name: 'Volver', exact: true })
    .or(page.getByRole('link', { name: 'Volver', exact: true }));
  // Report the missing VIS-03 label on RED, but still exercise the existing guard.
  await expect.soft(namedReturn).toBeVisible();
  const returnToDashboard = namedReturn.or(page.getByRole('button', { name: 'Atrás', exact: true }));
  await returnToDashboard.click();
  expect(prompts).toEqual([confirmDiscard]);
  await expect(page).toHaveURL(variantUrl);
  await expect(identifier).toHaveValue(draftIdentifier);

  discard = true;
  await returnToDashboard.click();
  await expect(page).toHaveURL(origin);
  expect(prompts).toEqual([confirmDiscard, confirmDiscard]);
  await expect(store).toHaveText(storeName);
  await expect(openVariant).toBeInViewport();
  await openVariant.click();
  await expect(page).toHaveURL(variantUrl);
  await expect(identifier).toHaveValue(originalIdentifier);
});

async function openFilteredStoreDashboard(page: Page) {
  await page.setViewportSize({ width: 1280, height: 800 });
  await login(page);
  const day = '2025-02-12';
  await page.goto(`/home?preset=custom&from=${day}&to=${day}&comparison=off`);
  const store = page.getByRole('combobox', { name: 'Tienda', exact: true });
  await store.click();
  await page.getByRole('option', { name: storeName, exact: true }).click();
  await page.getByRole('button', { name: 'Aplicar', exact: true }).click();
  await expect(page).toHaveURL(url => url.pathname === '/home' && !!url.searchParams.get('store_id')
    && url.searchParams.get('preset') === 'custom' && url.searchParams.get('from') === day
    && url.searchParams.get('to') === day && url.searchParams.get('comparison') === 'off');
  await expect(store).toHaveText(storeName);
  return new URL(page.url());
}

const contextualBack = (page: Page) => page.getByRole('button', { name: /^(Volver|Atrás)$/ })
  .or(page.getByRole('link', { name: /^(Volver|Atrás)$/ }));
const listAction = (page: Page) => page.getByRole('button', { name: 'Ver listado', exact: true })
  .or(page.getByRole('link', { name: 'Ver listado', exact: true }));

test('Dashboard alerts can return to the filtered store after Laravel reorders the destination query', async ({ page }) => {
  const origin = await openFilteredStoreDashboard(page);
  const [response] = await Promise.all([
    page.waitForResponse(response => new URL(response.url()).pathname === '/inventory/alerts'
      && response.request().headers()['x-inertia'] === 'true'),
    page.getByRole('button', { name: 'Ver alertas', exact: true }).click(),
  ]);
  expect(response.status()).toBe(200);
  const requestUrl = new URL(response.request().url());
  const committedUrl = new URL((await response.json()).url, origin);
  expect(committedUrl.pathname).toBe(requestUrl.pathname);
  expect(committedUrl.search).not.toBe(requestUrl.search);
  requestUrl.searchParams.sort();
  expect(committedUrl.search).toBe(requestUrl.search);
  expect(committedUrl.searchParams.get('store_id')).toBe(origin.searchParams.get('store_id'));
  expect(committedUrl.searchParams.get('per_store')).toBe('1');
  expect(committedUrl.searchParams.get('tab')).toBe('low-stock');

  await expect(page).toHaveURL(url => {
    url.searchParams.sort();
    return url.href === committedUrl.href;
  });
  await page.getByRole('button', { name: 'Volver', exact: true }).click();
  await expect(page).toHaveURL(origin.href);
  await expect(page.getByRole('combobox', { name: 'Tienda', exact: true })).toHaveText(storeName);
});

const productEditUrl = (url: URL) => /\/products\/\d+\/edit$/.test(url.href);

async function openSeededProductEditor(page: Page, beforeEdit?: () => Promise<unknown>) {
  const origin = await openFilteredStoreDashboard(page);
  await page.getByRole('region', { name: 'Productos más vendidos', exact: true })
    .getByRole('button', { name: productName, exact: true }).click();
  await expect(page).toHaveURL(url => /^\/inventory\/variants\/\d+$/.test(url.pathname)
    && url.searchParams.get('store_id') === origin.searchParams.get('store_id'));
  await beforeEdit?.();
  await page.getByRole('link', { name: productName, exact: true }).click();
  await expect(page).toHaveURL(productEditUrl);
  await expect(page.getByRole('heading', { name: 'Editar Producto', exact: true })).toBeVisible();
}

test('editing a product from a store-scoped variant offers its authorized list without Back', async ({ page }) => {
  await openSeededProductEditor(page);
  await expect(contextualBack(page)).toHaveCount(0);
  await listAction(page).click();
  await expect(page).toHaveURL(/\/products$/);
});

test('S9: Edit keeps a draft and focuses the first of four invalid controls', async ({ page }) => {
  await openSeededProductEditor(page);
  const feedback = expect.configure({ soft: true, timeout: 1000 });
  const name = page.getByRole('textbox', { name: /^Nombre/ });
  const description = page.getByRole('textbox', { name: 'Descripción', exact: true });
  const save = page.getByRole('button', { name: 'Guardar', exact: true });
  const editUrl = page.url();
  const writes: string[] = [];
  page.on('request', request => {
    if (['PUT', 'PATCH', 'POST'].includes(request.method()) && /^\/products\/\d+$/.test(new URL(request.url()).pathname)) writes.push(request.url());
  });

  const configuration = page.getByRole('region', { name: 'Configuración', exact: true });
  await feedback(configuration.getByRole('combobox', { name: /^Estado/ })).toHaveAttribute('aria-required', 'true');
  await feedback(configuration.getByText(/^Estado\s*\*$/)).toBeVisible();
  // This navigation fixture deliberately has no category, brand or base unit.
  await expect(name).toHaveValue(productName);
  await name.fill('');
  await description.fill('Cambio de catálogo sin guardar');
  await save.click();
  await expect(page.getByText('Al menos una categoría es requerida', { exact: true })).toBeVisible();
  await feedback(page.locator('.p-toast').getByRole('alert')).toHaveText([/Hay 4 campos pendientes de completar/]);
  await feedback(name).toBeFocused();
  await feedback(name).toHaveAttribute('aria-invalid', 'true');
  await feedback(name).toHaveAccessibleDescription(/obligatorio|requerido/i);
  await feedback(page.getByRole('link').and(page.locator('a[href="#name"], a[href="#categories"]'))).toHaveCount(0);
  await expect(description).toHaveValue('Cambio de catálogo sin guardar');
  await expect(save).toBeEnabled();
  await expect(page).toHaveURL(editUrl);
  expect(writes).toEqual([]);
});

test('S9: Edit counts indexed server errors once per control in form order', async ({ page }) => {
  const staleCategories = [{ id: 99, name: 'Browser Removed Category A' }, { id: 100, name: 'Browser Removed Category B' }];
  const staleBrand = { id: 99, name: 'Browser Removed Brand' };
  // Simulate stale selections in the browser only; the real web Save must reject them.
  await openSeededProductEditor(page, () => page.route(productEditUrl, async route => {
    expect(route.request().headers()['x-inertia']).toBe('true');
    const response = await route.fetch({ maxRedirects: 0 });
    expect(response.status()).toBe(200);
    const inertia = await response.json();
    expect(inertia.props.categories).toEqual([]);
    expect(inertia.props.brands).toEqual([]);
    const metre = inertia.props.measurementUnits.find((unit: { name: string }) => unit.name === 'Browser Metre');
    expect(metre).toBeDefined();
    inertia.props.categories = staleCategories;
    inertia.props.brands = [staleBrand];
    Object.assign(inertia.props.product, { categories: staleCategories, brand_id: staleBrand.id, measurement_unit_id: metre.id });
    await route.fulfill({ response, json: inertia });
  }, { times: 1 }));

  const editUrl = page.url();
  const description = page.getByRole('textbox', { name: 'Descripción', exact: true });
  const categories = page.getByRole('combobox', { name: /^Categorías/ });
  const draft = 'Borrador tras el rechazo del servidor';
  await description.fill(draft);
  const [rejection] = await Promise.all([
    page.waitForResponse(response => response.url() === editUrl && response.request().redirectedFrom()?.method() === 'PUT'),
    page.getByRole('button', { name: 'Guardar', exact: true }).click(),
  ]);
  expect(rejection.status()).toBe(200);
  const { props } = await rejection.json();
  expect(Object.keys(props.errors).sort()).toEqual(['brand_id', 'categories_ids.0', 'categories_ids.1']);
  expect(props.product.categories).toEqual([]);
  expect(props.product.brand_id).toBeNull();
  expect(props.product.description).not.toBe(draft);

  const feedback = expect.configure({ soft: true, timeout: 1000 });
  await feedback(page.locator('.p-toast').getByRole('alert')).toHaveText([/Hay 2 campos pendientes de completar/]);
  await feedback(categories).toBeFocused();
  await feedback(categories).toHaveAttribute('aria-invalid', 'true');
  await feedback(categories).toHaveAccessibleDescription(/categor/i);
  await feedback(page.getByRole('link').and(page.locator('a[href="#categories"], a[href="#brand"]'))).toHaveCount(0);
  await expect(description).toHaveValue(draft);
  await expect(page).toHaveURL(editUrl);

  const brand = page.getByRole('combobox', { name: /^Marca/ });
  await feedback(brand).toHaveAttribute('aria-invalid', 'true');
  await feedback(brand).toHaveAccessibleDescription(/\S/);
  await page.keyboard.press('Tab');
  await description.fill('x'.repeat(351));
  await expect(description).toHaveAttribute('aria-invalid', 'true');
  await feedback(categories).toHaveAttribute('aria-invalid', 'true');
  await feedback(categories).toHaveAccessibleDescription(/categor/i);
  await feedback(brand).toHaveAttribute('aria-invalid', 'true');
  await feedback(brand).toHaveAccessibleDescription(/\S/);
});

test('S9: loaded product images use semantic surfaces and keep named actions in both themes', async ({ page }) => {
  const imageUrl = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32"><rect width="32" height="32" fill="#fff"/></svg>');
  // Register after the login helper's catch-all route, so it cannot shadow the fixture.
  // Render only the missing media in the real Inertia page; no upload or product write.
  await openSeededProductEditor(page, () => page.route(productEditUrl, async route => {
    expect(route.request().method()).toBe('GET');
    expect(route.request().headers()['x-inertia']).toBe('true');
    const response = await route.fetch({ maxRedirects: 0 });
    expect(response.status()).toBe(200);
    const inertia = await response.json();
    expect(inertia.props.product.name).toBe(productName);
    inertia.props.product.media = [{ id: 1, thumb_url: imageUrl, full_url: imageUrl }];
    await route.fulfill({ response, json: inertia });
  }, { times: 1 }));

  const images = page.getByRole('region', { name: /^Im[aá]genes$/ });
  const thumbnail = images.getByRole('img', { name: 'Imagen del producto', exact: true });
  const preview = images.getByRole('button', { name: 'Previsualizar imagen 1', exact: true });
  const remove = images.getByRole('button', { name: 'Eliminar imagen 1', exact: true });
  await expect.poll(() => thumbnail.evaluate(element => (element as HTMLImageElement).naturalWidth)).toBeGreaterThan(0);
  await expect(preview).toBeEnabled();
  await expect(remove).toBeEnabled();

  const root = page.locator('html');
  await expect(root).toHaveClass(/\bapp-dark\b/);
  const rest = () => thumbnail.evaluate(element => getComputedStyle(element.parentElement!).borderTopColor);
  const dark = await rest();
  // Follow the smoke theme pattern without writing to the shared synthetic user.
  await root.evaluate(element => element.classList.remove('app-dark'));
  await expect.poll(rest).not.toBe(dark);
  const hardcoded = await images.evaluate(element => Array.from(element.querySelectorAll('[class]'))
    .flatMap(child => Array.from(child.classList))
    .filter(token => /(?:^|[:!\-])(?:slate|gray|zinc)-\d/.test(token)));
  expect([...new Set(hardcoded)], 'Loaded media should use the application surface palette').toEqual([]);
});

test('a Batch origin loses Back when the real variant response does not list its store', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await login(page);
  await page.goto('/batches');
  const row = page.getByRole('row').filter({ has: page.getByRole('cell', { name: 'VIS03-RETURN-BATCH', exact: true }) });
  await row.getByRole('button', { name: 'Ver', exact: true }).click();
  await expect(page).toHaveURL(/\/batches\/\d+$/);
  const batchUrl = page.url();
  await expect(page.getByText(storeName, { exact: true })).toBeVisible();
  const openVariant = page.getByRole('button', { name: 'Ver Variante', exact: true });
  await openVariant.click();
  await expect(page).toHaveURL(/\/inventory\/variants\/\d+$/);
  const variantUrl = page.url();
  await page.getByRole('button', { name: 'Volver', exact: true }).click();
  await expect(page).toHaveURL(batchUrl);

  // Keep the real request, permissions and URL. Simulate only loss of current
  // destination-side store eligibility; this is not a server revocation test.
  await page.route(url => url.href === variantUrl, async route => {
    expect(route.request().method()).toBe('GET');
    expect(route.request().headers()['x-inertia']).toBe('true');
    const response = await route.fetch({ maxRedirects: 0 });
    expect(response.status()).toBe(200);
    const inertia = await response.json();
    const stores: { store_name: string }[] = inertia.props.locationStores;
    expect(stores).toEqual(expect.arrayContaining([expect.objectContaining({ store_name: storeName })]));
    inertia.props.locationStores = stores.filter(store => store.store_name !== storeName);
    await route.fulfill({ response, json: inertia });
  }, { times: 1 });
  await openVariant.click();
  await expect(page).toHaveURL(variantUrl);
  await expect(page.getByRole('textbox', { name: 'SKU / Código Interno', exact: true })).toHaveValue(originalIdentifier);
  await expect(contextualBack(page)).toHaveCount(0);
  await listAction(page).click();
  await expect(page).toHaveURL(/\/inventory$/);
});
