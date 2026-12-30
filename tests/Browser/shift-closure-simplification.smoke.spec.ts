import { expect, test, type Page, type Request } from '@playwright/test';
import { signIn } from './helpers';
import { balancedPosClosure, closureFlows, expectWebResultRequest, openShiftClosurePage, shiftId, webClosureResult } from './shift-closure';

type Surface = keyof typeof closureFlows;
const openingName = /^(Cerrar turno|Forzar cierre de turno|Confirmar cierre excepcional|Turno cerrado)$/i;
const expectedCash = 'Cierre Esperado';
const count = '15.255';
const isPath = (path: string) => (request: Request) => new URL(request.url()).pathname === path;

function closingControls(page: Page, surface: Surface) {
  const closure = page.getByRole(surface === 'Web' ? 'region' : 'dialog', { name: openingName });
  const button = (name: string) => closure.getByRole('button', { name, exact: true });
  const counted = closure.getByRole('textbox', { name: /^Efectivo contado\b/i });
  const review = (surface === 'Web' ? button('Revisar cierre') : counted);
  return { closure, button, counted, review };
}

for (const surface of ['Web', 'POS'] as const) {
  const { trigger, reviewPath, closePath, exceptionalClosePath, discardPath } = closureFlows[surface];
  const shiftScope = surface === 'POS' ? { shift_id: shiftId } : {};

  for (const reviewKind of ['cash shortage', 'total-only QR difference'] as const) {
    test(`${surface} count and authorized exceptional review: ${reviewKind}`, async ({ page }) => {
      await page.setViewportSize({ width: 834, height: 1194 }); // tablet portrait
      await signIn(page);
      const qrOnly = reviewKind === 'total-only QR difference';
      const finalCount = qrOnly ? count : '15.155';
      const { review: baseReview, result } = balancedPosClosure('');
      const exact = { closing_balance: finalCount, expected_closing: count, difference: qrOnly ? '0.00' : '-0.10' };
      const qrReview = qrOnly ? { qr_review: {
        attested: true, pending: [], aggregate: { expected_total: '30.00', confirmed_total: '29.75', difference: '-0.25' },
      } } : {};
      const receipts = qrOnly ? [{ receipt_id: 62001, received_amount: '15.00' }, { receipt_id: 62002, received_amount: '15.00' }] : [];
      const web = webClosureResult(exact, true, 'forced_close');
      const reviewRequests: Request[] = [];
      const closeRequests: Request[] = [];
      await page.route(`**${reviewPath}`, route => {
        const request = route.request();
        reviewRequests.push(request);
        const firstCount = !qrOnly && reviewRequests.length === 1;
        return route.fulfill({ json: { data: {
          ...baseReview, qr_receipts: receipts,
          exact: { ...baseReview.exact, ...exact, ...(firstCount ? { closing_balance: '15.055', difference: '-0.20' } : {}) },
          review_token: `review-${reviewRequests.length}`,
        } } });
      });
      for (const path of new Set([closePath, exceptionalClosePath])) {
        await page.route(`**${path}`, route => {
          closeRequests.push(route.request());
          return route.fulfill({ json: surface === 'Web' ? { data: { ...web.data, ...qrReview } } : {
            shift: { ...result.shift, ...exact, status: 'forced_close', exact: { ...result.shift.exact, ...exact } },
            summary: { ...result.summary, ...qrReview },
          } });
        });
      }
      await openShiftClosurePage(page, surface, true);
      const { closure, button, counted, review } = closingControls(page, surface);
      const ordinary = button('Confirmar cierre');
      const exceptional = button('Confirmar cierre excepcional');
      const reason = closure.getByRole('textbox', { name: /^Motivo del cierre excepcional\b/i });
      const qr = closure.getByRole('group', { name: 'Revisar recibos QR', exact: true });
      const qrTotal = qr.getByRole('textbox', { name: /^Total QR confirmado\b/i });
      const attest = qr.getByRole('checkbox', { name: 'Comparé los recibos QR con la cuenta o el proveedor.' });
      const expected = closure.getByText(expectedCash, { exact: true });
      const submitReview = async (countedAmount: string, exceptionalMode = false) => {
        if (!exceptionalMode) await counted.fill(countedAmount);
        const [request] = await Promise.all([
          page.waitForRequest(isPath(reviewPath)),
          (exceptionalMode ? button('Revisar cierre excepcional') : review).press('Enter'),
        ]);
        expect(request.method()).toBe('POST');
        expect(request.postDataJSON()).toEqual({ closing_balance: countedAmount, exceptional: exceptionalMode, ...shiftScope });
      };

      await page.getByRole('button', { name: trigger, exact: true }).press('Enter');
      await expect(counted).toBeFocused();
      await expect(expected).toBeHidden();
      await expect(qr).toBeHidden();
      await expect(ordinary).toBeHidden();
      await expect(exceptional).toBeHidden();
      expect(reviewRequests).toHaveLength(0);

      if (!qrOnly) {
        await submitReview('15.055');
        await expect(expected).toBeVisible();
        await expect(closure.getByText(/-0[.,]20+$/)).toBeVisible();
        await button('Volver a contar').press('Enter');
        await expect(counted).toHaveValue('15.055');
        await expect(counted).toBeFocused();
        await expect(expected).toBeHidden();
      }
      await submitReview(finalCount);
      await expect(expected).toBeVisible();
      await expect(reason).toBeHidden();
      await expect(exceptional).toBeHidden();
      if (qrOnly) {
        await expect(ordinary).toBeDisabled(); // Cash equality does not attest QR.
        await qrTotal.fill('29.75');
        await attest.check();
        await expect(qr.getByText(/-0[.,]250*$/)).toBeVisible();
        await expect(closure.getByText('Una diferencia pendiente en el total QR requiere un cierre excepcional.')).toBeVisible();
      } else {
        await expect(closure.getByText(/-0[.,]10+$/)).toBeVisible();
      }
      await expect(ordinary).toBeHidden();
      expect(closeRequests).toHaveLength(0);

      await submitReview(finalCount, true);
      await expect(reason).toHaveAttribute('aria-required', 'true');
      const explanation = qrOnly ? 'El proveedor confirma 29.75, sin identificar un recibo.' : 'Reconté el efectivo y persiste un faltante de 0.10.';
      await reason.fill(explanation);
      if (qrOnly) {
        await expect(qrTotal).toHaveValue('29.75');
        await expect(attest).not.toBeChecked();
        await expect(exceptional).toBeDisabled();
        await attest.check();
      }
      expect(closeRequests).toHaveLength(0);
      const [request] = await Promise.all([
        page.waitForRequest(isPath(exceptionalClosePath)),
        exceptional.press('Enter'),
      ]);
      expect(request.method()).toBe('PATCH');
      if (surface === 'Web') expectWebResultRequest(request);
      expect(request.postDataJSON()).toEqual({
        closing_balance: finalCount, closing_notes: null, discrepancy_reason: explanation,
        review_token: qrOnly ? 'review-2' : 'review-3', ...(surface === 'POS' ? { exceptional: true } : {}),
        ...(qrOnly ? { qr_review: { attested: true, confirmed_total: '29.75', pending: [] } } : {}),
      });
      await expect(closure.getByRole('heading', { name: surface === 'Web' ? 'Turno cerrado' : 'Turno cerrado forzosamente', exact: true })).toBeVisible();
      if (qrOnly) {
        const evidence = closure.getByRole('region', { name: 'Revisión de QR registrada', exact: true });
        await expect(evidence.getByText('Diferencia QR', { exact: true })).toBeVisible();
        await expect(evidence.getByText(/-0[.,]250*$/)).toBeVisible();
        await expect(evidence.getByText(/29[.,]750*$/)).toBeVisible();
        await expect(evidence.getByText(/Recibo QR #/i)).toBeHidden();
        await expect(closure.getByText(/^[^\d-]*0[.,]0+$/)).toBeVisible();
      } else {
        await expect(closure.getByText(/-0[.,]10+$/)).toBeVisible();
      }
      expect(reviewRequests).toHaveLength(qrOnly ? 2 : 3);
      expect(closeRequests).toHaveLength(1);
    });
  }

  test(`${surface} stale discard releases consent and only a newly confirmed group can be submitted`, async ({ page }) => {
    await page.setViewportSize({ width: 1194, height: 834 }); // tablet landscape
    await signIn(page);
    const colleague = surface === 'Web';
    const reasonText = 'La cajera está ausente; revisé los borradores impagos.';
    const stale = 'La lista de borradores revisados cambió. No se descartó ninguno. Revisá la lista actualizada antes de volver a confirmar.';
    const original = [63001, 63002];
    const updated = [63002, 63003];
    const { review: baseReview } = balancedPosClosure('');
    const reviews: Request[] = [];
    const discards: Request[] = [];
    const closes: Request[] = [];
    const refreshGate = Promise.withResolvers<void>();
    await page.route(`**${reviewPath}`, async route => {
      reviews.push(route.request());
      const sequence = reviews.length;
      if (sequence === 2) await refreshGate.promise;
      return route.fulfill({ json: { data: {
        ...baseReview, review_token: `draft-review-${sequence}`, open_drafts_count: sequence < 3 ? 3 : 1,
        discardable_draft_ids: sequence === 1 ? original : sequence === 2 ? updated : [],
        draft_discard_requires_reason: colleague,
      } } });
    });
    await page.route(`**${discardPath}`, route => {
      discards.push(route.request());
      return discards.length === 1
        ? route.fulfill({ status: 422, json: { message: stale } })
        : route.fulfill({ json: { discarded_count: updated.length } });
    });
    for (const path of new Set([closePath, exceptionalClosePath])) {
      await page.route(`**${path}`, route => {
        closes.push(route.request());
        return route.fulfill({ status: 422, json: { message: 'Unresolved drafts still block closure.' } });
      });
    }
    await openShiftClosurePage(page, surface, true, undefined, { colleague });
    const { closure, button, counted, review } = closingControls(page, surface);
    const openDiscard = button('Revisar descarte de borradores');
    const dialog = page.getByRole(colleague ? 'dialog' : 'alertdialog', { name: 'Descartar borradores revisados', exact: true });
    const reject = dialog.getByRole('button', { name: 'No descartar ninguno (recomendado)', exact: true });
    const accept = dialog.getByRole('button', { name: 'Descartar borradores revisados', exact: true });
    const reason = dialog.getByRole('textbox', { name: 'Motivo del descarte de borradores', exact: true });
    const list = closure.getByRole('listitem').filter({ hasText: /^Venta #\d+$/ });
    const expectBlocked = async () => {
      await expect(closure.getByRole('heading', { name: 'Los borradores deben resolverse antes de cerrar' })).toBeVisible();
      await expect(closure.getByText('Hay 1 borradores que no se pueden descartar aquí y aún impiden el cierre.', { exact: true })).toBeVisible();
      await expect(button('Confirmar cierre')).toBeHidden();
      await expect(button('Confirmar cierre excepcional')).toBeHidden();
      await expect(button('Revisar cierre excepcional')).toBeHidden();
    };
    const expectDiscard = (request: Request, saleIds: number[]) => {
      expect(request.method()).toBe(colleague ? 'PATCH' : 'DELETE');
      expect(request.postDataJSON()).toEqual({ sale_ids: saleIds, ...(colleague ? { reason: reasonText } : {}) });
    };

    await page.getByRole('button', { name: colleague ? 'Forzar Cierre de Turno' : trigger, exact: true }).press('Enter');
    await counted.fill(count);
    await review.press('Enter');
    await expect(list).toHaveText(original.map(id => `Venta #${id}`));
    await expectBlocked();
    await openDiscard.press('Enter');
    await expect(reject).toBeFocused();
    await expect(dialog.getByText('¿Descartar los 2 borradores revisados? Esta acción no cierra el turno.')).toBeVisible();
    await reject.press('Enter');
    await expect(dialog).toBeHidden();
    await expect(list).toHaveText(original.map(id => `Venta #${id}`));
    expect(discards).toHaveLength(0);
    expect(reviews).toHaveLength(1);

    await openDiscard.press('Enter');
    if (colleague) {
      await expect(reason).toHaveAttribute('aria-required', 'true');
      await reason.fill('   ');
      await accept.press('Enter');
      await expect(reason).toHaveAttribute('aria-invalid', 'true');
      await expect(reason).toBeFocused();
      expect(discards).toHaveLength(0);
      await reason.fill(reasonText);
    } else {
      await expect(reason).toBeHidden();
    }
    try {
      const [response] = await Promise.all([
        page.waitForResponse(response => isPath(discardPath)(response.request())),
        page.waitForRequest(isPath(reviewPath)),
        accept.press('Enter'),
      ]);
      expect(response.status()).toBe(422);
      expectDiscard(response.request(), original);
      await expect(dialog).toBeHidden();
      await expect(openDiscard).toBeHidden();
      await expect(list).toHaveCount(0);
    } finally {
      refreshGate.resolve();
    }
    await expect(list).toHaveText(updated.map(id => `Venta #${id}`));
    await expect(closure.getByRole('alert')).toHaveText(stale);
    await expectBlocked();
    expect(discards).toHaveLength(1);

    await openDiscard.press('Enter');
    await expect(reject).toBeFocused();
    if (colleague) {
      await expect(reason).toHaveValue('');
      await reason.fill(reasonText);
    }
    expect(discards).toHaveLength(1);
    const [accepted] = await Promise.all([
      page.waitForResponse(response => isPath(discardPath)(response.request())),
      accept.press('Enter'),
    ]);
    expect(accepted.status()).toBe(200);
    expectDiscard(accepted.request(), updated);
    await expect(dialog).toBeHidden();
    await expect(openDiscard).toBeHidden();
    await expect(list).toHaveCount(0);
    await expect(closure.getByText('Aún hay 1 borradores guardados abiertos para este turno', { exact: true })).toBeVisible();
    await expectBlocked();
    expect(discards).toHaveLength(2);
    expect(reviews.map(request => request.postDataJSON())).toEqual(Array.from({ length: 3 }, () => ({
      closing_balance: count, exceptional: colleague, ...shiftScope,
    })));
    expect(closes).toHaveLength(0);
  });
}
