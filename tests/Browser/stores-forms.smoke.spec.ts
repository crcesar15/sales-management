import { expect, test, type Page } from '@playwright/test';
import { signIn } from './helpers';

const save = (page: Page) => page.getByRole('button', { name: /^Guardar$/i });
const name = (page: Page) => page.getByRole('textbox', { name: 'Nombre de la sucursal' });
const code = (page: Page) => page.getByRole('textbox', { name: 'Código', exact: true });

async function fillIdentity(page: Page, value: string, identifier: string) {
  await page.goto('/stores/create');
  await name(page).fill(value);
  await code(page).fill(identifier);
}

async function createStore(page: Page, value: string, identifier: string) {
  await fillIdentity(page, value, identifier);
  await save(page).click();
  await expect(page).toHaveURL(/\/stores\/\d+\/edit$/);
}

test('edit splits supporting sections only when the form fits both columns and keeps Save last', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page);
  await page.goto('/stores/create');
  const form = page.locator('form[id^="store-"]');
  const card = (title: string) => form.locator('.p-card').filter({ has: page.getByRole('heading', { name: title, exact: true }) });
  const identity = card('Información de la Sucursal');
  const status = card('Estado');
  const inventory = card('Inventario Inicial');
  const users = card('Usuarios Asignados');
  await expect(identity).toBeVisible();
  await expect(inventory).toHaveCount(0);
  await expect(users).toHaveCount(0);
  expect((await identity.boundingBox())!.width).toBeCloseTo((await form.boundingBox())!.width, 0);

  await createStore(page, 'Panel Layout Store', 'LAYOUT5054');
  await expect(users).toBeVisible();
  await expect.poll(async () => (await inventory.boundingBox())!.x - (await identity.boundingBox())!.x).toBeGreaterThan(0);
  const main = (await identity.boundingBox())!;
  const side = (await inventory.boundingBox())!;
  const assignments = (await users.boundingBox())!;
  expect(side.x).toBeGreaterThanOrEqual(main.x + main.width);
  expect(side.y).toBeCloseTo(main.y, 0);
  expect(main.width / side.width).toBeCloseTo(2, 1);
  expect(assignments.x).toBeCloseTo(side.x, 0);
  expect((await save(page).boundingBox())!.y).toBeGreaterThan(Math.max(
    assignments.y + assignments.height,
    (await status.boundingBox())!.y + (await status.boundingBox())!.height,
  ));

  for (const width of [960, 390]) {
    await page.setViewportSize({ width, height: 900 });
    await expect.poll(async () => Math.abs((await inventory.boundingBox())!.x - (await identity.boundingBox())!.x)).toBeLessThan(1);
    const lastField = (await status.boundingBox())!;
    const opening = (await inventory.boundingBox())!;
    const members = (await users.boundingBox())!;
    expect(opening.y).toBeGreaterThan(lastField.y + lastField.height);
    expect(members.y).toBeGreaterThan(opening.y + opening.height);
    expect((await save(page).boundingBox())!.y).toBeGreaterThan(members.y + members.height);
  }
});

test('create and edit mark required fields in red in both themes without marking optional fields', async ({ page }) => {
  await signIn(page);
  await page.goto('/stores/create');
  for (const mode of ['create', 'edit']) {
    for (const id of ['name', 'code', 'status']) {
      const marker = page.locator(`label[for="${id}"] span[aria-hidden="true"]`);
      await expect(marker).toHaveText('*');
      await expect(marker).toHaveClass(/\btext-red-700\b/);
      await expect(marker).toHaveClass(/\bdark:text-red-300\b/);
    }
    await expect(page.locator('label[for="city"] span')).toHaveCount(0);
    if (mode === 'create') await createStore(page, 'Required Marker Store', 'ASTER5054');
  }
});

