import { expect, test, type Request } from '@playwright/test';
import { signIn } from './helpers';
import { cashBreakdown, closureFlows, openShiftClosurePage } from './shift-closure';

for (const surface of ['Web', 'POS'] as const) {
  test(`${surface} cash review protects disclosure and keeps the exact micro-difference`, async ({ page }) => {
    await signIn(page);
    const { trigger, reviewPath, closePath } = closureFlows[surface];
    const count = '15.255001';
    const token = 'counted-cash';
    const reviews: Request[] = [];
    const confirmations: Request[] = [];
    await page.route(`**${reviewPath}`, route => {
      reviews.push(route.request());
      return route.fulfill({ json: { data: {
        ...cashBreakdown,
        expected_closing: 15.255,
        review_token: token,
        exact: { ...cashBreakdown.exact, expected_closing: '15.255', closing_balance: count, difference: '0.000001' },
      } } });
    });
    await page.route(`**${closePath}`, route => {
      confirmations.push(route.request());
      return route.abort();
    });
    await openShiftClosurePage(page, surface);

    const missingEvidence = /Algunos cobros históricos en efectivo/;
    if (surface === 'Web') await expect(page.getByText(missingEvidence)).toBeVisible();
    await expect(page.getByText('Cierre Esperado', { exact: true })).toBeHidden();
    await page.getByRole('button', { name: trigger, exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Cerrar Turno', exact: true });
    const countedCash = dialog.getByRole('textbox', { name: /^Efectivo contado\b/i });
    const review = dialog.getByRole('button', { name: 'Revisar cierre', exact: true });
    const confirm = dialog.getByRole('button', { name: 'Confirmar cierre', exact: true });
    const expected = dialog.getByText('Cierre Esperado', { exact: true });

    await expect(countedCash).toHaveValue('');
    await expect(expected).toBeHidden();
    await expect(confirm).toBeHidden();
    await review.click();
    await expect(countedCash).toHaveAccessibleDescription('El saldo de cierre es obligatorio');
    await expect(expected).toBeHidden();
    expect(reviews).toHaveLength(0);
    expect(confirmations).toHaveLength(0);

    await countedCash.fill(count);
    const [summaryRequest] = await Promise.all([
      page.waitForRequest(r => new URL(r.url()).pathname === reviewPath),
      review.click(),
    ]);
    expect(summaryRequest.method()).toBe('POST');
    expect(summaryRequest.postDataJSON()).toEqual({ closing_balance: count, exceptional: false });
    await expect(expected).toBeVisible();
    await expect(dialog.getByText(missingEvidence)).toBeVisible();
    await expect(dialog.getByText(/Sobrante:\s*.*0\.000001/)).toBeVisible();
    const reason = dialog.getByRole('textbox', { name: 'Motivo de la diferencia', exact: true });
    await confirm.click();
    await expect(reason).toHaveAttribute('aria-invalid', 'true');
    expect(reviews).toHaveLength(1);
    expect(confirmations).toHaveLength(0);

    await reason.fill('Physical recount');
    const [confirmation] = await Promise.all([
      page.waitForRequest(r => new URL(r.url()).pathname === closePath),
      confirm.click(),
    ]);
    expect(confirmation.method()).toBe('PATCH');
    expect(confirmation.postDataJSON()).toMatchObject({
      closing_balance: count, discrepancy_reason: 'Physical recount', review_token: token,
    });
  });
}
