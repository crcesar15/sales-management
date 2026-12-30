import { expect, test, type Locator, type Page } from '@playwright/test';
import { login } from './helpers';
import { hydrate } from './precisionFixture';

const saleId = 62101;
const receiptId = 62102;
const linkedPaymentId = 62103;
const legacyPaymentId = 62104;
const unappliedReceiptId = 62105;
const registeredAt = '2026-01-01T13:30:00Z';
const webPath = `/sales-orders/${saleId}`;
const posPath = `/pos/sales/${saleId}`;
const editPath = `${webPath}/edit`;

const legacyPayment = {
  id: legacyPaymentId, payment_method: 'credit_card', amount: 10.38,
  exact: { amount: '10.375', received_amount: null, settlement_rounding: null, excess_amount: null },
};
const linkedPayment = {
  id: linkedPaymentId, payment_method: 'qr', amount: 40.13, application_status: 'active',
  exact: { amount: '40.125', received_amount: '45.125', settlement_rounding: '0.000', excess_amount: '5.000' },
};
const linkedReceipt = {
  id: receiptId, sales_order_payment_id: linkedPaymentId, payment_method: 'qr',
  applied_amount: '40.125', received_amount: '45.125', settlement_rounding: '0.000', excess_amount: '5.000',
  monetary_precision: 3, registered_at: registeredAt, effective_business_date: '2026-01-01',
  reference: 'QR-62102',
};
const unappliedReceipt = {
  id: unappliedReceiptId, sales_order_payment_id: null, payment_method: 'qr',
  applied_amount: null, received_amount: '7.375', settlement_rounding: '0.000', excess_amount: '7.375',
  monetary_precision: 3, registered_at: registeredAt, effective_business_date: '2026-01-01',
};
const order = { id: saleId, origin: 'administration', store_id: 1, created_at: registeredAt, items: [] };

async function openShow(page: Page, surface: 'Web' | 'POS', width: number) {
  const web = surface === 'Web';
  const path = web ? webPath : posPath;
  await login(page);
  await page.setViewportSize({ width, height: 900 });
  await hydrate(page, path, web ? 'SalesOrders/Show/Index' : 'Pos/Sales/Show/Index', {
    order: {
      ...order, status: 'fulfilled', payment_status: 'partially_paid',
      exact: { total: '100.000', sub_total: '100.000', applied_amount: '50.500', outstanding_balance: '49.500' },
      payments: [linkedPayment, legacyPayment],
      receipts: [{ ...linkedReceipt, proof_url: `${path}/receipts/${receiptId}/proof` }, unappliedReceipt],
    },
    canExceptionallyCancel: false,
    paymentAnnulments: { [linkedPaymentId]: { can_annul: true, mode: 'open', version: 0, annulment: null } },
  }, 3);
  expect((await page.goto(path))?.status()).toBe(200);
  await expect(page).toHaveURL(url => url.pathname === path);
  await expect(page.getByRole('heading', { level: 1, name: new RegExp(`#${saleId}$`) })).toBeVisible();
}

const shownText = (scope: Page | Locator, value: string | RegExp) =>
  scope.getByText(value, { exact: true }).filter({ visible: true });
const paymentLists = (page: Page) => page.getByRole('list', { name: 'Pagos', exact: true }).filter({ visible: true });
const legacyTable = (page: Page) => page.getByRole('table').filter({
  has: page.getByRole('columnheader', { name: 'Método de Pago', exact: true }),
}).filter({ visible: true });
const legacyName = new RegExp(`^(?:Pago|Aplicación de pago) #${legacyPaymentId}$`);
const receiptName = (id: number) => new RegExp(`^(?:Recibo|Cobro registrado) #${id}$`);

async function expectFact(scope: Locator, label: string, value: string) {
  const fact = shownText(scope, label).locator('..');
  await expect(shownText(fact, value), label).toBeVisible();
}

async function expectTotals(page: Page, applied: string, balance: string) {
  const totals = page.getByRole('region', { name: 'Totales de pago', exact: true });
  await expectFact(totals, 'Pagos aplicados', applied);
  await expectFact(totals, 'Saldo pendiente', balance);
}

const receiptDisclosure = (scope: Page | Locator, surface: 'Web' | 'POS') => surface === 'Web'
  // Playwright does not map the native summary element to the button role.
  ? scope.locator('summary[aria-label="Ver detalles del cobro 1"]')
  : scope.getByRole('button', { name: new RegExp(`^(?:Ver|Ocultar) datos del recibo #${receiptId}$`) });

