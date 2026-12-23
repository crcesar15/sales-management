import type { Page } from '@playwright/test';
import { hydrate } from './precisionFixture';

const shiftId = 61001;
const cashier = { id: 61011, name: 'Browser Cashier', roles: [], locale: 'es' };
const webPath = `/shifts/${shiftId}`;
const posShiftApi = '/api/v1/pos/session/shift';

export const closureFlows = {
  Web: { trigger: 'Cerrar Turno', reviewPath: `${webPath}/closing-summary`, closePath: `${webPath}/close` },
  POS: { trigger: 'Cerrar turno', reviewPath: `${posShiftApi}/closing-summary`, closePath: `${posShiftApi}/close` },
} as const;

export const cashBreakdown = {
  opening_balance: 0, cash_sales: 15.255, cash_sales_count: 2, cash_in: 0, cash_out: 0,
  open_drafts_count: 0, has_missing_receipt_evidence: true,
  exact: { opening_balance: '0.00', cash_sales: '15.255', cash_in: '0.00', cash_out: '0.00' },
};

export async function openShiftClosurePage(page: Page, surface: keyof typeof closureFlows) {
  const shift = {
    id: shiftId, user_id: cashier.id, status: 'open', opening_balance: 0,
    opened_at: '2026-01-15T12:00:00Z', movements: [], closed_by: null,
    exact: { opening_balance: '0.00', closing_balance: null, expected_closing: null, difference: null },
  };
  const store = { id: 1, name: 'Browser Store' };
  const register = { id: 1, name: 'Browser Register', code: 'BROWSER', is_default: true, store };
  if (surface === 'Web') {
    await hydrate(page, webPath, 'CashRegisterShifts/Show/Index', {
      auth: { user: { ...cashier, permissions: ['shift.view', 'shift.close'] } },
      shift: { ...shift, user: { id: cashier.id, full_name: cashier.name }, cash_register: register },
      reconciliation: cashBreakdown,
    }, 2);
    await page.goto(webPath);
  } else {
    await hydrate(page, '/pos', 'Pos/Index', {
      auth: { user: { ...cashier, permissions: ['pos.access', 'shift.close'] } },
      draft: null,
    }, 2);
    await page.route('**/pos/session', route => route.fulfill({ json: { store, register, shift } }));
    await page.goto('/pos');
  }
}
