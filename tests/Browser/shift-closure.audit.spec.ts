import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn } from './helpers';
import { cashBreakdown, closureFlows, openShiftClosurePage } from './shift-closure';

const viewports = {
  desktop: { width: 1280, height: 900 },
  mobile: { width: 390, height: 844 },
};

test.use({ reducedMotion: 'reduce' });

for (const surface of ['Web', 'POS'] as const) {
  for (const theme of ['light', 'dark'] as const) {
    for (const device of ['desktop', 'mobile'] as const) {
      test(`${surface} count and review dialog accessibility on ${theme} ${device}`, async ({ page }, testInfo) => {
        await page.setViewportSize(viewports[device]);
        await signIn(page);
        const { trigger, reviewPath } = closureFlows[surface];
        await page.route(`**${reviewPath}`, route => route.fulfill({ json: { data: {
          ...cashBreakdown,
          expected_closing: 15.255,
          review_token: 'reviewed-zero-count',
          exact: { ...cashBreakdown.exact, expected_closing: '15.255', closing_balance: '0.00', difference: '-15.255' },
        } } }));
        await openShiftClosurePage(page, surface);
        const root = page.locator('html');
        await expect(root).toHaveClass(/\bapp-dark\b/);
        if (theme === 'light') {
          await root.evaluate(element => element.classList.remove('app-dark'));
          await expect(root).not.toHaveClass(/\bapp-dark\b/);
        }

        const open = page.getByRole('button', { name: trigger, exact: true });
        const dialog = page.getByRole('dialog', { name: 'Cerrar Turno', exact: true });
        const countedCash = dialog.getByRole('textbox', { name: /^Efectivo contado\b/i });
        const review = dialog.getByRole('button', { name: 'Revisar cierre', exact: true });
        const expected = dialog.getByText('Cierre Esperado', { exact: true });
        const audit = async (step: 'count' | 'review') => {
          const { violations } = await new AxeBuilder({ page }).include('[role="dialog"][aria-modal="true"]').analyze();
          await testInfo.attach(`${step}-axe-violations.json`, {
            body: JSON.stringify(violations, null, 2), contentType: 'application/json',
          });
          expect.soft(violations.filter(({ impact }) => impact === 'serious' || impact === 'critical'),
            `Do not waive serious or critical findings in ${step}.`).toEqual([]);
          await expect.soft.poll(() => dialog.evaluate(element => {
            const { left, right } = element.getBoundingClientRect();
            return Math.max(-left, right - document.documentElement.clientWidth, element.scrollWidth - element.clientWidth);
          }), { message: `The ${step} dialog fits without horizontal scrolling` }).toBeLessThanOrEqual(1);
        };

        await open.press('Enter');
        await expect(dialog).toHaveAttribute('aria-modal', 'true');
        await expect(countedCash).toBeFocused();
        await expect(countedCash).toHaveAttribute('aria-required', 'true');
        await expect(expected).toBeHidden();
        await audit('count');

        await page.keyboard.type('0');
        const [zeroReview] = await Promise.all([
          page.waitForRequest(r => new URL(r.url()).pathname === reviewPath),
          review.press('Enter'),
        ]);
        expect(zeroReview.method()).toBe('POST');
        expect(zeroReview.postDataJSON()).toEqual({ closing_balance: expect.stringMatching(/^0(?:\.0+)?$/), exceptional: false });
        await expect(expected).toBeVisible();
        await expect.poll(() => dialog.evaluate(element => element.contains(document.activeElement))).toBe(true);
        const confirm = dialog.getByRole('button', { name: 'Confirmar cierre', exact: true });
        await expect(confirm).toBeVisible();
        await expect(dialog.getByRole('textbox', { name: 'Motivo de la diferencia', exact: true })).toHaveAttribute('aria-required', 'true');
        await audit('review');

        await dialog.getByRole('button', { name: 'Atrás', exact: true }).press('Enter');
        await expect(countedCash).toHaveValue('0');
        await expect(countedCash).toBeFocused();
        await expect(expected).toBeHidden();
        await expect(confirm).toBeHidden();
        await page.keyboard.press('Escape');
        await expect(dialog).toBeHidden();
        await expect(open).toBeFocused();
      });
    }
  }
}