async function checkReceiptDisclosure(row: Locator, surface: 'Web' | 'POS') {
  const disclosure = receiptDisclosure(row, surface);
  const reference = row.getByText(linkedReceipt.reference, { exact: true });
  const proof = row.getByRole('link', { name: `Descargar comprobante del cobro registrado #${receiptId}`, exact: true });
  await expect(disclosure).toBeVisible();
  await expect(reference).toBeHidden();
  await expect(proof).toBeHidden();
  await disclosure.press('Enter');
  await expect(disclosure).toBeFocused();
  await expect(reference).toBeVisible();
  await expect(shownText(row, receiptName(receiptId))).toHaveCount(1);
  await expectFact(row, 'Importe recibido', 'USD 45.125');
  await expectFact(row, 'Importe aplicado', 'USD 40.125');
  await expectFact(row, 'Redondeo de cobro', 'USD 0.000');
  await expect(proof).toBeVisible();
  await expect(proof).toHaveAttribute('href', `${surface === 'Web' ? webPath : posPath}/receipts/${receiptId}/proof`);
  await disclosure.press('Enter');
  await expect(reference).toBeHidden();
  await expect(proof).toBeHidden();
}

test('Web Show preserves the recorded receipt slot, proof and permitted action without submitting', async ({ page }) => {
  await openShow(page, 'Web', 1440);
  const receipt = page.getByRole('article', { name: 'Cobro 1', exact: true });
  await expect(receipt).toBeVisible();
  await expectTotals(page, 'USD 50.500', 'USD 49.500');
  await checkReceiptDisclosure(receipt, 'Web');
  const annul = receipt.getByRole('button', { name: 'Anular cobro 1', exact: true });
  await annul.press('Enter');
  await expect(page.getByRole('dialog', { name: 'Anular cobro 1', exact: true })).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.getByRole('dialog', { name: 'Anular cobro 1', exact: true })).toHaveCount(0);
  await expect(annul).toBeFocused();
  await expect(page.getByRole('button', { name: /Corregir importe/ })).toHaveCount(0);
});

for (const [surface, width] of [['Web', 1440], ['POS', 390], ['Web', 390]] as const) {
  test(`${surface} Show at ${width}px uses one accessible payment list for mixed evidence`, async ({ page }) => {
    await openShow(page, surface, width);
    await expectTotals(page, 'USD 50.500', 'USD 49.500');

    const lists = paymentLists(page);
    await expect.poll(async () => ({ paymentLists: await lists.count(), legacyTables: await legacyTable(page).count() }), {
      message: 'Payments exposes one list and no legacy payment table',
    }).toEqual({ paymentLists: 1, legacyTables: 0 });

    const rows = lists.getByRole('listitem');
    await expect(rows).toHaveCount(3);
    const legacy = rows.filter({ has: shownText(page, legacyName) });
    const unapplied = rows.filter({ has: shownText(page, 'Sin aplicación a la venta') });
    const linked = rows.filter({ has: receiptDisclosure(page, surface) });
    await expect(linked).toHaveCount(1);
    await expect(legacy).toHaveCount(1);
    await expect(unapplied).toHaveCount(1);
    await checkReceiptDisclosure(linked, surface);
    await expect(shownText(legacy, 'USD 10.375')).toBeVisible();
    await expect(shownText(legacy, 'Evidencia del cobro incompleta')).toBeVisible();
    await expect(legacy.getByText(receiptName(legacyPaymentId))).toHaveCount(0);
    // Missing legacy evidence may be omitted or marked unavailable, but must not turn into a zero or a historical fact.
    await expect(legacy.getByText(/^USD (?!10\.375$)/)).toHaveCount(0);
    await expect(legacy.locator('time')).toHaveCount(0);
    await expect(shownText(unapplied, surface === 'Web' ? /^Cobro 2 · QR$/ : receiptName(unappliedReceiptId))).toBeVisible();
    await expect(shownText(unapplied, 'USD 7.375')).toBeVisible();
  });
}

test('non-editable paid draft retains the desktop payment table and its historical facts', async ({ page }) => {
  await login(page);
  await page.setViewportSize({ width: 1920, height: 900 });
  await hydrate(page, editPath, 'SalesOrders/Edit/Index', {
    order: {
      ...order, status: 'draft', payment_status: 'paid', discount_type: 'flat',
      exact: { total: '10.375', sub_total: '10.375', applied_amount: '10.375', outstanding_balance: '0.000' },
      payments: [legacyPayment], receipts: [],
    },
    saleActions: { edit: false, manage: true, collect: false },
  }, 3);
  expect((await page.goto(editPath))?.status()).toBe(200);
  await expect(page).toHaveURL(url => url.pathname === editPath);
  await expect(page.getByRole('heading', { level: 1, name: new RegExp(`#${saleId}$`) })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Guardar', exact: true })).toHaveCount(0);
  const table = legacyTable(page);
  await expect(table).toBeVisible();
  await expect(paymentLists(page)).toHaveCount(0);
  const row = table.getByRole('row').filter({ hasText: `Recibo #${legacyPaymentId}` });
  await expect(shownText(row, 'Evidencia del cobro incompleta')).toBeVisible();
  await expect(row.getByRole('cell', { name: 'USD 10.375', exact: true })).toBeVisible();
  await expect(row.getByRole('cell', { name: '—', exact: true })).toHaveCount(3);
  await expectTotals(page, 'USD 10.375', 'USD 0.000');
});
