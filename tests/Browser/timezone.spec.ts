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
