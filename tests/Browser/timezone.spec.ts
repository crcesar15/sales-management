import { expect, test, type Request } from '@playwright/test';
import { signIn } from './helpers';

test('business timezone changes only after explicit confirmation', async ({ page }) => {
  await signIn(page);

  // This instant is on different calendar days in the two business zones.
  const instant = '2026-01-16T03:30:00.000Z';
  await page.clock.setFixedTime(new Date(instant));
  await page.goto('/settings');
  expect(await page.evaluate(() => Intl.DateTimeFormat().resolvedOptions().timeZone)).toBe('Asia/Tokyo');

  const initialZone = 'America/La_Paz';
  const newZone = 'Europe/Madrid';
  const activeZone = (zone: string) => page.getByText(`Zona horaria actual del negocio: ${zone}`, { exact: true });
  const field = (name: string) => page.getByRole('combobox', { name, exact: true });
  const timezone = field('Zona Horaria');
  const dateFormat = field('Formato de Fecha');
  const datetimeFormat = field('Formato de Fecha y Hora');
  const save = page.getByRole('button', { name: 'Guardar', exact: true });
  const dialog = page.getByRole('dialog', { name: '¿Cambiar la zona horaria del negocio?' });
  const confirm = dialog.getByRole('button', { name: 'Confirmar cambio de zona horaria' });
  const cancel = dialog.getByRole('button', { name: 'Cancelar', exact: true });

  const isGeneralUpdate = (request: Request) => request.method() === 'PUT'
    && new URL(request.url()).pathname === '/settings/general';
  const updates: Request[] = [];
  page.on('request', request => { if (isGeneralUpdate(request)) updates.push(request); });

  const saved = async (submit: () => Promise<void>) => {
    const [response] = await Promise.all([
      page.waitForResponse(response => isGeneralUpdate(response.request())),
      submit(),
    ]);
    expect(response.status()).toBe(303);
    await expect(page.getByText('Configuraciones guardadas exitosamente', { exact: true })).toBeVisible();
    return response.request().postDataJSON();
  };

  const select = async (control: ReturnType<typeof field>, option: string) => {
    await control.click();
    await page.getByRole('option', { name: option, exact: true }).click();
  };

  await expect(activeZone(initialZone)).toBeVisible();
  await select(dateFormat, 'DD-MM-YYYY');
  await select(datetimeFormat, 'DD-MM-YYYY HH:mm');
  const formatOnly = await saved(() => save.click());
  expect(formatOnly).toMatchObject({
    timezone: initialZone,
    date_format: 'DD-MM-YYYY',
    datetime_format: 'DD-MM-YYYY HH:mm',
  });
  expect(formatOnly).not.toHaveProperty('timezone_confirmation');
  await expect(dialog).toBeHidden();
  await page.reload();
  await expect(activeZone(initialZone)).toBeVisible();
  await expect(dateFormat).toHaveText('DD-MM-YYYY');
  await expect(datetimeFormat).toHaveText('DD-MM-YYYY HH:mm');

  await select(timezone, newZone);
  const showComparison = async () => {
    await save.click();
    await expect(dialog).toBeVisible();
    await expect(cancel).toBeFocused();
    await expect(dialog.getByText('Zona horaria actual', { exact: true })).toBeVisible();
    await expect(dialog.getByText('Nueva zona horaria', { exact: true })).toBeVisible();
    const previews = dialog.locator('time');
    await expect(previews).toHaveText([
      '15-01-2026 23:30 America/La_Paz',
      '16-01-2026 04:30 Europe/Madrid',
    ]);
    for (const preview of await previews.all()) await expect(preview).toHaveAttribute('datetime', instant);
  };

  await showComparison();
  await cancel.click();
  await expect(dialog).toBeHidden();
  await expect(save).toBeFocused();
  await expect(timezone).toHaveText(newZone);
  await expect(activeZone(initialZone)).toBeVisible();
  expect(updates).toHaveLength(1);

  await showComparison();
  await page.keyboard.press('Escape');
  await expect(dialog).toBeHidden();
  await expect(save).toBeFocused();
  await expect(timezone).toHaveText(newZone);
  await expect(activeZone(initialZone)).toBeVisible();
  expect(updates).toHaveLength(1);
  await page.reload();
  await expect(activeZone(initialZone)).toBeVisible();
  await expect(timezone).toHaveText('America/La Paz');

  await select(timezone, newZone);
  await showComparison();
  expect(updates).toHaveLength(1);
  const activation = await saved(() => confirm.click());
  expect(activation.timezone_confirmation).toEqual({ from: initialZone, to: newZone, version: 0 });

  await page.reload();
  await expect(activeZone(newZone)).toBeVisible();
  await expect(timezone).toHaveText(newZone);

  await select(timezone, 'America/La Paz');
  await select(dateFormat, 'DD/MM/YYYY');
  await select(datetimeFormat, 'DD/MM/YYYY HH:mm');
  await save.click();
  await expect(dialog).toBeVisible();
  await expect(dialog.locator('time')).toHaveText([
    '16/01/2026 04:30 Europe/Madrid',
    '15/01/2026 23:30 America/La_Paz',
  ]);
  expect(updates).toHaveLength(2);
  const restoration = await saved(() => confirm.click());
  expect(restoration.timezone_confirmation).toEqual({ from: newZone, to: initialZone, version: 1 });

  await page.reload();
  await expect(activeZone(initialZone)).toBeVisible();
  await expect(dateFormat).toHaveText('DD/MM/YYYY');
  await expect(datetimeFormat).toHaveText('DD/MM/YYYY HH:mm');
  expect(updates).toHaveLength(3);
});

