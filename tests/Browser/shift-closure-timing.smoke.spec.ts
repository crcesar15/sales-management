import { expect, test, type Request } from '@playwright/test';
import { signIn } from './helpers';
import { balancedPosClosure, closureFlows, expectWebResultRequest, openShiftClosurePage, shiftId, webClosureResult } from './shift-closure';

const lateExplanation = /^Cierre fuera del día comercial$/i;
const unknownExplanation = /no se conoce el día comercial original|día comercial (?:original )?desconocido/i;
const originalDay = /2026-01-15|15[/-]01[/-]2026/;
const registration = /(?:2026-01-16|16[/-]01[/-]2026).*:\s*15\b/;

for (const surface of ['Web', 'POS'] as const) {
  for (const closureTiming of ['late', 'unknown'] as const) {
    for (const mayManage of [true, false]) {
      const outcome = closureTiming === 'late'
        ? `closes ordinarily at 00:15 ${mayManage ? 'with' : 'without'} shift.manage`
        : mayManage ? 'requires fresh exceptional review and a reason' : 'escalates without shift.manage';
      test(`${surface} ${closureTiming} at exact equality ${outcome}`, async ({ page }) => {
        await signIn(page);
        const { trigger, reviewPath, closePath, exceptionalClosePath } = closureFlows[surface];
        const late = closureTiming === 'late';
        const timing = {
          business_date: late ? '2026-01-15' : null,
          business_timezone: late ? 'America/La_Paz' : null,
          closure_timing: closureTiming,
        };
        const closedAt = '2026-01-16T04:15:00.000000Z'; // 00:15 in the recorded zone, not the original day.
        const reasonText = 'Volví a contar; no hay registro del día original.';
        const ordinaryToken = 'ordinary-timing-review';
        const exceptionalToken = 'exceptional-timing-review';
        const { review, result } = balancedPosClosure('');
        const count = review.exact.closing_balance;
        const exact = { closing_balance: count, expected_closing: review.exact.expected_closing, difference: review.exact.difference };
        const status = late ? 'closed' : 'forced_close';
        const webResult = webClosureResult(exact, true, status, timing, closedAt);
        const posResult = {
          shift: {
            ...result.shift, ...timing, status, closed_at: closedAt, discrepancy_reason: late ? null : reasonText,
            user: webResult.data.user, closed_by: webResult.data.closed_by,
          },
          summary: { ...result.summary, ...timing },
        };
        const reviews: Request[] = [];
        const confirmations: Request[] = [];
        await page.route(`**${reviewPath}`, route => {
          const request = route.request();
          reviews.push(request);
          const exceptional = request.postDataJSON().exceptional === true;
          return route.fulfill({ json: { data: { ...review, ...timing, review_token: exceptional ? exceptionalToken : ordinaryToken } } });
        });
        for (const path of new Set([closePath, exceptionalClosePath])) {
          await page.route(`**${path}`, route => {
            const request = route.request();
            confirmations.push(request);
            const payload = request.postDataJSON();
            const permitted = late
              ? path === closePath && payload.review_token === ordinaryToken && payload.discrepancy_reason == null
                && (surface !== 'POS' || payload.exceptional === false)
              : mayManage && path === exceptionalClosePath && payload.review_token === exceptionalToken
                && payload.discrepancy_reason === reasonText && (surface !== 'POS' || payload.exceptional === true);
            if (!permitted) {
              return route.fulfill({ status: 422, json: { message: 'The shift cannot be closed.' } });
            }
            return route.fulfill({ json: surface === 'Web' ? webResult : posResult });
          });
        }
        await openShiftClosurePage(page, surface, mayManage, timing);
        const origin = page.url();
        const closure = page.getByRole(surface === 'Web' ? 'region' : 'dialog', {
          name: /^(Cerrar turno|Forzar cierre de turno|Confirmar cierre excepcional|Turno cerrado)$/i,
        });
        const counted = closure.getByRole('textbox', { name: /^Efectivo contado\b/i });
        const button = (name: string) => closure.getByRole('button', { name, exact: true });
        const ordinaryConfirm = button('Confirmar cierre');
        const exceptionalReview = button('Revisar cierre excepcional');
        const exceptionalConfirm = button('Confirmar cierre excepcional');
        const reason = closure.getByRole('textbox', { name: /^Motivo del cierre excepcional\b/i });
        const finish = button('Finalizar');
        const step = closure.locator('ol [aria-current="step"]');
        const shiftScope = surface === 'POS' ? { shift_id: shiftId } : {};
        const success = closure.getByRole('heading', {
          name: surface === 'Web' ? /^Turno cerrado$/i : late ? /^Turno cerrado exitosamente$/i : /^Turno cerrado forzosamente$/i,
        });

        await page.getByRole('button', { name: trigger, exact: true }).press('Enter');
        await expect(counted).toBeFocused();
        await counted.fill(count);
        const [ordinary] = await Promise.all([
          page.waitForRequest(r => new URL(r.url()).pathname === reviewPath),
          (surface === 'Web' ? button('Revisar cierre') : counted).press('Enter'),
        ]);
        expect(ordinary.method()).toBe('POST');
        expect(ordinary.postDataJSON()).toEqual({ closing_balance: count, exceptional: false, ...shiftScope });
        await expect(closure.getByText('Cierre Esperado', { exact: true })).toBeVisible();
        if (late) await expect(ordinaryConfirm).toBeEnabled();
        else await expect(ordinaryConfirm).toBeHidden();
        await expect(closure.getByText(late ? lateExplanation : unknownExplanation)).toBeVisible();
        await expect(closure.getByText(late ? unknownExplanation : lateExplanation)).toBeHidden();
        if (late) {
          await expect(closure.getByText('Día comercial', { exact: true })).toBeVisible();
          await expect(closure.getByText(originalDay)).toBeVisible();
        } else {
          await expect(closure.getByText(originalDay)).toBeHidden();
        }
        await expect(reason).toBeHidden();
        await expect(exceptionalConfirm).toBeHidden();
        await expect(success).toBeHidden();
        await expect(finish).toBeHidden();

        if (!late && !mayManage) {
          await expect(closure.getByText('Necesitás ayuda para cerrar', { exact: true })).toBeVisible();
          await expect(closure.getByText(/persona autorizada.*turno sigue abierto/i)).toBeVisible();
          await expect(exceptionalReview).toBeHidden();
          await expect(button('Salir sin cerrar')).toBeEnabled();
          await button('Volver a contar').press('Enter');
          await expect(counted).toHaveValue(count);
          await expect(counted).toBeFocused();
          await expect(page).toHaveURL(origin);
          expect(reviews).toHaveLength(1);
          expect(confirmations).toHaveLength(0);
          return;
        }

        if (late) {
          await expect(exceptionalReview).toBeHidden();
        } else {
          const [fresh] = await Promise.all([
            page.waitForRequest(r => new URL(r.url()).pathname === reviewPath),
            exceptionalReview.press('Enter'),
          ]);
          expect(fresh.method()).toBe('POST');
          expect(fresh.postDataJSON()).toEqual({ closing_balance: count, exceptional: true, ...shiftScope });
          await expect(ordinaryConfirm).toBeHidden();
          await expect(reason).toHaveAttribute('aria-required', 'true');
          await reason.fill('   ');
          await exceptionalConfirm.press('Enter');
          await expect(reason).toHaveAttribute('aria-invalid', 'true');
          await expect(reason).toBeFocused();
          await expect(success).toBeHidden();
          await expect(finish).toBeHidden();
          expect(confirmations).toHaveLength(0);
          await reason.fill(reasonText);
        }
        const [response] = await Promise.all([
          page.waitForResponse(r => new URL(r.url()).pathname === (late ? closePath : exceptionalClosePath)),
          (late ? ordinaryConfirm : exceptionalConfirm).press('Enter'),
        ]);
        expect(response.status()).toBe(200);
        const request = response.request();
        expect(request.method()).toBe('PATCH');
        if (surface === 'Web') expectWebResultRequest(request);
        expect(request.postDataJSON()).toMatchObject({
          closing_balance: count, review_token: late ? ordinaryToken : exceptionalToken,
          discrepancy_reason: late ? null : reasonText,
          ...(surface === 'POS' ? { exceptional: !late } : {}),
        });
        expect(confirmations).toHaveLength(1);
        await expect(success).toBeVisible();
        await expect(step).toContainText('Resultado');
        await expect(closure.getByText(webResult.data.closed_by.full_name, { exact: true })).toHaveCount(2);
        await expect(closure.getByText(/^[^\d]*15[.,]2550{0,3}$/)).toHaveCount(2);
        await expect(closure.getByText(/^[^\d]*0[.,]0{2,6}$/)).toBeVisible();
        await expect(closure.getByText(registration)).toBeVisible();
        const closingTime = closure.locator(`time[datetime="${closedAt}"]`);
        await expect(closingTime).toBeVisible();
        await expect(closingTime).toContainText(late ? /\b00:15\b/ : /\b04:15\b/);
        await expect(closingTime).toContainText(late ? 'America/La_Paz' : /\bUTC\b/);
        await expect(closure.getByText('Día comercial', { exact: true })).toBeVisible();
        if (late) {
          await expect(closure.locator('time[datetime="2026-01-15"]')).toHaveText(originalDay);
          if (surface === 'Web') await expect(closure.getByText('Cierre ordinario', { exact: true })).toBeVisible();
        } else {
          await expect(closure.getByText('Desconocido', { exact: true })).toBeVisible();
          await expect(closure.getByText(unknownExplanation)).toBeVisible();
          await expect(closure.getByText(originalDay)).toBeHidden();
        }
        await expect(ordinaryConfirm).toBeHidden();
        await expect(exceptionalConfirm).toBeHidden();
        await expect(page).toHaveURL(origin);
        await finish.press('Enter');
        await expect(page).toHaveURL(surface === 'Web' ? '/shifts' : '/home');
        await expect(closure).toBeHidden();
        expect(reviews).toHaveLength(late ? 1 : 2);
        expect(confirmations).toHaveLength(1);
      });
    }
  }
}
