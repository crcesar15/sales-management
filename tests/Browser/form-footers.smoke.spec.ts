import { expect, test } from '@playwright/test';
import { signIn } from './helpers';
import { cashBreakdown, closureFlows, openShiftClosurePage } from './shift-closure';

test('Shift detail places its close actions at the bottom without fixing them', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1800 });
  await signIn(page);
  await openShiftClosurePage(page, 'Web', true);

  const main = page.locator('.layout-main');
  const close = main.getByRole('button', { name: closureFlows.Web.trigger, exact: true });
  const forceClose = main.getByRole('button', { name: /^Forzar cierre de turno$/i });
  await expect(close).toBeVisible();
  await expect(forceClose).toBeVisible();
  await expect.poll(() => close.evaluate(element => {
    const layout = element.closest('.layout-main')!;
    return Math.abs(layout.getBoundingClientRect().bottom - parseFloat(getComputedStyle(layout).paddingBottom) - element.getBoundingClientRect().bottom);
  }), { message: 'Shift detail uses the lower edge of the content area' }).toBeLessThanOrEqual(1);

  await page.setViewportSize({ width: 390, height: 720 });
  await forceClose.scrollIntoViewIfNeeded();
  await expect(forceClose).toBeInViewport();
  await expect(forceClose).not.toHaveCSS('position', /^(fixed|sticky)$/);
});

test('Current shift closure aligns count and review actions with the bottom of the page', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1800 });
  await signIn(page);
  await openShiftClosurePage(page, 'CurrentClose');
  await page.route(`**${closureFlows.Web.reviewPath}`, route => route.fulfill({ json: { data: {
    ...cashBreakdown,
    review_token: 'footer-count-review',
    exact: { ...cashBreakdown.exact, closing_balance: '0.00', expected_closing: '15.255', difference: '-15.255' },
  } } }));

  const main = page.locator('.layout-main');
  const closure = main.getByRole('region', { name: /^Cerrar turno$/i });
  const actions = closure.locator('.shift-close-actions');
  const reachesBottom = () => expect.poll(() => actions.evaluate(element => {
    const layout = element.closest('.layout-main')!;
    const availableBottom = layout.getBoundingClientRect().bottom - parseFloat(getComputedStyle(layout).paddingBottom);
    return Math.abs(availableBottom - element.getBoundingClientRect().bottom);
  }), { message: 'The count or review actions reach the lower edge of the layout' }).toBeLessThanOrEqual(1);

  await expect(main).toHaveCSS('display', 'block');
  await main.getByRole('button', { name: closureFlows.Web.trigger, exact: true }).press('Enter');
  await expect(actions).toBeVisible();
  await reachesBottom();

  const cash = closure.getByRole('textbox', { name: /^Efectivo contado\b/i });
  await expect(cash).toBeFocused();
  await page.keyboard.type('0');
  await closure.getByRole('button', { name: 'Revisar cierre', exact: true }).press('Enter');
  await expect(closure.getByRole('button', { name: 'Volver a contar', exact: true })).toBeVisible();
  await reachesBottom();
});

for (const { name, path, tab } of [
  { name: 'Sales Create', path: '/sales-orders/create' },
  { name: 'Reception Create', path: '/reception-orders/create' },
  { name: 'General Settings', path: '/settings', tab: /^General$/i },
  { name: 'Tax Settings', path: '/settings', tab: /^(Impuestos?|Tax)$/i },
  { name: 'Finance Settings', path: '/settings', tab: /^(Finanzas|Finance)$/i },
]) {
  test(`${name} brings its existing Save footer to the bottom without fixing it to the viewport`, async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1800 });
    await signIn(page);
    await page.goto(path);
    if (tab) await page.getByRole('tab', { name: tab }).click();

    const save = page.locator('.layout-main').getByRole('button', { name: 'Guardar', exact: true });
    await expect(save).toHaveCount(1);
    await expect.poll(() => save.evaluate(element => {
      const main = element.closest('.layout-main')!;
      return main.getBoundingClientRect().bottom - parseFloat(getComputedStyle(main).paddingBottom) - element.getBoundingClientRect().bottom;
    }), { message: 'Save reaches the bottom of the content area, allowing for card padding' }).toBeLessThanOrEqual(32);

    await page.setViewportSize({ width: 390, height: 844 });
    await save.scrollIntoViewIfNeeded();
    await expect(save).toBeInViewport();
    await expect(save).not.toHaveCSS('position', /^(fixed|sticky)$/);
  });
}

for (const { name, path, nativeSubmit } of [
  { name: 'Users Create', path: '/users/create', nativeSubmit: true },
  { name: 'Users Edit', path: '/users/1/edit', nativeSubmit: true },
  { name: 'Products Create', path: '/products/create', nativeSubmit: false },
]) {
  test(`${name} places Save at the bottom when there is room and keeps it in flow on mobile`, async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1800 });
    await signIn(page);
    await page.goto(path);

    const main = page.locator('.layout-main');
    const save = main.getByRole('button', { name: 'Guardar', exact: true });
    await expect(save).toBeVisible();
    if (nativeSubmit) {
      await expect(save).toHaveAttribute('type', 'submit');
      await expect.poll(() => save.evaluate(element => Boolean((element as HTMLButtonElement).form))).toBe(true);
    }
    await expect.poll(() => save.evaluate(element => {
      const main = element.closest('.layout-main')!;
      const bottomPadding = parseFloat(getComputedStyle(main).paddingBottom);
      return Math.abs(main.getBoundingClientRect().bottom - bottomPadding - element.getBoundingClientRect().bottom);
    }), { message: 'Save reaches the lower edge of the available content area' }).toBeLessThanOrEqual(1);

    await page.setViewportSize({ width: 390, height: 844 });
    await page.evaluate(() => window.scrollTo(0, 0));
    await expect(save).not.toBeInViewport();
    await expect(save).not.toHaveCSS('position', /^(fixed|sticky)$/);
    await save.scrollIntoViewIfNeeded();
    await expect(save).toBeInViewport();
    await expect.poll(() => save.evaluate(element => {
      const { left, top, width, height } = element.getBoundingClientRect();
      return element.contains(document.elementFromPoint(left + width / 2, top + height / 2));
    }), { message: 'The mobile navigation does not cover Save' }).toBe(true);
  });
}
