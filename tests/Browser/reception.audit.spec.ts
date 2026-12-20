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
        { path: '/reception-orders/create', heading: width < 768 ? 'Crear recepción' : 'Crear Orden de Recepción' },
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
          const workspace = page.locator('.layout-main');
          await workspace.evaluate(async content => {
            // PrimeVue transitions foreground and background after a theme class change.
            // Let the new styles take effect, then wait for the actual CSS transitions.
            await new Promise<void>(resolve => requestAnimationFrame(() => resolve()));
            const animations = content.getAnimations({ subtree: true });
            for (let ancestor = content.parentElement; ancestor; ancestor = ancestor.parentElement) {
              animations.push(...ancestor.getAnimations());
            }
            const transitions = animations.filter(animation => animation instanceof CSSTransition
              && (animation.pending || animation.playState === 'running')
              && Number.isFinite(animation.effect?.getComputedTiming().endTime));
            await Promise.allSettled(transitions.map(transition => transition.finished));
          });
          const findings = await new AxeBuilder({ page }).include('.layout-main').analyze();
          const screen = path.endsWith('/create') ? 'create' : 'list';
          await testInfo.attach(`${screen}-axe-violations.json`, {
            body: JSON.stringify(findings.violations, null, 2), contentType: 'application/json',
          });
          if (screen === 'create' && device === 'phone') {
            await testInfo.attach(`reception-create-phone-${theme}`, {
              body: await workspace.screenshot(), contentType: 'image/png',
            });
          }
          expect.soft(findings.violations.filter(({ impact }) => impact === 'serious' || impact === 'critical'),
            'Report all scoped findings; do not waive serious or critical violations.').toEqual([]);
          await expect.soft.poll(() => page.evaluate(() => {
            const root = document.documentElement;
            const content = document.querySelector<HTMLElement>('.layout-main');
            if (!content) throw new Error('Reception workspace (.layout-main) is missing');
            return Math.max(root.scrollWidth - root.clientWidth, content.scrollWidth - content.clientWidth);
          }), { message: 'The reception workspace fits without horizontal scrolling' }).toBeLessThanOrEqual(1);
        });
      }
    });
  }
}
