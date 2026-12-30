import { expect, test, type Locator, type Request } from '@playwright/test';
import { signIn } from './helpers';
import {
  balancedPosClosure, cashBreakdown, closureFlows, currentClosePath, expectWebResultRequest, openShiftClosurePage, shiftId, webClosureResult,
} from './shift-closure';

const balancedAmounts = { closing_balance: '15.255', expected_closing: '15.255', difference: '0.000' };
const microAmounts = { ...balancedAmounts, closing_balance: '15.255001', difference: '0.000001' };
const staleMessage = 'The cash breakdown changed or has not been reviewed. Refresh it and confirm the close again.';
const staleFeedback = 'El desglose de efectivo cambió o no se revisó. Actualízalo y confirma el cierre de nuevo.';

async function expectWebResult(closure: Locator, result: ReturnType<typeof webClosureResult>) {
  await expect(closure.locator('ol [aria-current="step"]')).toContainText('Resultado');
  await expect(closure.getByRole('heading', { name: /turno cerrado/i })).toBeVisible();
  await expect(closure.getByText(new RegExp(`#${result.data.id}\\b`))).toBeVisible();
  await expect(closure.getByText(result.data.user.full_name, { exact: true })).toHaveCount(2);
  await expect(closure.getByText(/^(Cajero|Titular)$/)).toBeVisible();
  await expect(closure.getByText(/^(Cerrado por|Cerró)$/)).toBeVisible();
  await expect(closure.getByText(/(?:2026-01-15|15[/-]01[/-]2026).*:\s*37\b/)).toBeVisible();
  await expect(closure.getByText('Cierre Esperado', { exact: true })).toBeVisible();
  await expect(closure.getByText('Efectivo contado', { exact: true })).toBeVisible();
  await expect(closure.getByText(/^(Diferencia|Sobrante)$/)).toBeVisible();
  if (result.data.status === 'forced_close') {
    await expect(closure.getByText(/^(Cierre excepcional|Cierre forzado|Turno cerrado forzosamente)$/i)).toBeVisible();
    await expect(closure.getByText(/^[^\d]*15[.,]255001$/)).toBeVisible();
    await expect(closure.getByText(/^[^\d]*15[.,]2550{0,3}$/)).toBeVisible();
    await expect(closure.getByText(/^[^\d]*0[.,]000001$/)).toBeVisible();
  } else {
    await expect(closure.getByText(/^[^\d]*15[.,]2550{0,3}$/)).toHaveCount(2);
    await expect(closure.getByText(/^[^\d]*0[.,]0{2,6}$/)).toBeVisible();
  }
}

