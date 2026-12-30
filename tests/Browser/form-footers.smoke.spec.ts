import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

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
