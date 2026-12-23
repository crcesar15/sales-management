import { expect, test, type Page } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const shiftId = 61002;
const path = `/shifts/${shiftId}`;
const correctionPath = `${path}/corrections`;
const component = 'CashRegisterShifts/Show/Index';
const cashier = { id: 61011, full_name: 'Browser Cashier' };
const manager = { id: 61012, full_name: 'Browser Manager' };
const closer = { id: 61014, full_name: 'Browser Archived Closer' };
const openedAt = '2026-01-15T12:00:00Z';
const closedAt = '2026-01-15T18:00:00Z';
const reason = 'Acta de arqueo firmada';
const correction = {
  id: 1, movement_id: null, previous_id: null, action: 'replace', type: null,
  reason, actor: manager, original_precision: 2, precision_evidence: null,
};

function shiftDetail(closed: boolean) {
  const opening = closed ? '30.00' : '300.00';
  const balances = {
    opening_balance: opening,
    closing_balance: closed ? '105.00' : null,
    expected_closing: closed ? '100.00' : null,
    difference: closed ? '5.00' : null,
  };
  return {
    shift: {
      ...balances, exact: balances, id: shiftId, user_id: cashier.id, user: cashier,
      cash_register_id: 61013, cash_register: { id: 61013, name: 'Browser Register', code: 'BROWSER' },
      status: closed ? 'forced_close' : 'open', opening_precision: 2,
      closed_by: closed ? closer : null,
      opened_at: openedAt, closed_at: closed ? closedAt : null, movements: [],
      opening_notes: null, closing_notes: null, discrepancy_reason: closed ? 'Conteo original' : null,
      created_at: openedAt, updated_at: closed ? closedAt : openedAt,
    },
    reconciliation: {
      opening_balance: closed ? 30 : 300, cash_sales: closed ? 70 : 0, cash_sales_count: closed ? 2 : 0,
      cash_in: 0, cash_out: 0, open_drafts_count: 0,
      has_missing_receipt_evidence: false,
      ...(closed ? { expected_closing: 100 } : {}),
      exact: {
        opening_balance: opening, cash_sales: closed ? '70.00' : '0.00', cash_in: '0.00', cash_out: '0.00',
        ...(closed ? { expected_closing: '100.00' } : {}),
      },
    },
    canCorrectOpening: true,
    canCorrectMovements: false,
    corrections: closed ? [{ ...correction, mode: 'historical', amount: '35.00', created_at: '2026-07-15T18:00:00Z' }] : [],
    comparison: closed ? { expected_closing: '105.00', difference: '0.00' } : null,
  };
}

async function openShiftDetail(page: Page, detail: ReturnType<typeof shiftDetail>) {
  await login(page);
  await hydrate(page, path, component, {
    ...detail,
    auth: { user: { id: manager.id, name: manager.full_name, roles: [], locale: 'es',
      permissions: ['shift.view', 'shift.view_all', 'shift.manage'] } },
  }, 2);
  await page.goto(path);
}

for (const mobile of [false, true]) {
  test.describe(mobile ? 'mobile shift corrections' : 'desktop shift corrections', () => {
    test.use({ viewport: mobile ? { width: 390, height: 844 } : { width: 1280, height: 800 } });

    test('explains an opening correction, requires a reason and posts exact decimal text', async ({ page }) => {
      const detail = shiftDetail(false);
      await openShiftDetail(page, detail);
      const initialPage = JSON.parse(await page.locator('script[data-page="app"]').textContent() ?? '');
      const submissions: string[] = [];
      await page.route(`**${correctionPath}`, route => {
        submissions.push(route.request().method());
        // Return the Inertia page the client receives after the Laravel redirect.
        return route.fulfill({ headers: { 'x-inertia': 'true' }, json: {
          ...initialPage,
          props: {
            ...initialPage.props,
            reconciliation: {
              ...detail.reconciliation, opening_balance: 30,
              exact: { ...detail.reconciliation.exact, opening_balance: '30.00' },
            },
            corrections: [{ ...correction, mode: 'open', amount: '30.00', created_at: openedAt }],
          },
        } });
      });

      await page.getByRole('button', { name: 'Corregir apertura', exact: true }).click();
      const dialog = page.getByRole('dialog', { name: 'Corregir apertura', exact: true });
      const amount = dialog.getByLabel('Nueva apertura', { exact: true });
      const reasonInput = dialog.getByLabel('Motivo', { exact: true });
      const submit = dialog.getByRole('button', { name: 'Confirmar corrección', exact: true });
      await amount.fill('30,00');
      await expect(dialog).toContainText(/efectivo esperado|cierre esperado/i);
      await expect(dialog).toContainText(/\b30[.,]00\b/);
      await submit.click();
      await expect(reasonInput).toHaveAttribute('aria-invalid', 'true');
      await expect(amount).toHaveValue('30,00');
      expect(submissions).toEqual([]);

      await reasonInput.fill(reason);
      const [request] = await Promise.all([
        page.waitForRequest(r => r.method() === 'POST' && new URL(r.url()).pathname === correctionPath),
        submit.click(),
      ]);
      expect(request.headers()['x-inertia']).toBe('true');
      expect(request.postDataJSON()).toMatchObject({
        request_id: expect.stringMatching(/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i),
        mode: 'open', movement_id: null, previous_id: null, action: 'replace', amount: '30.00', reason,
      });
      await expect(dialog).toBeHidden();
      const summary = page.getByRole('region', { name: 'Resumen Financiero', exact: true });
      await expect(summary).toContainText(/\b300[.,]00\b/);
      await expect(summary).toContainText(/\b30[.,]00\b/);
      await expect(page.getByText('No hay movimientos registrados', { exact: true })).toBeVisible();
      expect(submissions).toEqual(['POST']);
    });

    test('shows the historical comparison and correction history without replacing the retained close', async ({ page }) => {
      await openShiftDetail(page, shiftDetail(true));

      const summary = page.getByRole('region', { name: 'Resumen Financiero', exact: true });
      await expect(summary.getByText('Cierre Esperado', { exact: true }).locator('+ dd')).toHaveText(/\b100[.,]00$/);
      await expect(summary.getByText('Saldo de Cierre', { exact: true }).locator('+ dd')).toHaveText(/\b105[.,]00$/);
      await expect(summary.getByText('Diferencia', { exact: true }).locator('+ dd')).toHaveText(/^\+?\s*(?:USD\s*|\$\s*)?5[.,]00$/);
      const shiftInfo = page.getByRole('region', { name: 'Información del Turno', exact: true });
      await expect(shiftInfo.getByText('Conteo original', { exact: true })).toBeVisible();
      await expect(shiftInfo.getByText('Cajero', { exact: true }).locator('+ dd')).toHaveText(cashier.full_name);
      await expect(shiftInfo.getByText(closer.full_name, { exact: true })).toBeVisible();

      const comparison = page.getByRole('region', { name: 'Comparación explicativa', exact: true });
      await expect(comparison.getByText(/^(?:USD\s*|\$\s*)?105[.,]00$/)).toBeVisible();
      await expect(comparison.getByText(/^(?:USD\s*|\$\s*)?0[.,]00$/)).toBeVisible();

      const history = page.getByRole('region', { name: 'Historial de correcciones', exact: true });
      await expect(history).toContainText(reason);
      await expect(history).toContainText(manager.full_name);
      await expect(history).toContainText(/\b35[.,]00\b/);
    });
  });
}
