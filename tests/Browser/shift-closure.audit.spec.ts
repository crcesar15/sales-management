import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn } from './helpers';
import { cashBreakdown, closureFlows, openShiftClosurePage, shiftId } from './shift-closure';

const viewports = {
  desktop: { width: 1280, height: 900 },
  mobile: { width: 390, height: 844 },
};

test.use({ reducedMotion: 'reduce' });

for (const surface of ['Web', 'POS'] as const) {
  for (const theme of ['light', 'dark'] as const) {
    for (const device of ['desktop', 'mobile'] as const) {
      const presentation = surface === 'Web' ? 'page' : 'dialog';
      test(`${surface} count and review ${presentation} accessibility on ${theme} ${device}`, async ({ page }, testInfo) => {
        await page.setViewportSize(viewports[device]);
        await signIn(page);
        const { trigger, reviewPath } = closureFlows[surface];
        await page.route(`**${reviewPath}`, route => {
          const exceptional = route.request().postDataJSON().exceptional === true;
          return route.fulfill({ json: { data: {
            ...cashBreakdown,
            expected_closing: 15.255,
            review_token: exceptional ? 'exceptional-zero-review' : 'ordinary-zero-review',
            exact: { ...cashBreakdown.exact, expected_closing: '15.255', closing_balance: '0.00', difference: '-15.255' },
          } } });
        });
        await openShiftClosurePage(page, surface, true);
        const root = page.locator('html');
        await expect(root).toHaveClass(/\bapp-dark\b/);
        if (theme === 'light') {
          await root.evaluate(element => element.classList.remove('app-dark'));
          await expect(root).not.toHaveClass(/\bapp-dark\b/);
        }

        const open = page.getByRole('button', { name: trigger, exact: true });
        const closureName = { name: 'Cerrar Turno', exact: true };
        const dialog = page.getByRole('dialog', closureName);
        const activeClosureName = { name: /^(Cerrar turno|Confirmar cierre excepcional)$/i };
        const closure = surface === 'Web' ? page.getByRole('region', activeClosureName) : page.getByRole('dialog', activeClosureName);
        const countedCash = closure.getByRole('textbox', { name: /^Efectivo contado\b/i });
        const review = closure.getByRole('button', { name: 'Revisar cierre', exact: true });
        const expected = closure.getByText('Cierre Esperado', { exact: true });
        const detailHeading = page.getByRole('heading', { name: /^Detalles del Turno\b/ });
        const contextUrl = page.url();
        const progress = closure.locator('ol');
        const currentStep = progress.locator('[aria-current="step"]');
        const audit = async (step: 'count' | 'review' | 'decision') => {
          const scope = surface === 'Web' ? '#shift-close-page' : '[role="dialog"][aria-modal="true"]';
          const { violations } = await new AxeBuilder({ page }).include(scope).analyze();
          await testInfo.attach(`${step}-axe-violations.json`, {
            body: JSON.stringify(violations, null, 2), contentType: 'application/json',
          });
          expect.soft(violations.filter(({ impact }) => impact === 'serious' || impact === 'critical'),
            `Do not waive serious or critical findings in ${step}.`).toEqual([]);
          await expect.soft.poll(() => closure.evaluate(element => {
            const { left, right } = element.getBoundingClientRect();
            return Math.max(-left, right - document.documentElement.clientWidth, element.scrollWidth - element.clientWidth);
          }), { message: `The ${step} ${presentation} fits without horizontal scrolling` }).toBeLessThanOrEqual(1);
        };

        const shiftScope = surface === 'POS' ? { shift_id: shiftId } : {};
        await open.press('Enter');
        if (surface === 'Web') {
          await expect(closure).toHaveAttribute('id', 'shift-close-page');
          await expect(closure.getByRole('heading', closureName)).toBeVisible();
          await expect(dialog).toBeHidden();
          await expect(detailHeading).toBeHidden();
          await expect(open).toBeHidden();
          await expect(page).toHaveURL(contextUrl);
          await expect(progress.getByRole('listitem')).toHaveText([/\bConteo\b/i, /\bRevisión\b/i, /\bResultado\b/i]);
          await expect(currentStep).toContainText(/\bConteo\b/i);
        } else {
          await expect(dialog).toHaveAttribute('aria-modal', 'true');
          await expect(dialog.getByRole('heading', closureName)).toBeVisible();
          await expect(dialog.getByText(new RegExp(`#${shiftId}\\b`))).toBeVisible();
          await expect(progress.getByRole('listitem')).toHaveText([/\bConteo\b/i, /\bRevisión\b/i, /\bResultado\b/i]);
          await expect(currentStep).toContainText(/\bConteo\b/i);
          await expect(countedCash.and(dialog.locator('input'))).toHaveAttribute('inputmode', 'decimal');
          await expect.poll(() => dialog.evaluate(element => {
            const { top, left, bottom, right } = element.getBoundingClientRect();
            return Math.max(Math.abs(top), Math.abs(left), Math.abs(bottom - window.innerHeight), Math.abs(right - window.innerWidth));
          })).toBeLessThanOrEqual(1);
        }
        await expect(countedCash).toBeFocused();
        await expect(countedCash).toHaveAttribute('aria-required', 'true');
        await expect(expected).toBeHidden();
        await audit('count');

        await page.keyboard.type('0');
        const [zeroReview] = await Promise.all([
          page.waitForRequest(r => new URL(r.url()).pathname === reviewPath),
          (surface === 'Web' ? review : countedCash).press('Enter'),
        ]);
        expect(zeroReview.method()).toBe('POST');
        expect(zeroReview.postDataJSON()).toEqual({ closing_balance: expect.stringMatching(/^0(?:\.0+)?$/), exceptional: false, ...shiftScope });
        await expect(expected).toBeVisible();
        await expect.poll(() => closure.evaluate(element => element.contains(document.activeElement))).toBe(true);
        const confirm = closure.getByRole('button', { name: 'Confirmar cierre', exact: true });
        const exceptionalReview = closure.getByRole('button', { name: 'Revisar cierre excepcional', exact: true });
        const exceptionalConfirm = closure.getByRole('button', { name: 'Confirmar cierre excepcional', exact: true });
        const reason = closure.getByRole('textbox', { name: /^Motivo del cierre excepcional\b/i });
        await expect(confirm).toBeHidden();
        await expect(reason).toBeHidden();
        await expect(exceptionalConfirm).toBeHidden();
        await expect(currentStep).toContainText(/\bRevisión\b/i);
        await audit('review');

        const [exceptionalZero] = await Promise.all([
          page.waitForRequest(r => new URL(r.url()).pathname === reviewPath),
          exceptionalReview.press('Enter'),
        ]);
        expect(exceptionalZero.method()).toBe('POST');
        expect(exceptionalZero.postDataJSON()).toEqual({ closing_balance: expect.stringMatching(/^0(?:\.0+)?$/), exceptional: true, ...shiftScope });
        await expect(reason).toHaveAttribute('aria-required', 'true');
        await expect(reason).not.toHaveAttribute('aria-invalid', 'true');
        await expect(exceptionalConfirm).toBeEnabled();
        await expect(confirm).toBeHidden();
        await expect(currentStep).toContainText(/\bRevisión\b/i);
        await expect.poll(() => closure.evaluate(element => element.contains(document.activeElement))).toBe(true);
        await audit('decision');

        await closure.getByRole('button', { name: 'Volver a revisión', exact: true }).press('Enter');
        await expect(reason).toBeHidden();
        await expect(exceptionalConfirm).toBeHidden();
        await closure.getByRole('button', { name: 'Volver a contar', exact: true }).press('Enter');
        await expect(countedCash).toHaveValue('0');
        await expect(countedCash).toBeFocused();
        await expect(expected).toBeHidden();
        await expect(confirm).toBeHidden();
        await expect(exceptionalConfirm).toBeHidden();
        await expect(currentStep).toContainText(/\bConteo\b/i);
        const posNotes = dialog.getByRole('textbox', { name: /^Notas de cierre\b/i });
        if (surface === 'POS') await posNotes.fill('Recontei o caixa');
        await page.keyboard.press('Escape');
        if (surface === 'Web') {
          const keepCounting = page.getByRole('button', { name: 'Seguir contando', exact: true });
          const discard = page.getByRole('button', { name: 'Descartar conteo', exact: true });
          await expect(discard).toBeVisible();
          await keepCounting.press('Enter');
          await expect(discard).toBeHidden();
          await expect(countedCash).toHaveValue('0');
          await closure.getByRole('button', { name: 'Cancelar', exact: true }).press('Enter');
          await discard.press('Enter');
          await expect(discard).toBeHidden();
          await expect(detailHeading).toBeVisible();
          await expect(page).toHaveURL(contextUrl);
        } else {
          const keepCounting = page.getByRole('button', { name: 'Seguir contando', exact: true });
          const discard = page.getByRole('button', { name: 'Descartar conteo', exact: true });
          await expect(discard).toBeVisible();
          await keepCounting.press('Enter');
          await expect(discard).toBeHidden();
          await expect(countedCash).toHaveValue('0');
          await expect(posNotes).toHaveValue('Recontei o caixa');
          await closure.getByRole('button', { name: 'Cancelar', exact: true }).press('Enter');
          await discard.press('Enter');
          await expect(discard).toBeHidden();
          await expect(page).toHaveURL(contextUrl);
        }
        await expect(closure).toBeHidden();
        await expect(open).toBeFocused();
        if (surface === 'POS') {
          await open.press('Enter');
          await expect(countedCash).toHaveValue('');
          await expect(posNotes).toHaveValue('');
          await expect(countedCash).toBeFocused();
        }
      });
    }
  }
}
