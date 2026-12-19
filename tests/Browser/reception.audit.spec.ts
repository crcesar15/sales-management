import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { login } from './helpers';

const viewports = [
  { device: 'phone', width: 390, height: 844 },
  { device: 'landscape tablet', width: 1024, height: 768 },
  { device: 'desktop', width: 1600, height: 1000 },
] as const;

for (const theme of ['light', 'dark'] as const) {
  for (const { device, width, height } of viewports) {
    test(`reception list and create accessibility on ${theme} ${device}`, async ({ page }, testInfo) => {
      await page.setViewportSize({ width, height });
      await login(page);
      for (const { path, heading } of [
        { path: '/reception-orders', heading: 'Órdenes de Recepción' },
        { path: '/reception-orders/create', heading: 'Crear Orden de Recepción' },
      ]) {
        await test.step(heading, async () => {
          await page.goto(path);
          await expect(page.getByRole('heading', { name: heading, exact: true })).toBeVisible();
          const root = page.locator('html');
          await expect(root).toHaveClass(/\bapp-dark\b/);
          if (theme === 'light') {
            await root.evaluate(element => element.classList.remove('app-dark'));
            await expect(root).not.toHaveClass(/\bapp-dark\b/);
          }
          const findings = await new AxeBuilder({ page }).include('.layout-main').analyze();
          await testInfo.attach(`${path.endsWith('/create') ? 'create' : 'list'}-axe-violations.json`, {
            body: JSON.stringify(findings.violations, null, 2), contentType: 'application/json',
          });
          expect.soft(findings.violations.filter(({ impact }) => impact === 'serious' || impact === 'critical'),
            'Report all scoped findings; do not waive serious or critical violations.').toEqual([]);
          await expect.soft.poll(() => page.evaluate(() => {
            const root = document.documentElement;
            const content = document.querySelector<HTMLElement>('.layout-main')!;
            return Math.max(root.scrollWidth - root.clientWidth, content.scrollWidth - content.clientWidth);
          }), { message: 'The reception workspace fits without horizontal scrolling' }).toBeLessThanOrEqual(1);
        });
      }
    });
  }
}
