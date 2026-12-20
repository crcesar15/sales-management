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
