import { expect, type Page, type Request } from '@playwright/test';
import { hydrate } from './precisionFixture';

export const shiftId = 61001;
const cashier = { id: 61011, name: 'Browser Cashier', roles: [], locale: 'es' };
const webPath = `/shifts/${shiftId}`;
export const currentClosePath = '/shifts/current-close';
const posShiftApi = '/api/v1/pos/session/shift';

export const closureFlows = {
  Web: {
    trigger: 'Cerrar Turno', reviewPath: `${webPath}/closing-summary`,
    closePath: `${webPath}/close`, exceptionalClosePath: `${webPath}/force-close`,
    discardPath: `${webPath}/drafts/discard`,
  },
  POS: {
    trigger: 'Cerrar turno', reviewPath: `${posShiftApi}/closing-summary`,
    closePath: `${posShiftApi}/close`, exceptionalClosePath: `${posShiftApi}/close`,
    discardPath: `${posShiftApi}/drafts`,
  },
} as const;

interface ClosureTimingEvidence {
  business_date: string | null;
  business_timezone: string | null;
  closure_timing: 'on_time' | 'late' | 'unknown';
}

const onTimeClosure: ClosureTimingEvidence = {
  business_date: '2026-01-15', business_timezone: 'America/La_Paz', closure_timing: 'on_time',
};

const cashReconciliation = {
  opening_balance: 0, cash_sales: 15.255, cash_sales_count: 2, cash_in: 0, cash_out: 0,
  open_drafts_count: 0, has_missing_receipt_evidence: true,
  exact: { opening_balance: '0.00', cash_sales: '15.255', cash_in: '0.00', cash_out: '0.00' },
};

export const cashBreakdown = { ...cashReconciliation, ...onTimeClosure };

interface ClosingAmounts { closing_balance: string; expected_closing: string; difference: string }

export function webClosureResult(
  exact: ClosingAmounts,
  canViewHistory: boolean,
  status: 'closed' | 'forced_close',
  timing = onTimeClosure,
  closedAt = '2026-01-15T16:37:00.000000Z',
) {
  // Same actor ID as the open shift, but use the current name returned at commit.
  const identity = { id: cashier.id, full_name: 'Browser Cashier Updated' };
  return { data: {
    ...timing,
    id: shiftId, status, user: identity, closed_by: identity,
    closed_at: closedAt, exact, can_view_history: canViewHistory,
  } };
}

export function expectWebResultRequest(request: Request) {
  expect(request.method()).toBe('PATCH');
  expect(request.headers()['accept']).toContain('application/json');
  expect(request.headers()['prefer']).toBe('return=representation');
  expect(request.headers()).not.toHaveProperty('x-inertia');
}

export function balancedPosClosure(closingNotes: string) {
  const closingBalance = '15.255';
  const amounts = { closing_balance: closingBalance, expected_closing: closingBalance, difference: '0.00' };
  const summary = {
    ...cashBreakdown,
    expected_closing: 15.255,
    has_missing_receipt_evidence: false,
    exact: { ...cashBreakdown.exact, ...amounts },
  };
  const identity = { id: cashier.id, full_name: cashier.name };
  return {
    review: { ...summary, review_token: 'balanced-cash-review' },
    result: {
      shift: {
        ...onTimeClosure,
        id: shiftId,
        cash_register_id: 1,
        user_id: cashier.id,
        user: identity,
        closed_by: identity,
        status: 'closed',
        opened_at: '2026-01-15T12:00:00.000000Z',
        closed_at: '2026-01-15T16:30:00.000000Z',
        opening_balance: cashBreakdown.exact.opening_balance,
        opening_notes: null,
        closing_notes: closingNotes,
        discrepancy_reason: null,
        ...amounts,
        exact: { opening_balance: cashBreakdown.exact.opening_balance, ...amounts },
      },
      summary: { ...summary, counted_cash: 15.255, difference: 0 },
    },
  };
}

export async function openShiftClosurePage(
  page: Page,
  surface: keyof typeof closureFlows | 'CurrentClose',
  mayManage = false,
  timing = onTimeClosure,
  { colleague = false } = {},
) {
  const closeGrants = mayManage ? ['shift.close', 'shift.manage'] : ['shift.close'];
  if (surface === 'CurrentClose') {
    await hydrate(page, currentClosePath, 'CashRegisterShifts/CurrentClose', {
      auth: { user: { ...cashier, permissions: closeGrants } },
      shift: { id: shiftId },
    }, 2);
    await page.goto(currentClosePath);
    return;
  }

  const shift = {
    ...timing,
    id: shiftId, user_id: cashier.id, status: 'open', opening_balance: 0,
    opened_at: '2026-01-15T12:00:00Z', movements: [], closed_by: null,
    exact: { opening_balance: '0.00', closing_balance: null, expected_closing: null, difference: null },
  };
  const store = { id: 1, name: 'Browser Store' };
  const register = { id: 1, name: 'Browser Register', code: 'BROWSER', is_default: true, store };
  if (surface === 'Web') {
    const actor = colleague
      ? { ...cashier, id: 61012, name: 'Browser Supervisor', permissions: ['shift.view', 'shift.view_all', 'shift.manage', 'sale.view'] }
      : { ...cashier, permissions: ['shift.view', ...closeGrants] };
    await hydrate(page, webPath, 'CashRegisterShifts/Show/Index', {
      auth: { user: actor },
      shift: { ...shift, user: { id: cashier.id, full_name: cashier.name }, cash_register: register },
      reconciliation: cashReconciliation,
    }, 2);
    await page.goto(webPath);
  } else {
    await hydrate(page, '/pos', 'Pos/Index', {
      auth: { user: { ...cashier, permissions: ['pos.access', ...closeGrants] } },
      draft: null,
    }, 2);
    await page.route('**/pos/session', route => route.fulfill({ json: { store, register, shift } }));
    await page.goto('/pos');
  }
}
