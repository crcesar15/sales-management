import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const saleId = 61701;
const editedAt = '2026-06-16T12:30:00.000000Z';
const reopenedAt = '2026-06-16T13:30:00.000000Z';
const validatedAt = '2026-06-16T14:30:00.000000Z';
const actor = 'OperadoraArchivadaConNombreSintéticoLargoParaVerificarQueElTextoSeAjusta';
const history = [
  { action: 'validated', actor_name: null, recorded_at: validatedAt },
  { action: 'reopened', actor_name: actor, recorded_at: reopenedAt },
  { action: 'edited', actor_name: actor, recorded_at: editedAt },
  { action: 'edited', actor_name: actor, recorded_at: editedAt },
];

const surfaces = [
  { name: 'Administration Show', path: `/sales-orders/${saleId}`, component: 'SalesOrders/Show/Index', status: 'cancelled', editable: false },
  { name: 'Administration Edit draft', path: `/sales-orders/${saleId}/edit`, component: 'SalesOrders/Edit/Index', status: 'draft', editable: true },
  { name: 'Administration Edit validated', path: `/sales-orders/${saleId}/edit`, component: 'SalesOrders/Edit/Index', status: 'validated', editable: false },
  { name: 'POS Show', path: `/pos/sales/${saleId}`, component: 'Pos/Sales/Show/Index', status: 'cancelled', editable: false },
];

for (const surface of surfaces) {
  for (const viewport of [{ width: 390, height: 844, dark: true }, { width: 1440, height: 900, dark: false }]) {
    test(`${surface.name} shows sale action history at ${viewport.width}px`, async ({ page }) => {
      await login(page);
      await page.setViewportSize({ width: viewport.width, height: viewport.height });
      await hydrate(page, surface.path, surface.component, {
        order: {
          id: saleId, origin: 'administration', status: surface.status, payment_status: 'pending', discount_type: 'flat',
          items: [], payments: [], action_history: history,
          exact: { total: '100.00', sub_total: '100.00', applied_amount: '0.00', outstanding_balance: '100.00' },
          cancelled_at: surface.status === 'cancelled' ? validatedAt : undefined,
          cancellation_reason: surface.status === 'cancelled' ? 'Motivo de cancelación sintético' : undefined,
        },
        saleActions: { edit: surface.editable, manage: true, collect: false },
        canReceivePayments: false, canExceptionallyCancel: false,
        reassignable_receipt_ids: [], receipt_reassignment_targets: [],
      }, 2);
      await page.goto(surface.path);
      await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
      await page.locator('html').evaluate((root, dark) => root.classList.toggle('app-dark', dark), viewport.dark);

      const region = page.getByRole('region', { name: 'Historial de acciones de la venta' });
      await expect(region).toBeVisible();
      const rows = region.getByRole('listitem');
      await expect(rows).toHaveCount(4);
      await expect(rows.nth(0)).toContainText('Venta validada');
      await expect(rows.nth(0)).toContainText('Usuario no disponible');
      await expect(rows.nth(1)).toContainText('Venta reabierta');
      await expect(rows.nth(1)).toContainText(actor);
      await expect(rows.nth(2)).toContainText('Venta editada');
      await expect(rows.nth(3)).toContainText('Venta editada');
      for (const [index, entry] of history.entries()) {
        await expect(rows.nth(index).locator('time')).toHaveAttribute('datetime', entry.recorded_at);
        await expect(rows.nth(index).locator('time')).not.toHaveText('');
      }
      await expect(region.getByRole('link')).toHaveCount(0);
      expect(await region.evaluate(element => element.scrollWidth <= element.clientWidth + 1)).toBe(true);
      if (surface.status === 'cancelled') await expect(page.getByText('Motivo de cancelación sintético')).toBeVisible();
    });
  }
}