for (const surface of ['Web', 'POS'] as const) {
  test(`${surface} protects disclosure and re-reviews an exact micro-difference before exceptional confirmation`, async ({ page }) => {
    await signIn(page);
    const { trigger, reviewPath, closePath, exceptionalClosePath } = closureFlows[surface];
    const count = microAmounts.closing_balance;
    const ordinaryToken = 'ordinary-cash-review';
    const exceptionalToken = 'exceptional-cash-review';
    const notes = 'Conteo verificado';
    const reasonText = 'Sobrante confirmado al volver a contar';
    const reviews: Request[] = [];
    const confirmations: Request[] = [];
    const committed = webClosureResult(microAmounts, true, 'forced_close');
    await page.route(`**${reviewPath}`, route => {
      const request = route.request();
      reviews.push(request);
      const exceptional = request.postDataJSON().exceptional === true;
      return route.fulfill({ json: { data: {
        ...cashBreakdown,
        expected_closing: 15.255,
        review_token: exceptional ? exceptionalToken : ordinaryToken,
        exact: { ...cashBreakdown.exact, ...microAmounts },
      } } });
    });
    for (const path of new Set([closePath, exceptionalClosePath])) {
      await page.route(`**${path}`, route => {
        const request = route.request();
        confirmations.push(request);
        const payload = request.postDataJSON();
        expect(path).toBe(exceptionalClosePath);
        if (surface === 'Web') expectWebResultRequest(request);
        else expect(payload.exceptional).toBe(true);
        expect(payload).toMatchObject({
          closing_balance: count, discrepancy_reason: reasonText, closing_notes: notes, review_token: exceptionalToken,
        });
        if (surface === 'Web') return route.fulfill({ json: committed });
        // Simulate composition changing after the exceptional review; the close did not commit.
        return route.fulfill({ status: 422, json: { message: staleMessage } });
      });
    }
    await openShiftClosurePage(page, surface, true);

    const missingEvidence = /Algunos cobros históricos en efectivo/;
    if (surface === 'Web') await expect(page.getByText(missingEvidence)).toBeVisible();
    await expect(page.getByText('Cierre Esperado', { exact: true })).toBeHidden();
    await page.getByRole('button', { name: trigger, exact: true }).click();
    const closure = page.getByRole(surface === 'Web' ? 'region' : 'dialog', {
      name: /^(Cerrar turno|Forzar cierre de turno|Confirmar cierre excepcional|Turno cerrado)$/i,
    });
    const countedCash = closure.getByRole('textbox', { name: /^Efectivo contado\b/i });
    const review = closure.getByRole('button', { name: 'Revisar cierre', exact: true });
    const confirm = closure.getByRole('button', { name: 'Confirmar cierre', exact: true });
    const exceptionalReview = closure.getByRole('button', { name: 'Revisar cierre excepcional', exact: true });
    const exceptionalConfirm = closure.getByRole('button', { name: 'Confirmar cierre excepcional', exact: true });
    const reason = closure.getByRole('textbox', { name: /^Motivo del cierre excepcional\b/i });
    const finish = closure.getByRole('button', { name: 'Finalizar', exact: true });
    const expected = closure.getByText('Cierre Esperado', { exact: true });
    const origin = page.url();

    if (surface === 'POS') await expect(closure.getByText(new RegExp(`#${shiftId}\\b`))).toBeVisible();
    const shiftScope = surface === 'POS' ? { shift_id: shiftId } : {};
    await expect(countedCash).toHaveValue('');
    await expect(expected).toBeHidden();
    await expect(confirm).toBeHidden();
    await review.click();
    await expect(countedCash).toHaveAccessibleDescription('El saldo de cierre es obligatorio');
    await expect(expected).toBeHidden();
    expect(reviews).toHaveLength(0);
    expect(confirmations).toHaveLength(0);

    await countedCash.fill(count);
    await closure.getByRole('textbox', { name: /^Notas de cierre\b/i }).fill(notes);
    const [summaryRequest] = await Promise.all([
      page.waitForRequest(r => new URL(r.url()).pathname === reviewPath),
      review.click(),
    ]);
    expect(summaryRequest.method()).toBe('POST');
    expect(summaryRequest.postDataJSON()).toEqual({ closing_balance: count, exceptional: false, ...shiftScope });
    await expect(expected).toBeVisible();
    await expect(closure.getByText(missingEvidence)).toBeVisible();
    await expect(closure.getByText(/Sobrante:\s*.*0\.000001/)).toBeVisible();
    await expect(confirm).toBeHidden();
    await expect(reason).toBeHidden();
    await expect(exceptionalConfirm).toBeHidden();
    await expect(finish).toBeHidden();
    await expect(exceptionalReview).toBeEnabled();

    const [freshReview] = await Promise.all([
      page.waitForRequest(r => new URL(r.url()).pathname === reviewPath),
      exceptionalReview.click(),
    ]);
    expect(freshReview.method()).toBe('POST');
    expect(freshReview.postDataJSON()).toEqual({ closing_balance: count, exceptional: true, ...shiftScope });
    await expect(reason).toBeVisible();
    await expect(confirm).toBeHidden();
    await expect(exceptionalReview).toBeHidden();
    await expect(exceptionalConfirm).toHaveCount(1);
    await expect(reason).toHaveAttribute('aria-required', 'true');
    await reason.fill('   ');
    await exceptionalConfirm.click();
    await expect(reason).toHaveAttribute('aria-invalid', 'true');
    await expect(reason).toBeFocused();
    expect(reviews).toHaveLength(2);
    expect(confirmations).toHaveLength(0);

    await reason.fill(reasonText);
    const nativePrompts: string[] = [];
    page.on('dialog', async dialog => {
      nativePrompts.push(dialog.type());
      await dialog.dismiss();
    });
    const [response] = await Promise.all([
      page.waitForResponse(r => new URL(r.url()).pathname === exceptionalClosePath),
      exceptionalConfirm.click(),
    ]);
    expect(response.request().method()).toBe('PATCH');
    expect(nativePrompts).toEqual([]);
    await expect(page.getByRole('alertdialog')).toHaveCount(0);
    await expect(page.getByRole('dialog')).toHaveCount(surface === 'Web' ? 0 : 1);
    await expect(page).toHaveURL(origin);
    if (surface === 'Web') {
      expect(response.status()).toBe(200);
      await expectWebResult(closure, committed);
      await expect(exceptionalConfirm).toBeHidden();
      await finish.press('Enter');
      await expect(page).toHaveURL('/shifts');
      await expect(page.getByRole('heading', { name: 'Turnos', level: 1, exact: true })).toBeVisible();
    } else {
      expect(response.status()).toBe(422);
      await expect(closure.getByText(staleFeedback, { exact: true })).toBeVisible();
      await expect(finish).toBeHidden();
      await expect(exceptionalConfirm).toBeHidden();
      await expect(countedCash).toHaveValue(count);
      await expect(closure.locator('ol [aria-current="step"]')).toContainText('Conteo');
    }
    expect(confirmations).toHaveLength(1);
  });

  for (const openDrafts of [0, 2]) {
    test(`${surface} mismatch ${openDrafts ? 'with drafts blocks both paths' : 'without management only offers recount or escalation'}`, async ({ page }) => {
      await signIn(page);
      const { trigger, reviewPath, closePath, exceptionalClosePath } = closureFlows[surface];
      const reviews: Request[] = [];
      const confirmations: Request[] = [];
      const draftDiscards: Request[] = [];
      if (surface === 'POS') {
        await page.route('**/pos/session/shift/drafts', route => {
          draftDiscards.push(route.request());
          return route.fulfill({ status: 403, json: { message: 'Drafts were not discarded.' } });
        });
      }
      await page.route(`**${reviewPath}`, route => {
        reviews.push(route.request());
        return route.fulfill({ json: { data: {
          ...cashBreakdown, open_drafts_count: openDrafts, expected_closing: 15.255,
          review_token: 'ordinary-mismatch-review', exact: { ...cashBreakdown.exact, ...microAmounts },
        } } });
      });
      for (const path of new Set([closePath, exceptionalClosePath])) {
        await page.route(`**${path}`, route => {
          confirmations.push(route.request());
          return route.fulfill({ status: 422, json: { message: 'The shift cannot be closed.' } });
        });
      }
      await openShiftClosurePage(page, surface, openDrafts > 0);
      await page.getByRole('button', { name: trigger, exact: true }).click();
      const closure = page.getByRole(surface === 'Web' ? 'region' : 'dialog', { name: 'Cerrar Turno', exact: true });
      if (surface === 'POS') await expect(closure.getByText(new RegExp(`#${shiftId}\\b`))).toBeVisible();
      await closure.getByRole('textbox', { name: /^Efectivo contado\b/i }).fill(microAmounts.closing_balance);
      await closure.getByRole('button', { name: 'Revisar cierre', exact: true }).click();
      await expect(closure.getByText('Cierre Esperado', { exact: true })).toBeVisible();
      if (openDrafts) await expect(closure.getByText(/(borradores guardados abiertos|descartá la venta activa del POS)/i)).toBeVisible();
      else await expect(closure.getByText('Necesitás ayuda para cerrar', { exact: true })).toBeVisible();
      for (const name of ['Confirmar cierre', 'Revisar cierre excepcional', 'Confirmar cierre excepcional', 'Finalizar']) {
        await expect(closure.getByRole('button', { name, exact: true })).toBeHidden();
      }
      await expect(closure.getByRole('textbox', { name: /^Motivo del cierre excepcional\b/i })).toBeHidden();
      await closure.getByRole('button', { name: 'Volver a contar', exact: true }).click();
      await expect(closure.getByRole('textbox', { name: /^Efectivo contado\b/i })).toHaveValue(microAmounts.closing_balance);
      expect(reviews.map(request => request.postDataJSON())).toEqual([{
        closing_balance: microAmounts.closing_balance, exceptional: false,
        ...(surface === 'POS' ? { shift_id: shiftId } : {}),
      }]);
      expect(confirmations).toHaveLength(0);
      expect(draftDiscards).toHaveLength(0);
    });
  }
}