test('mobile create marks required inputs and focuses the first associated error', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await signIn(page);
  await page.goto('/stores/create');
  await save(page).click();
  await expect(name(page)).toBeFocused();
  await expect(name(page)).toHaveAttribute('required', '');
  await expect(name(page)).toHaveAttribute('aria-invalid', 'true');
  await expect(name(page)).toHaveAccessibleDescription('Este campo es requerido');
  await expect(page.getByText(/Hay 2 campos pendientes/)).toHaveCount(1);
});

test('edit displays optional field errors and protects the dirty draft when opening the list', async ({ page }) => {
  await signIn(page);
  await createStore(page, 'Validation Store', 'FORM5054');
  const city = page.getByRole('textbox', { name: 'Ciudad', exact: true });
  const value = 'x'.repeat(101);
  await city.fill(value);
  await save(page).click();
  await expect(city).toBeFocused();
  await expect(city).toHaveAttribute('aria-invalid', 'true');
  await expect(city).toHaveAccessibleDescription(/100/);
  const editPath = page.url();
  const confirmLeave = page.waitForEvent('dialog');
  const navigate = page.getByRole('button', { name: 'Ver listado', exact: true }).click();
  const dialog = await confirmLeave;
  await dialog.dismiss();
  await navigate;
  await expect(page).toHaveURL(editPath);
  await expect(city).toHaveValue(value);
});

test('create keeps Save disabled for the complete pending request', async ({ page }) => {
  await signIn(page);
  await fillIdentity(page, 'Pending Store', 'WAIT5054');
  let release!: () => void;
  const wait = new Promise<void>(resolve => { release = resolve; });
  let requests = 0;
  await page.route('**/stores', async route => {
    if (route.request().method() === 'POST') { requests += 1; await wait; }
    await route.continue();
  });
  try {
    await save(page).click();
    await expect.poll(() => requests).toBe(1);
    await expect(page.getByRole('button', { name: 'Guardando…', exact: true })).toBeDisabled();
  } finally {
    release();
  }
  await expect(page).toHaveURL(/\/stores\/\d+\/edit$/);
  expect(requests).toBe(1);
});

test('edit exposes the server membership conflict on the assignment control and retains the selection', async ({ page }) => {
  await signIn(page);
  await createStore(page, 'Membership Store', 'MEM5054');
  await page.locator('form .p-select').getByRole('combobox').click();
  await page.getByRole('option', { name: 'Inactivo', exact: true }).click();
  const users = page.getByRole('combobox').filter({ visible: true }).last();
  await users.fill('Browser');
  await page.getByRole('option', { name: 'Browser Admin' }).click();
  await save(page).click();
  await expect(users).toBeFocused();
  await expect(users).toHaveAttribute('aria-invalid', 'true');
  await expect(users).toHaveAccessibleDescription(/asignaci|inactiv/i);
  await expect(page.getByRole('button', { name: /Remover.*Browser Admin/i })).toBeVisible();
  await expect(page).toHaveURL(/\/stores\/\d+\/edit$/);
});

test('finalizing opening inventory is separate from Save and retains the dirty edit', async ({ page }) => {
  await signIn(page);
  await createStore(page, 'Inventory Draft Store', 'INV5054');
  await name(page).fill('Unsaved inventory draft');
  const finalize = page.getByRole('button', { name: 'Finalizar Inventario Inicial', exact: true });
  await expect.poll(() => finalize.evaluate(button => Math.abs(
    button.getBoundingClientRect().width - button.parentElement!.getBoundingClientRect().width,
  ))).toBeLessThan(1);
  await finalize.click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Finalizar', exact: true }).click();
  await expect(page.getByText('El inventario inicial de esta tienda está finalizado.', { exact: true })).toBeVisible();
  await expect(name(page)).toHaveValue('Unsaved inventory draft');
  const response = await page.request.get(page.url());
  expect(response.ok()).toBe(true);
  const persisted = await response.text();
  expect(persisted).toContain('Inventory Draft Store');
  expect(persisted).not.toContain('Unsaved inventory draft');
});