test('a legacy supplier price becomes available only after explicit confirmation', async ({ page }) => {
  await signIn(page);
  const pricing = '/inventory/variants/62?tab=pricing';
  const catalog = '/vendors/62/catalog';
  const offerEdit = `${catalog}/62/edit`;
  const warning = page.getByText('Las ofertas sin verificar no se pueden usar para calcular el costo de reposición. Confirme o actualice sus precios en el catálogo del proveedor.', { exact: true });
  const supplier = page.getByRole('combobox').and(page.locator('#pricing-supplier-62'));
  const supplierOption = page.getByRole('option', { name: /Browser Timezone Supplier/ });

  await page.goto(pricing);
  await expect(warning).toBeVisible();
  await supplier.click();
  await expect(page.getByRole('listbox')).toBeVisible();
  await expect(supplierOption).toHaveCount(0);

  await page.goto(offerEdit);
  await expect(page.getByText('Precio sin verificar', { exact: true })).toBeVisible();
  await expect(page.getByText('Confirme o actualice este precio antes de usarlo como oferta vigente.', { exact: true })).toBeVisible();
  const confirmation = page.getByRole('checkbox', { name: 'El proveedor confirmó este precio (opcional)', exact: true });
  await expect(confirmation).not.toBeChecked();
  await confirmation.check();
  const [update] = await Promise.all([
    page.waitForResponse(response => response.request().method() === 'PUT' && new URL(response.url()).pathname === `${catalog}/62`),
    page.getByRole('button', { name: 'Guardar', exact: true }).click(),
  ]);
  expect(update.status()).toBe(303);
  expect(update.request().postDataJSON()).toMatchObject({ confirm_price: true, price: 10 });
  await expect(page).toHaveURL(url => url.pathname === catalog);

  await page.goto(offerEdit);
  await expect(page.getByText('Precio vigente', { exact: true })).toBeVisible();
  await expect(page.getByText('Fecha de confirmación del precio', { exact: true })).toBeVisible();
  await expect(page.getByText('Vencimiento del precio', { exact: true })).toBeVisible();

  await page.goto(pricing);
  await expect(warning).toBeHidden();
  await supplier.click();
  await expect(supplierOption).toBeVisible();
});

test('Dashboard opens the closed-shift detail with its original reporting period', async ({ page }) => {
  await signIn(page);
  await page.goto('/home?preset=custom&from=2025-02-12&to=2025-02-12&comparison=off');
  const panel = page.getByRole('region', { name: 'Cobros y turnos' });
  await expect(panel.getByText('1 turnos cerrados en el período seleccionado', { exact: true })).toBeVisible();
  await panel.getByRole('button', { name: 'Revisar turnos cerrados' }).click();

  await expect(page).toHaveURL(url => url.pathname === '/shifts' && Boolean(url.searchParams.get('report_period')));
  await expect(page.getByText('Período del panel: de 12/02/2025 a 12/02/2025')).toBeVisible();
  await expect(page.getByText('Turnos encontrados: 1', { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: /Ver turno de Browser Receipt Register/ })).toBeVisible();
  await expect(page.getByRole('button', { name: /Ver turno de Browser Outside Period Register/ })).toHaveCount(0);
});