test('POS shows the committed balanced close until Finalizar at 1024×768', async ({ page }) => {
  await page.setViewportSize({ width: 1024, height: 768 });
  await signIn(page);
  const { trigger, reviewPath, closePath } = closureFlows.POS;
  const notes = 'Conteo verificado';
  const { review, result } = balancedPosClosure(notes);
  const count = review.exact.closing_balance;
  const confirmations: Request[] = [];
  await page.route(`**${reviewPath}`, route => route.fulfill({ json: { data: review } }));
  await page.route(`**${closePath}`, route => {
    confirmations.push(route.request());
    return route.fulfill({ json: result });
  });
  await openShiftClosurePage(page, 'POS');

  const closure = page.getByRole('dialog', { name: 'Cerrar Turno', exact: true });
  const countedCash = closure.getByRole('textbox', { name: /^Efectivo contado\b/i });
  const currentStep = closure.locator('ol [aria-current="step"]');
  const confirm = closure.getByRole('button', { name: 'Confirmar cierre', exact: true });
  const finish = closure.getByRole('button', { name: 'Finalizar', exact: true });
  const success = closure.getByRole('heading', { name: 'Turno cerrado exitosamente', exact: true });

  await page.getByRole('button', { name: trigger, exact: true }).press('Enter');
  await expect(closure.getByText(new RegExp(`#${shiftId}\\b`))).toBeVisible();
  await expect(countedCash).toBeFocused();
  await countedCash.fill(count);
  await closure.getByRole('textbox', { name: /^Notas de cierre\b/i }).fill(notes);
  const [summaryRequest] = await Promise.all([
    page.waitForRequest(r => new URL(r.url()).pathname === reviewPath),
    countedCash.press('Enter'),
  ]);
  expect(summaryRequest.method()).toBe('POST');
  expect(summaryRequest.postDataJSON()).toEqual({ closing_balance: count, exceptional: false, shift_id: shiftId });
  await expect(currentStep).toContainText(/\bRevisión\b/i);
  await expect(confirm).toBeEnabled();
  await expect(confirm).toBeInViewport({ ratio: 1 });
  await expect(success).toBeHidden();
  await expect(finish).toBeHidden();
  expect(confirmations).toHaveLength(0);

  const [closeResponse] = await Promise.all([
    page.waitForResponse(r => new URL(r.url()).pathname === closePath),
    confirm.press('Enter'),
  ]);
  expect(closeResponse.status()).toBe(200);
  expect(closeResponse.request().method()).toBe('PATCH');
  expect(closeResponse.request().postDataJSON()).toMatchObject({
    closing_balance: count, exceptional: false, closing_notes: notes, review_token: review.review_token,
  });
  await expect(success).toBeVisible();
  await expect(currentStep).toContainText(/\bResultado\b/i);
  await expect(closure.getByText('Cierre Esperado', { exact: true })).toBeVisible();
  await expect(closure.getByText('Efectivo contado', { exact: true })).toBeVisible();
  await expect(closure.getByText('Diferencia', { exact: true })).toBeVisible();
  await expect(closure.getByText(/^[^\d]*15[.,]255$/)).toHaveCount(2);
  await expect(closure.getByText(/^[^\d]*0[.,]00$/)).toBeVisible();
  await expect(confirm).toBeHidden();
  await expect(page).toHaveURL('/pos');
  await page.keyboard.press('Escape');
  await expect(success).toBeVisible();
  await expect(finish).toBeInViewport({ ratio: 1 });

  await finish.press('Enter');
  await expect(page).toHaveURL('/home');
  await expect(closure).toBeHidden();
  expect(confirmations).toHaveLength(1);
});

