import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const sale = '/pos/sales/61002';
const path = `${sale}/payment`;
const token = '00000000-0000-4000-8000-000000000062';

test('POS offers sale detail instead of another checkout after a lost response', async ({ page }) => {
  await login(page);
  await hydrate(page, path, 'Pos/Payment/Index', { order: {
    id: 61002, customer: null, items: [],
    total: 90, sub_total: 90, discount: 0, tax_amount: 0, outstanding_balance: 90,
    exact: { total: '90', sub_total: '90', discount: '0', tax_amount: '0', outstanding_balance: '90', monetary_precision: 2 },
  } }, 2);
  await page.route('**/pos/session', route => route.fulfill({ json: {
    store: { id: 1, name: 'Browser Store' },
    register: { id: 1, name: 'Browser Register' },
    shift: { id: 1, status: 'open', opened_at: null, opening_balance: 0 },
  } }));
  await page.route(`**${sale}/handover-preview`, route => route.fulfill({ json: { data: { token, customer_id: null, allocations: [] } } }));
  const writes: string[] = [];
  await page.route(`**${sale}/complete`, route => {
    writes.push(route.request().method());
    return route.abort();
  });

  await page.goto(path);
  await page.getByRole('textbox', { name: 'Efectivo recibido (USD)', exact: true }).fill('90');
  const complete = page.getByRole('button', { name: 'Confirmar pago y entrega' });
  await expect(complete).toBeEnabled();
  await complete.click();

  const notice = page.getByRole('alert').filter({ hasText: 'No pudimos confirmar el resultado del cobro' });
  await expect(notice).toBeVisible();
  await expect(notice.getByRole('link', { name: 'Consultar detalle de la venta' })).toHaveAttribute('href', new RegExp(`${sale}$`));
  await expect(complete).not.toBeEnabled();
  expect(writes).toEqual(['POST']);
});
