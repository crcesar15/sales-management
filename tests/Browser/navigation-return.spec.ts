import { expect, test } from '@playwright/test';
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