for (const entry of ['Web', 'CurrentClose'] as const) {
  test(`${entry} keyboard review shows the committed Web ordinary result before Finalizar`, async ({ page }) => {
    await signIn(page);
    const { trigger, reviewPath, closePath } = closureFlows.Web;
    const canViewHistory = entry === 'Web';
    const token = 'reviewed-ordinary-count';
    const committed = webClosureResult(balancedAmounts, canViewHistory, 'closed');
    let releaseClose!: () => void;
    const closeGate = new Promise<void>(resolve => { releaseClose = resolve; });
    const reviews: Request[] = [];
    const confirmations: Request[] = [];
    await page.route(`**${reviewPath}`, route => {
      reviews.push(route.request());
      return route.fulfill({ json: { data: {
        ...cashBreakdown, expected_closing: 15.255, review_token: token,
        exact: { ...cashBreakdown.exact, ...balancedAmounts },
      } } });
    });
    await page.route(`**${closePath}`, async route => {
      const request = route.request();
      confirmations.push(request);
      expectWebResultRequest(request);
      expect(request.postDataJSON()).toMatchObject({ closing_balance: balancedAmounts.closing_balance, review_token: token });
      await closeGate;
      return route.fulfill({ json: committed });
    });
    await openShiftClosurePage(page, entry);
    const origin = page.url();

    const open = page.getByRole('button', { name: trigger, exact: true });
    const closure = page.getByRole('region', { name: /^(Cerrar turno|Turno cerrado)$/i });
    const contextHeading = page.getByRole('heading', { name: 'Cerrar turno actual', exact: true });
    const countedCash = closure.getByRole('textbox', { name: /^Efectivo contado\b/i });
    const expected = page.getByText('Cierre Esperado', { exact: true });
    const historyLink = page.locator('a[href$="/shifts"]');
    const viewList = page.getByRole('button', { name: 'Ver listado', exact: true });
    const panel = page.getByRole('navigation', { name: 'Navegación principal', exact: true })
      .getByRole('link', { name: 'Panel', exact: true });
    const confirm = closure.getByRole('button', { name: 'Confirmar cierre', exact: true });
    const finish = closure.getByRole('button', { name: 'Finalizar', exact: true });

    if (!canViewHistory) {
      await expect(contextHeading).toBeVisible();
      await expect(historyLink).toBeHidden();
      await expect(viewList).toBeHidden();
    }
    await open.press('Enter');
    await expect(closure).toBeVisible();
    await expect(contextHeading).toBeHidden();
    await expect(open).toBeHidden();
    await expect(countedCash).toBeFocused();
    await expect(expected).toBeHidden();
    await expect(page).toHaveURL(origin);

    if (!canViewHistory) {
      await page.keyboard.press('Escape');
      await expect(closure).toBeHidden();
      await expect(contextHeading).toBeVisible();
      await expect(open).toBeFocused();
      await expect(page).toHaveURL(currentClosePath);
      expect(reviews).toHaveLength(0);
      await open.press('Enter');
    }
    await expect(countedCash).toHaveValue('');
    await countedCash.fill(balancedAmounts.closing_balance);
    const [summaryRequest] = await Promise.all([
      page.waitForRequest(r => new URL(r.url()).pathname === reviewPath),
      countedCash.press('Enter'),
    ]);
    expect(summaryRequest.method()).toBe('POST');
    expect(summaryRequest.postDataJSON()).toEqual({ closing_balance: balancedAmounts.closing_balance, exceptional: false });
    await expect(expected).toBeVisible();
    await expect(confirm).toBeVisible();
    if (!canViewHistory) {
      await expect(historyLink).toBeHidden();
      await expect(viewList).toBeHidden();
    }
    await expect(finish).toBeHidden();
    await expect(page).toHaveURL(origin);
    expect(reviews).toHaveLength(1);
    expect(confirmations).toHaveLength(0);

    const prompts: string[] = [];
    const navigationPrompt = expect.stringMatching(/^(confirm|beforeunload)$/);
    page.on('dialog', async dialog => {
      const type = dialog.type();
      await dialog.dismiss();
      prompts.push(type);
    });

    try {
      await Promise.all([
        page.waitForRequest(r => new URL(r.url()).pathname === closePath && r.method() === 'PATCH'),
        confirm.press('Enter'),
      ]);
      await panel.press('Enter');
      await expect.poll(() => prompts).toEqual([navigationPrompt]);
      await expect(page).toHaveURL(origin);
      await expect(expected).toBeVisible();
      await expect(finish).toBeHidden();

      const response = page.waitForResponse(r => new URL(r.url()).pathname === closePath);
      releaseClose();
      expect((await response).status()).toBe(200);
    } finally {
      // A failed navigation assertion must not leave the route waiting during teardown.
      releaseClose();
    }
    await expectWebResult(closure, committed);
    await expect(confirm).toBeHidden();
    await expect(page).toHaveURL(origin);
    if (!canViewHistory) {
      await expect(historyLink).toBeHidden();
      await expect(viewList).toBeHidden();
    }
    await panel.press('Enter');
    await expect.poll(() => prompts).toEqual([navigationPrompt, navigationPrompt]);
    await expect(page).toHaveURL(origin);
    await expectWebResult(closure, committed);

    await page.evaluate(() => window.location.reload());
    await expect.poll(() => prompts).toEqual([navigationPrompt, navigationPrompt, 'beforeunload']);
    await expect(page).toHaveURL(origin);
    await expectWebResult(closure, committed);

    await finish.press('Enter');
    await expect(page).toHaveURL(canViewHistory ? '/shifts' : '/home');
    await expect(page.getByRole('heading', { name: canViewHistory ? 'Turnos' : 'Panel', level: 1, exact: true })).toBeVisible();
    await expect(closure).toBeHidden();
    expect(prompts).toHaveLength(3);
    expect(confirmations).toHaveLength(1);
  });
}