test('a documented reassignment moves the application, not the closed-shift receipt', async ({ page }) => {
  await signIn(page);
  const source = '/sales-orders/621';
  const target = '/sales-orders/622';
  const reason = 'El recibo se aplicó a la venta equivocada del mismo cliente.';
  const totals = page.getByRole('region', { name: 'Totales de pago' });
  const applied = totals.getByText('Pagos aplicados', { exact: true }).locator('xpath=following-sibling::span[1]');
  const outstanding = totals.getByText('Saldo pendiente', { exact: true }).locator('xpath=following-sibling::span[1]');
  const history = page.getByRole('region', { name: 'Reasignaciones de recibos' });
  const fact = (scope: ReturnType<typeof page.locator>, label: string) => scope.getByText(label, { exact: true }).locator('xpath=following-sibling::dd[1]');

  await page.goto(source);
  await expect(applied).toHaveText('USD 10.125');
  await expect(outstanding).toHaveText('USD 0.00');
  const reassign = page.getByRole('button', { name: /^Reasignar recibo n\.º \d+$/ });
  const receiptId = (await reassign.getAttribute('aria-label'))?.match(/\d+$/)?.[0];
  if (!receiptId) throw new Error('The reassignment action does not identify its receipt.');
  const receipt = `Recibo n.º ${receiptId}`;
  const correctionPath = `${source}/payments/${receiptId}/reassignment`;
  const isCorrection = (request: Request) => request.method() === 'POST' && new URL(request.url()).pathname === correctionPath;
  const corrections: Request[] = [];
  page.on('request', request => { if (isCorrection(request)) corrections.push(request); });
  await reassign.click();

  const dialog = page.getByRole('dialog', { name: `Reasignar recibo n.º ${receiptId}` });
  const submit = dialog.getByRole('button', { name: 'Reasignar recibo', exact: true });
  await dialog.getByRole('combobox', { name: 'Venta de destino' }).click();
  await page.getByRole('option', { name: 'Venta n.º 622 · Saldo: USD 10.125', exact: true }).click();
  await submit.click();
  await expect(dialog.getByText('El motivo es requerido', { exact: true })).toBeVisible();
  await expect(dialog.getByRole('textbox', { name: 'Motivo' })).toBeFocused();
  expect(corrections).toHaveLength(0);

  await dialog.getByRole('textbox', { name: 'Motivo' }).fill(reason);
  const [updated] = await Promise.all([
    page.waitForResponse(response => isCorrection(response.request())),
    submit.click(),
  ]);
  expect(updated.status()).toBe(302);
  expect(updated.request().postDataJSON()).toMatchObject({ target_sales_order_id: 622, reason });
  await expect(dialog).toBeHidden();
  await expect(page.getByText('Aplicación anulada', { exact: true })).toBeVisible();
  await expect(applied).toHaveText('USD 0.00');
  await expect(outstanding).toHaveText('USD 10.125');
  await expect(history.getByRole('heading', { name: receipt, exact: true })).toBeVisible();
  await expect(fact(history, 'Aplicación original (anulada)')).toHaveText('Venta n.º 621');
  await expect(fact(history, 'Motivo')).toHaveText(reason);
  await expect(fact(history, 'Fecha de negocio del cobro')).toHaveText('12/02/2025');
  const originalInstant = '2025-02-13T03:30:00.000000Z';
  await expect(fact(history, 'Fecha y hora efectiva del cobro').locator('time')).toHaveAttribute('datetime', originalInstant);
  await expect(fact(history, 'Fecha y hora de registro del recibo').locator('time')).toHaveAttribute('datetime', originalInstant);
  const correctionTime = fact(history, 'Fecha y hora de registro de la corrección').locator('time');
  const correctedAt = await correctionTime.getAttribute('datetime');
  if (!correctedAt) throw new Error('The correction history does not expose its registration time.');

  await history.getByRole('link', { name: 'Venta n.º 622', exact: true }).click();
  await expect(page).toHaveURL(url => url.pathname === target);
  await expect(applied).toHaveText('USD 10.125');
  await expect(outstanding).toHaveText('USD 0.00');
  await expect(page.getByText('No se registraron recibos en esta venta', { exact: true })).toBeVisible();
  await expect(history.getByRole('heading', { name: receipt, exact: true })).toBeVisible();
  await expect(history.getByRole('link', { name: 'Venta n.º 621', exact: true })).toHaveAttribute('href', new RegExp(`${source}$`));
  await expect(fact(history, 'Motivo')).toHaveText(reason);

  await page.goto('/shifts');
  await page.getByRole('button', { name: /Ver turno de Browser Receipt Register/ }).click();
  await expect(page.getByText('12/02/2025 23:40 America/La_Paz', { exact: true })).toBeVisible();
  const shift = page.locator('main');
  await expect(fact(shift, 'Saldo de Cierre')).toHaveText('$110.13');
  await expect(fact(shift, 'Cobros en efectivo')).toHaveText('$10.13');
  await expect(history.getByRole('heading', { name: receipt, exact: true })).toBeVisible();

  await page.goto('/activity-logs?filter=sales_receipt_correction');
  const auditTime = page.locator('main time');
  await expect(auditTime).toHaveAttribute('datetime', correctedAt);
  // Compute the expected wall time independently in the configured zone, not the Tokyo browser zone.
  const displayed = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'America/La_Paz', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit',
  }).format(new Date(correctedAt)).replace(',', '');
  await expect(auditTime).toHaveText(`${displayed} UTC-04:00`);
  await page.getByRole('button', { name: 'Ver cambios', exact: true }).click();
  const audit = page.getByRole('dialog', { name: 'Cambios', exact: true });
  await expect(fact(audit, 'Recibo original')).toHaveText(receiptId);
  await expect(fact(audit, 'Venta original')).toHaveText('621');
  await expect(fact(audit, 'Venta de destino')).toHaveText('622');
});
