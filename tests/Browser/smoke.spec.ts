import { expect, test, type Locator } from '@playwright/test';
import { login } from './helpers';

test('desktop filters active units and opens the editor', async ({ page }) => {
  await login(page);
  await expect(page.getByText('Browser Archived', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Filtros' }).click();
  await page.getByRole('combobox').click();
  await page.getByRole('option', { name: 'Activo', exact: true }).click();
  await expect(page).toHaveURL(/status=active/);
  await expect(page.getByText('Browser Metre', { exact: true })).toBeVisible();
  await expect(page.getByText('Browser Archived', { exact: true })).toHaveCount(0);
  await page.locator('.p-button-raised').click();
  await expect(page.locator('[role=dialog] input#name')).toBeVisible();
});

test.describe('touch', () => {
  test.use({ isMobile: true, hasTouch: true, viewport: { width: 375, height: 812 } });

  test('mobile dark mode renders the list and editor', async ({ page }) => {
    await login(page);
    await expect(page.locator('html')).toHaveClass(/app-dark/);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
    await page.locator('.p-button-raised').tap();
    await expect(page.locator('[role=dialog] input#name')).toBeVisible();
  });
});

async function dialogSurfaceContrast(control: Locator, property: 'outline-color' | 'border-top-color') {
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
      await page.getByRole('button', { name: 'Agregar Unidad de Medida' }).click();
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

    test('distinguishes the editable field boundary from the card separator', async ({ page }) => {
      const card = page.locator('.p-card').filter({ has: page.getByRole('table') });
      await expect.soft(card).toHaveCSS('border-top-color', theme.separator);
      await page.getByRole('button', { name: 'Agregar Unidad de Medida' }).click();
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
    const { nodeId } = await session.send('DOM.querySelector', { nodeId: root.nodeId, selector: '.layout-main h2' });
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
  const search = card.getByPlaceholder('Buscar', { exact: true });
  const filters = card.getByRole('button', { name: 'Filtros' });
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

  await page.getByRole('button', { name: 'Agregar Unidad de Medida' }).click();
  await expect(page.getByRole('dialog')).toHaveCSS('border-radius', '12px');
});

test('shows one real admin save notification at the top center of the viewport', async ({ page }) => {
  await login(page);
  const row = page.getByRole('row').filter({ hasText: 'Browser Metre' });
  await row.getByRole('button').filter({ has: page.locator('.fa-edit') }).click();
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

test('exposes translated accessible names for measurement unit row actions', async ({ page }) => {
  await login(page);
  const archived = page.getByRole('row').filter({ has: page.getByRole('cell', { name: 'Browser Archived', exact: true }) });
  const active = page.getByRole('row').filter({ has: page.getByRole('cell', { name: 'Browser Metre', exact: true }) });
  await expect.soft(archived.getByRole('button', { name: 'Restaurar', exact: true })).toBeVisible();
  await expect.soft(active.getByRole('button', { name: 'Editar', exact: true })).toBeVisible();
  await expect.soft(active.getByRole('button', { name: 'Eliminar', exact: true })).toBeVisible();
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
