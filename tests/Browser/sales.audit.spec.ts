import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Locator, type Page, type TestInfo } from '@playwright/test';
import { signIn } from './helpers';
import { hydrate } from './precisionFixture';

const viewports = [
  { device: 'desktop', width: 1440, height: 960, hasTouch: false },
  { device: 'tablet-portrait', width: 820, height: 1080, hasTouch: true },
  { device: 'tablet-landscape', width: 1024, height: 768, hasTouch: true },
  { device: 'phone', width: 390, height: 844, hasTouch: true },
];
const workspaceSelector = '.layout-main';
const modalSelector = '.p-dialog[role="dialog"][aria-modal="true"]';
const listPath = '/sales-orders';
const store = { id: 1, name: 'Tienda Centro de prueba' };
const customer = { id: 62010, display_name: 'Despensa de prueba' };
const product = 'Café de prueba';
const allocationProduct = 'Café molido de altura de cosecha seleccionada y tostado artesanal';
const item = {
  id: 62011, product_variant_id: 62012,
  product_variant: { id: 62012, identifier: 'AUDIT-CAFÉ', product: { id: 62013, name: product } },
  sale_unit_id: null, quantity: 2, conversion_factor: 1, unit_price: 12, line_discount: 0, line_total: 24,
  exact: { unit_price: '12', line_discount: '0', line_total: '24' },
};
const draft = {
  id: 62001, origin: 'administration', status: 'draft', payment_status: 'pending',
  store_id: store.id, store, customer_id: null, notes: null, created_at: '2025-01-01T12:00:00Z',
  discount_type: 'flat', discount_value: 0, sub_total: 24, tax_amount: 0, total: 24, outstanding_balance: 24,
  exact: { sub_total: '24', discount: '0', discount_value: '0', tax_amount: '0', total: '24', applied_amount: '0', outstanding_balance: '24', monetary_precision: 2, tax_rate_snapshot: '0' },
  items: [item], payments: [],
};
const delivered = {
  ...draft, id: 62002, status: 'fulfilled', payment_status: 'partially_paid', customer_id: customer.id, customer,
  outstanding_balance: 14, exact: { ...draft.exact, applied_amount: '10', outstanding_balance: '14' },
  items: [{ ...item, id: 62016 }],
  payments: [{ id: 62015, payment_method: 'credit_card', amount: 10,
    exact: { amount: '10.00', received_amount: '10.00', settlement_rounding: '0.00', excess_amount: '0.00' } }],
};
const validated = {
  ...draft, id: 62003, status: 'validated', customer_id: customer.id, customer,
  items: [{ ...item, id: 62017, product_variant: { ...item.product_variant, product: { id: 62013, name: allocationProduct } } }],
};
const allocation = {
  sales_order_item_id: validated.items[0].id, product: allocationProduct, variant: item.product_variant.identifier, brand: null,
  base_unit: 'bolsas', quantity: 2, batch_id: 62014, batch_identifier: 'CAF-AUDIT-A',
  location_code: 'PASILLO-A-ESTANTE-07', expiry_date: '2027-04-23',
};
const noReassignment = { reassignable_receipt_ids: [], receipt_reassignment_targets: [] };
const showPath = `${listPath}/${delivered.id}`;
const handoverPath = `${listPath}/${validated.id}/edit`;
const previewPath = `/api/v1${listPath}/${validated.id}/handover-preview`;

async function settleStyles(scope: Locator) {
  await scope.evaluate(async element => {
    await document.fonts.ready;
    await new Promise<void>(resolve => requestAnimationFrame(() => resolve()));
    const animations = element.getAnimations({ subtree: true });
    for (let parent = element.parentElement; parent; parent = parent.parentElement) animations.push(...parent.getAnimations());
    await Promise.allSettled(animations.filter(animation =>
      Number.isFinite(animation.effect?.getComputedTiming().endTime),
    ).map(animation => animation.finished));
  });
}