for (const stale of [true, false]) {
  test(`Web does not show Resultado after ${stale ? 'a stale-review rejection' : 'a response without committed closure evidence'}`, async ({ page }) => {
    await signIn(page);
    const { trigger, reviewPath, closePath } = closureFlows.Web;
    const token = 'reviewed-ordinary-count';
    await page.route(`**${reviewPath}`, route => route.fulfill({ json: { data: {
      ...cashBreakdown, expected_closing: 15.255, review_token: token,
      exact: { ...cashBreakdown.exact, ...balancedAmounts },
    } } }));
    await page.route(`**${closePath}`, route => {
      expectWebResultRequest(route.request());
      expect(route.request().postDataJSON()).toMatchObject({ closing_balance: balancedAmounts.closing_balance, review_token: token });
      return stale
        ? route.fulfill({ status: 422, json: { message: staleMessage } })
        : route.fulfill({ json: { data: null } });
    });
    await openShiftClosurePage(page, 'Web');
    const origin = page.url();
    await page.getByRole('button', { name: trigger, exact: true }).click();
    const closure = page.getByRole('region', { name: 'Cerrar Turno', exact: true });
    const countedCash = closure.getByRole('textbox', { name: /^Efectivo contado\b/i });
    const confirm = closure.getByRole('button', { name: 'Confirmar cierre', exact: true });
    await countedCash.fill(balancedAmounts.closing_balance);
    await countedCash.press('Enter');
    const [response] = await Promise.all([
      page.waitForResponse(r => new URL(r.url()).pathname === closePath),
      confirm.press('Enter'),
    ]);
    expect(response.status()).toBe(stale ? 422 : 200);
    if (stale) await expect(closure.getByText(staleFeedback, { exact: true })).toBeVisible();
    else await expect(closure.getByText(/no se pudo cerrar el turno/i)).toBeVisible();
    await expect(closure.locator('ol [aria-current="step"]')).not.toContainText('Resultado');
    await expect(closure.getByRole('heading', { name: /turno cerrado/i })).toBeHidden();
    await expect(closure.getByRole('button', { name: 'Finalizar', exact: true })).toBeHidden();
    await expect(page).toHaveURL(origin);
    if (stale) {
      await expect(confirm).toBeHidden();
      await expect(countedCash).toHaveValue(balancedAmounts.closing_balance);
    }
  });
}

