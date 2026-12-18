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

test('editing a product from a store-scoped variant offers its authorized list without Back', async ({ page }) => {
  const origin = await openFilteredStoreDashboard(page);
  await page.getByRole('region', { name: 'Productos más vendidos', exact: true })
    .getByRole('button', { name: productName, exact: true }).click();
  await expect(page).toHaveURL(url => /^\/inventory\/variants\/\d+$/.test(url.pathname)
    && url.searchParams.get('store_id') === origin.searchParams.get('store_id'));
  await page.getByRole('link', { name: productName, exact: true }).click();
  await expect(page).toHaveURL(/\/products\/\d+\/edit$/);
  await expect(page.getByRole('heading', { name: 'Editar Producto', exact: true })).toBeVisible();
  await expect(contextualBack(page)).toHaveCount(0);
  await listAction(page).click();
  await expect(page).toHaveURL(/\/products$/);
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