// Range rectangles detect truncated label text even when the element itself is visible.
async function textFits(locator: Locator) {
  return locator.evaluate(element => {
    const range = document.createRange();
    range.selectNodeContents(element);
    const lines = Array.from(range.getClientRects()).filter(line => line.width > 0 && line.height > 0);
    if (!lines.length || lines.some(line => line.left < -1 || line.right > document.documentElement.clientWidth + 1)) return false;
    for (let node: Element | null = element; node; node = node.parentElement) {
      const { overflowX, overflowY } = getComputedStyle(node);
      const box = node.getBoundingClientRect();
      if (overflowX !== 'visible' && lines.some(line => line.left < box.left - 1 || line.right > box.right + 1)) return false;
      if (['hidden', 'clip'].includes(overflowY) && lines.some(line => line.top < box.top - 1 || line.bottom > box.bottom + 1)) return false;
    }
    return true;
  });
}

// A sample of an actual CSS outline against an adjacent flat surface, not a
// pixel test or a token comparison. Report unsupported paint instead of guessing.
async function focusSample(control: Locator) {
  return control.evaluate(element => {
    const style = getComputedStyle(element);
    const visible = element.matches(':focus-visible');
    const outline = { color: style.outlineColor, style: style.outlineStyle, width: style.outlineWidth, offset: style.outlineOffset };
    const paint = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const evidence = { visible, outline, shadow: style.boxShadow, border: style.borderColor };
    if (!paint || !visible || ['none', 'auto'].includes(outline.style) || parseFloat(outline.width) <= 0 || parseFloat(outline.offset) < 0) {
      return { ...evidence, unmeasured: 'No sampleable outer CSS outline; inspect the focus capture or other focus paint.' };
    }
    const pixels = (color: string) => {
      paint.clearRect(0, 0, 1, 1);
      paint.fillStyle = color;
      paint.fillRect(0, 0, 1, 1);
      return Array.from(paint.getImageData(0, 0, 1, 1).data);
    };
    let adjacent: number[] | undefined;
    for (let node = element.parentElement; node; node = node.parentElement) {
      const background = getComputedStyle(node);
      const rgba = pixels(background.backgroundColor);
      if (background.backgroundImage !== 'none' || background.opacity !== '1' || (rgba[3] > 0 && rgba[3] < 255)) break;
      if (rgba[3] === 255) {
        adjacent = rgba;
        break;
      }
    }
    if (!adjacent) return { ...evidence, unmeasured: 'No flat opaque adjacent surface could be resolved.' };
    const rgba = pixels(outline.color);
    const alpha = rgba[3] / 255;
    const luminance = (rgb: number[]) => rgb.slice(0, 3).map(value => value / 255)
      .map(value => value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4)
      .reduce((sum, value, index) => sum + value * [0.2126, 0.7152, 0.0722][index], 0);
    const a = luminance(adjacent);
    const b = luminance(adjacent.map((value, index) => value * (1 - alpha) + rgba[index] * alpha));
    const ratio = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    return { ...evidence, adjacent, ratio, meetsThreeToOne: ratio >= 3 };
  });
}

async function attachJson(testInfo: TestInfo, name: string, data: unknown) {
  await testInfo.attach(name, { body: JSON.stringify(data, null, 2), contentType: 'application/json' });
}