test('Web closure preserves the draft when keyboard navigation is declined', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await signIn(page);
  await openShiftClosurePage(page, 'Web');
  const origin = page.url();
  const closure = page.getByRole('region', { name: 'Cerrar Turno', exact: true });
  const countedCash = closure.getByRole('textbox', { name: /^Efectivo contado\b/i });
  const home = page.getByRole('navigation', { name: 'Navegación principal', exact: true })
    .getByRole('link', { name: 'Panel', exact: true });
  const count = '15.255001';

  await page.getByRole('button', { name: closureFlows.Web.trigger, exact: true }).press('Enter');
  await countedCash.fill(count);

  const prompts: string[] = [];
  let discard = false;
  page.on('dialog', async dialog => {
    prompts.push(dialog.type());
    if (discard) await dialog.accept();
    else await dialog.dismiss();
  });
  const navigationPrompt = expect.stringMatching(/^(confirm|beforeunload)$/);

  await home.press('Enter');
  await expect.poll(() => prompts).toEqual([navigationPrompt]);
  await expect(page).toHaveURL(origin);
  await expect(closure).toBeVisible();
  await expect(countedCash).toHaveValue(count);

  discard = true;
  await home.press('Enter');
  await expect(page).toHaveURL('/home');
  await expect(page.getByRole('heading', { name: 'Panel', exact: true, level: 1 })).toBeVisible();
  await expect(closure).toBeHidden();
  expect(prompts).toEqual([navigationPrompt, navigationPrompt]);
});

