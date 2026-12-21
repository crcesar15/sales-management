import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const actorId = 61011;
const peerId = 61012;
const ownRead = ['shift.view'];
const peerRead = [...ownRead, 'shift.view_all'];
const movement = 'cash_movement.create';
const manage = 'shift.manage';
const close = 'shift.close';

// Each fixture represents a detail response the actor may already read. The
// real HTTP denial when either peer consultation grant is missing belongs in Pest.
for (const { name, cashierId, permissions, ordinary, exceptional, addMovement } of [
  {
    name: 'own shift with ordinary close and movement',
    cashierId: actorId, permissions: [...ownRead, close, movement],
    ordinary: true, exceptional: false, addMovement: true,
  },
  {
    name: 'own shift with management but no ordinary close grant',
    cashierId: actorId, permissions: [...ownRead, manage],
    ordinary: false, exceptional: true, addMovement: false,
  },
  {
    name: 'peer shift with both consultation grants and both movement grants',
    cashierId: peerId, permissions: [...peerRead, close, movement, manage],
    ordinary: false, exceptional: true, addMovement: true,
  },
  {
    name: 'peer shift with movement but no management grant',
    cashierId: peerId, permissions: [...peerRead, close, movement],
    ordinary: false, exceptional: false, addMovement: false,
  },
  {
    name: 'peer shift with management but no movement or ordinary close grant',
    cashierId: peerId, permissions: [...peerRead, manage],
    ordinary: false, exceptional: true, addMovement: false,
  },
]) {
  test(`shift detail actions: ${name}`, async ({ page }) => {
    await login(page);
    const path = '/shifts/61002';
    const cashier = cashierId === actorId ? 'Browser Cashier' : 'Browser Peer Cashier';
    const balances = { closing_balance: null, expected_closing: null, difference: null };
    await hydrate(page, path, 'CashRegisterShifts/Show/Index', {
      auth: { user: { id: actorId, name: 'Browser Cashier', roles: [], permissions, locale: 'es' } },
      shift: {
        id: 61002,
        user_id: cashierId,
        user: { id: cashierId, full_name: cashier },
        cash_register_id: 61013,
        cash_register: { id: 61013, name: 'Browser Register', code: 'BROWSER' },
        status: 'open',
        opened_at: '2026-01-15T12:00:00Z',
        closed_at: null,
        opening_balance: 0,
        ...balances,
        exact: { opening_balance: '0.00', ...balances },
        movements: [],
      },
      reconciliation: {
        opening_balance: 0, cash_sales: 0, cash_sales_count: 0, cash_in: 0, cash_out: 0,
        expected_closing: 0, open_drafts_count: 0, has_missing_receipt_evidence: false,
        exact: { opening_balance: '0.00', cash_sales: '0', cash_in: '0', cash_out: '0', expected_closing: '0' },
      },
    }, 2);
    await page.goto(path);
    await expect(page.getByRole('heading', { name: 'Detalles del Turno', exact: true })).toBeVisible();
    await expect(page.getByText('Browser Register', { exact: true })).toBeVisible();

    for (const [label, visible] of [
      ['Cerrar Turno', ordinary],
      ['Forzar Cierre de Turno', exceptional],
      ['Agregar Movimiento', addMovement],
    ] as const) {
      const button = page.getByRole('button', { name: label, exact: true });
      if (visible) await expect.soft(button).toBeVisible();
      else await expect.soft(button).not.toBeVisible();
    }
  });
}
