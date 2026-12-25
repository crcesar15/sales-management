import { expect, test } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const phone = { width: 390, height: 844 };
// Leave room for 46rem of product content even with navigation and a summary alongside it.
const wide = { width: 1920, height: 1000 };
const orderId = 61101;
const path = `/sales-orders/${orderId}/edit`;
const store = { id: 1, name: 'Browser Store' };
const items = ([
  [61102, 'Café', 10.12, '10.125000'],
  [61103, 'Té', 4.25, '4.250000'],
] as const).map(([id, name, legacyPrice, price]) => ({
  id,
  product_variant_id: id,
  product_variant: { id, identifier: `UX1-${id}`, product: { id, name } },
  sale_unit_id: null,
  quantity: 1,
  conversion_factor: 1,
  unit_price: legacyPrice,
  line_discount: 0,
  line_total: legacyPrice,
  exact: { unit_price: price, line_discount: '0', line_total: price },
}));

test.use({ hasTouch: true, reducedMotion: 'reduce' });

test.beforeEach(async ({ page }) => {
  await login(page);
  await page.setViewportSize(phone);
  await hydrate(page, path, 'SalesOrders/Edit/Index', {
    order: {
      id: orderId, origin: 'administration', status: 'draft', payment_status: 'pending',
      store_id: store.id, store, customer_id: null, notes: null,
      discount_type: 'flat', discount_value: 0, discount: 0,
      sub_total: 14.37, tax_amount: 2.87, total: 17.24, outstanding_balance: 17.24,
      exact: {
        sub_total: '14.375000', tax_amount: '2.875000', total: '17.250000', outstanding_balance: '17.250000',
        discount: '0', discount_value: '0', monetary_precision: 3, tax_rate_snapshot: '20',
      },
      items, payments: [],
    },
    saleActions: { edit: true, manage: true, collect: true },
    canReceivePayments: false,
  }, 3);
  await page.goto(path);
});

test('the compact summary is not an edit trigger; the named pencil opens one line and regains focus', async ({ page }) => {
  const summary = page.getByText('Café', { exact: true });
  const pencil = page.getByRole('button', { name: 'Editar Café', exact: true });
  const sheet = page.getByRole('dialog', { name: 'Café', exact: true });

  await summary.tap();
  await expect(sheet).toBeHidden();
  await expect(pencil).toBeVisible();
  const bounds = await pencil.boundingBox();
  expect(bounds?.width).toBeGreaterThanOrEqual(44);
  expect(bounds?.height).toBeGreaterThanOrEqual(44);

  await pencil.tap();
  await expect(sheet).toBeVisible();
  await expect(sheet.getByLabel(/^Cantidad\b/)).toHaveValue('1');
  await page.keyboard.press('Escape');
  await expect(sheet).toBeHidden();
  await expect(pencil).toBeFocused();

  await pencil.tap();
  await sheet.getByRole('button', { name: 'Cerrar edición del producto', exact: true }).tap();
  await expect(sheet).toBeHidden();
  await expect(pencil).toBeFocused();
});

test('quantity validation gates line navigation and the draft retains its value and exact totals', async ({ page }) => {
  const coffee = page.getByRole('dialog', { name: 'Café', exact: true });
  const tea = page.getByRole('dialog', { name: 'Té', exact: true });
  const quantity = coffee.getByLabel(/^Cantidad\b/);
  const next = coffee.getByRole('button', { name: 'Aplicar y continuar', exact: true });
  const pencil = page.getByRole('button', { name: 'Editar Café', exact: true });

  await expect(page.getByText('USD 17.250', { exact: true })).toBeVisible();
  await pencil.tap();
  await expect(coffee.getByRole('button', { name: 'Anterior', exact: true })).toBeDisabled();
  await quantity.fill('0');
  await next.tap();
  const error = 'Escribe una cantidad entera mayor que cero.';
  await expect(coffee.getByText(error, { exact: true })).toBeVisible();
  await expect(quantity).toHaveAccessibleDescription(error);
  await expect(quantity).toHaveValue('0');
  await expect(quantity).toBeFocused();
  await expect(tea).toBeHidden();

  await quantity.fill('12');
  await quantity.press('Home');
  await quantity.press('Shift+ArrowRight');
  const inlineQuantity = page.getByLabel(/^Cantidad\b.*Café$/);
  await page.setViewportSize(wide);
  await expect(coffee).toBeHidden();
  await expect(inlineQuantity).toBeFocused();
  await expect(inlineQuantity).toHaveValue('12');
  await expect(inlineQuantity).toHaveJSProperty('selectionStart', 0);
  await expect(inlineQuantity).toHaveJSProperty('selectionEnd', 1);
  await page.setViewportSize(phone);
  await expect(quantity).toBeFocused();
  await expect(quantity).toHaveValue('12');
  await expect(quantity).toHaveJSProperty('selectionStart', 0);
  await expect(quantity).toHaveJSProperty('selectionEnd', 1);

  await next.tap();
  await expect(coffee).toBeHidden();
  await expect(tea.getByLabel(/^Cantidad\b/)).toHaveValue('1');
  await tea.getByRole('button', { name: 'Anterior', exact: true }).tap();
  await expect(quantity).toHaveValue('12');
  await next.tap();
  await tea.getByRole('button', { name: 'Aplicar y finalizar', exact: true }).tap();
  await expect(tea).toBeHidden();
  await expect(pencil).toBeFocused();

  const coffeeLine = page.getByRole('listitem').filter({ has: pencil });
  await expect(coffeeLine.getByText('Cant. 12', { exact: true })).toBeVisible();
  await expect(coffeeLine.getByText('USD 121.500', { exact: true })).toBeVisible();
  await expect(page.getByText('USD 125.750', { exact: true })).toBeVisible();
  await expect(page.getByText('USD 150.900', { exact: true })).toBeVisible();
});