test('Web closure preserves the draft when browser Back and reload are declined', async ({ page }) => {
  await signIn(page);
  await openShiftClosurePage(page, 'Web');
  // Keep a previous history entry in the same document before starting the count.
  const draftUrl = `${page.url()}#count-draft`;
  await page.goto(draftUrl);
  await expect(page).toHaveURL(draftUrl);

  const closure = page.getByRole('region', { name: 'Cerrar Turno', exact: true });
  const countedCash = closure.getByRole('textbox', { name: /^Efectivo contado\b/i });
  const count = '15.255001';
  await page.getByRole('button', { name: closureFlows.Web.trigger, exact: true }).press('Enter');
  await expect(countedCash).toBeFocused();
  await page.keyboard.type(count);
  await expect(countedCash).toHaveValue(count);

  const prompts: string[] = [];
  page.on('dialog', async dialog => {
    const type = dialog.type();
    await dialog.dismiss();
    prompts.push(type);
  });

  await page.evaluate(() => window.history.back());
  await expect.poll(() => prompts).toEqual(['confirm']);
  await expect(page).toHaveURL(draftUrl);
  await expect(closure).toBeVisible();
  await expect(countedCash).toHaveValue(count);

  await page.evaluate(() => window.location.reload());
  await expect.poll(() => prompts).toEqual(['confirm', 'beforeunload']);
  await expect(page).toHaveURL(draftUrl);
  await expect(closure).toBeVisible();
  await expect(countedCash).toHaveValue(count);
});