async function auditSurface(page: Page, testInfo: TestInfo, surface: string, options: {
  dialog?: Locator;
  touch: boolean;
  targets: Record<string, Locator>;
  labels: Record<string, Locator>;
  focus?: Locator;
  capture?: boolean;
}) {
  const scope = options.dialog ?? page.locator(workspaceSelector);
  const selector = options.dialog ? modalSelector : workspaceSelector;
  await expect(scope).toBeVisible();
  if (options.dialog) {
    // These flows open one modal; assert that the axe scope is that topmost dialog.
    await expect(page.locator(modalSelector).filter({ visible: true })).toHaveCount(1);
    await expect(scope.and(page.locator(modalSelector))).toBeVisible();
    await expect(scope).toHaveCSS('opacity', '1');
  }
  await settleStyles(scope);
  const { violations, incomplete } = await new AxeBuilder({ page }).include(selector).analyze();
  await attachJson(testInfo, `${surface}-axe.json`, { violations, incomplete });
  expect.soft(violations.filter(({ impact }) => impact === 'serious' || impact === 'critical'),
    `${surface}: serious and critical scoped axe findings (no waivers)`).toEqual([]);

  const geometry = await scope.evaluate(element => {
    const root = document.documentElement;
    const { left, right, top, bottom } = element.getBoundingClientRect();
    return {
      viewport: { width: root.clientWidth, height: root.clientHeight },
      horizontalOverflow: Math.max(0, -left, right - root.clientWidth, root.scrollWidth - root.clientWidth, element.scrollWidth - element.clientWidth),
      verticalOverflow: Math.max(0, -top, bottom - root.clientHeight),
    };
  });
  expect.soft(geometry.horizontalOverflow, `${surface}: scope and document fit horizontally`).toBeLessThanOrEqual(1);
  if (options.dialog) expect.soft(geometry.verticalOverflow, `${surface}: dialog stays within the viewport`).toBeLessThanOrEqual(1);

  const targets: Record<string, { width: number; height: number } | null> = {};
  for (const [name, control] of Object.entries(options.targets)) {
    await expect.soft(control, `${surface}: named control ${name}`).toBeVisible();
    if (options.touch) {
      const bounds = await control.boundingBox();
      targets[name] = bounds && { width: bounds.width, height: bounds.height };
      expect.soft(Math.min(bounds?.width ?? 0, bounds?.height ?? 0), `${surface}: ${name} touch target in CSS px`).toBeGreaterThanOrEqual(44);
    }
  }
  const labels: Record<string, boolean> = {};
  for (const [name, label] of Object.entries(options.labels)) {
    await expect.soft(label, `${surface}: visible ${name}`).toBeVisible();
    labels[name] = await label.isVisible() && await textFits(label);
    expect.soft(labels[name], `${surface}: ${name} text is not clipped`).toBe(true);
  }
  const focus = options.focus ? await focusSample(options.focus) : null;
  if (focus) expect.soft(focus.visible, `${surface}: keyboard focus-visible state`).toBe(true);
  await attachJson(testInfo, `${surface}-measurements.json`, { geometry, targets, labels, focus });
  if (options.capture) {
    const name = `${surface}.png`;
    const path = testInfo.outputPath(name);
    if (options.dialog) await scope.screenshot({ path });
    else await page.screenshot({ path });
    await testInfo.attach(name, { path, contentType: 'image/png' });
  }
}

for (const { device, width, height, hasTouch } of viewports) {
  test.describe(`${device} ${width}×${height}`, () => {
    // CSS viewport and real synthesized taps, not a physical device or mobile UA.
    test.use({ viewport: { width, height }, hasTouch, reducedMotion: 'reduce', serviceWorkers: 'block' });

    for (const theme of ['light', 'dark'] as const) {
      test(`Sales Administration accessibility in ${theme}`, async ({ page }, testInfo) => {
        test.setTimeout(90_000);
        await signIn(page);
        const origin = new URL(page.url()).origin;
        const rows = [delivered, draft].map(({ id, customer_id, status, payment_status, created_at, total, exact }) => ({
          id, customer: customer_id === null ? null : customer, status, payment_status, created_at, total, exact, store, items_count: 1,
        }));
        await hydrate(page, listPath, 'SalesOrders/Index', {
          stores: [store], filters: {}, orders: { data: rows, meta: { current_page: 1, last_page: 1, per_page: 20, total: rows.length } },
        }, 2);
        const createPath = `${listPath}/create`;
        await hydrate(page, createPath, 'SalesOrders/Create/Index', { stores: [store] }, 2);
        const editPath = `${listPath}/${draft.id}/edit`;
        await hydrate(page, editPath, 'SalesOrders/Edit/Index', {
          order: draft, saleActions: { edit: true, manage: true, collect: false }, canReceivePayments: false, ...noReassignment,
        }, 2);
        await hydrate(page, showPath, 'SalesOrders/Show/Index', {
          order: {
            ...delivered, total: 24.125, sub_total: 24.125, outstanding_balance: 14.125,
            exact: { ...delivered.exact, sub_total: '24.125', total: '24.125', outstanding_balance: '14.125' },
          },
          canReceivePayments: true, canExceptionallyCancel: false, ...noReassignment,
          collection: { can_collect: true, effective_business_date: '2025-01-01', monetary_precision: 2, business_timezone: 'America/La_Paz' },
        }, 2);
        await hydrate(page, handoverPath, 'SalesOrders/Edit/Index', {
          order: validated, saleActions: { edit: false, manage: true, collect: false }, canReceivePayments: false, ...noReassignment,
        }, 2);
        await page.route(url => url.origin === origin && url.pathname === previewPath, route =>
          route.fulfill({ json: { data: { token: 'sales-audit-read-only-preview', allocations: [allocation] } } }),
        );
        const blockedWrites: string[] = [];
        // Login is the only real POST. Register last so no later mutation can reach Laravel or a fixture.
        await page.route('**/*', async route => {
          const { pathname } = new URL(route.request().url());
          const method = route.request().method();
          if (method === 'GET' || method === 'HEAD') return route.fallback();
          blockedWrites.push(`${method} ${pathname}`);
          await route.abort();
        });

        const workspace = page.locator(workspaceSelector);
        const heading = workspace.getByRole('heading', { level: 1 });
        const button = (scope: Locator, name: string | RegExp) => scope.getByRole('button', { name, exact: true });
        const save = button(workspace, 'Guardar');
        const openPage = async (path: string, title: string | RegExp) => {
          await page.goto(path);
          await expect(page).toHaveURL(path);
          await expect(heading).toHaveAccessibleName(title);
          const root = page.locator('html');
          await expect(root).toHaveClass(/\bapp-dark\b/);
          // Same theme selector as the other local audits; do not persist user settings.
          if (theme === 'light') {
            await root.evaluate(element => element.classList.remove('app-dark'));
            await expect(root).not.toHaveClass(/\bapp-dark\b/);
          }
        };
        const escape = async (dialog: Locator, opener: Locator) => {
          await page.keyboard.press('Escape');
          await expect(dialog).toBeHidden();
          await expect.soft(opener, 'Escape returns focus to the original trigger').toBeFocused();
        };
        const expectFocusInside = (dialog: Locator) => expect.soft.poll(() => dialog.evaluate(element =>
          element.contains(document.activeElement)), { message: 'Keyboard focus enters the open modal' }).toBe(true);

        await test.step('Populated list', async () => {
          await openPage(listPath, 'Pedidos de venta');
          const add = button(workspace, 'Agregar pedido de venta');
          const search = workspace.getByRole('textbox', { name: 'Buscar ventas', exact: true });
          await add.focus();
          await page.keyboard.press('Tab');
          await expect.soft(search, 'Tab from Add reaches the named search field').toBeFocused();
          const recordNumber = page.getByText(`#${delivered.id}`, { exact: true });
          const record = workspace.getByRole('row').filter({ has: recordNumber })
            .or(workspace.getByRole('listitem').filter({ has: recordNumber }));
          await auditSurface(page, testInfo, 'list', {
            touch: hasTouch, focus: search, capture: device === 'desktop',
            targets: { 'Agregar pedido de venta': add, 'Buscar ventas': search, 'Filtros de ventas': button(workspace, /^(Filtros de ventas|Filtrar y ordenar)$/), [`Abrir pedido ${delivered.id}`]: button(workspace, `Abrir pedido ${delivered.id}`) },
            labels: {
              heading, 'record number': record.getByText(`#${delivered.id}`, { exact: true }), store: record.getByText(store.name, { exact: true }),
              'creation date and time': record.locator(`time[datetime="${delivered.created_at}"]`),
              'payment status': record.getByText('Pagado parcialmente', { exact: true }),
            },
          });
        });

        await test.step('Create', async () => {
          await openPage(createPath, /^Crear (?:orden de venta|venta)$/i);
          await auditSurface(page, testInfo, 'create', {
            touch: hasTouch,
            targets: { Guardar: save, 'Agregar productos': button(workspace, 'Agregar productos') },
            labels: { heading, Tienda: workspace.locator('label[for="so-store"]') },
          });
        });

        await test.step('Edit draft', async () => {
          await openPage(editPath, new RegExp(`^Editar (?:orden de venta|venta) #${draft.id}$`, 'i'));
          await expect(workspace.getByRole('textbox', { name: 'Notas', exact: true })).toBeVisible();
          await auditSurface(page, testInfo, 'edit', {
            touch: hasTouch, targets: { Guardar: save, 'Agregar productos': button(workspace, 'Agregar productos') },
            labels: { heading, 'original store': workspace.getByText(store.name, { exact: true }), Notas: workspace.locator('label[for="so-notes"]') },
          });
        });

        const collection = page.getByRole('dialog', { name: 'Registrar pago', exact: true });
        const collect = button(workspace, 'Registrar pago');
        await test.step('Detail with original receipt', async () => {
          await openPage(showPath, new RegExp(`^(?:Pedido de venta|Orden de venta|Venta) #${delivered.id}$`, 'i'));
          await auditSurface(page, testInfo, 'detail', {
            touch: hasTouch, capture: device === 'tablet-landscape', targets: { 'Registrar pago': collect },
            labels: { heading, 'historical payment method': workspace.getByText(/^Tarjeta de crédito$/i).filter({ visible: true }) },
          });
        });

        await test.step('Open collection', async () => {
          await collect.press('Enter');
          const amount = collection.getByRole('textbox', { name: /^Importe a cobrar/ });
          const methods = collection.getByRole('group', { name: /Método de Pago/i });
          const cash = methods.locator('label').filter({ has: page.getByRole('radio', { name: 'Efectivo', exact: true }) });
          const qr = methods.locator('label').filter({ has: page.getByRole('radio', { name: 'QR', exact: true }) });
          await expect(amount).toBeVisible();
          await expect.soft(amount, 'Keyboard entry focuses the named amount').toBeFocused();
          await expect.soft(amount).toHaveAttribute('inputmode', 'decimal');
          const amountId = await amount.getAttribute('id');
          expect(amountId, 'The named amount has an explicit associated label').toBeTruthy();
          await auditSurface(page, testInfo, 'collection', {
            dialog: collection, touch: hasTouch, focus: amount, capture: device === 'phone',
            targets: { 'Importe a cobrar': amount, Efectivo: cash, QR: qr, 'Confirmar cobro en efectivo': button(collection, 'Confirmar cobro en efectivo') },
            labels: {
              'Importe a cobrar': collection.locator(`label[for="${amountId}"]`),
              'Saldo pendiente original': collection.getByText('Saldo pendiente original', { exact: true }),
              'Importe redondeado para saldar': collection.getByText('Importe redondeado para saldar', { exact: true }),
            },
          });
          await escape(collection, collect);
          if (hasTouch) {
            await collect.tap();
            // Closing is reversible and does not submit the form.
            await button(collection.locator('.p-dialog-footer'), 'Cancelar').tap();
            await expect(collection).toBeHidden();
          }
        });

        await test.step('Open handover preview', async () => {
          await openPage(handoverPath, new RegExp(`^Editar (?:orden de venta|venta) #${validated.id}$`, 'i'));
          const opener = button(workspace, 'Entrega de productos');
          await opener.press('Enter');
          const dialog = page.getByRole('dialog', { name: `Entrega de productos #${validated.id}`, exact: true });
          const review = dialog.getByRole('heading', { name: 'Vista previa de entrega', exact: true });
          await expect(review).toBeVisible();
          await expectFocusInside(dialog);
          const confirm = button(dialog, 'Confirmar entrega');
          await expect(confirm).toBeEnabled(); // The synthetic read loaded; never activate it.
          await auditSurface(page, testInfo, 'handover', {
            dialog, touch: hasTouch, capture: device === 'phone',
            targets: { Cancelar: button(dialog, 'Cancelar'), 'Confirmar entrega': confirm },
            labels: { review, product: dialog.getByRole('heading', { name: allocationProduct, exact: true }), location: dialog.getByText(allocation.location_code, { exact: true }) },
          });
          await escape(dialog, opener);
        });

        expect(blockedWrites, 'Sales audit must not attempt any data writes after authentication').toEqual([]);
      });
    }
  });
}
