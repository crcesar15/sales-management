import { expect, test } from '@playwright/test';
import { login } from './helpers';

const customersPath = '/api/v1/customers';

test('POS quick creation validates optional email and assigns distinct customers who share it', async ({ page }) => {
  await login(page);
  // Only simulate the unrelated open shift and its debt warning. Customer lookup and creation use the real isolated app.
  await page.route('**/api/v1/pos/session', route => route.fulfill({ json: {
    store: { id: 1, name: 'Browser Store' },
    register: { id: 1, name: 'Browser Register' },
    shift: { id: 1, status: 'open', opened_at: null, opening_balance: 0 },
  } }));
  await page.route('**/api/v1/sales-orders/customer-debt?**', route => route.fulfill({ json: {
    data: { outstanding_balance: '0.00' },
  } }));
  await page.goto('/pos');

  const taxId = page.getByRole('textbox', { name: 'Identificación tributaria del cliente', exact: true });
  const dialog = page.getByRole('dialog', { name: 'Crear y asignar cliente', exact: true });
  const businessName = dialog.getByRole('textbox', { name: /^raz[oó]n social/i });
  const email = dialog.getByRole('textbox', { name: /correo.*opcional/i });
  const submit = dialog.getByRole('button', { name: 'Crear y asignar', exact: true });
  const clear = page.getByRole('button', { name: 'Quitar cliente', exact: true });
  const name = 'CUS-01 Shared Business';
  const sharedEmail = 'cus-01@example.test';
  const inlineError = dialog.getByText(/correo electr[oó]nico v[aá]lido/i);

  async function openFor(id: string) {
    await taxId.fill(id);
    await taxId.press('Enter');
    await expect(dialog).toBeVisible();
    await businessName.fill(name);
    await expect(email).toBeVisible();
    await expect(email).toHaveValue('');
  }

  async function createAndCheck(id: string, expectedEmail: string | null) {
    const [created] = await Promise.all([
      page.waitForResponse(response => response.request().method() === 'POST'
        && new URL(response.url()).pathname === customersPath),
      submit.click(),
    ]);
    expect(created.status()).toBe(201);
    const customer = await created.json();
    expect(customer).toMatchObject({ id: expect.any(Number), tax_id: id, tax_id_name: name, email: expectedEmail });
    await expect(dialog).toBeHidden();
    await expect(page.getByText(`${id} — ${name}`, { exact: true })).toBeVisible();
    return customer;
  }

  function lookup(id: string) {
    return page.request.get(`${customersPath}/find-by-tax-id`, {
      params: { tax_id: id },
      headers: { Accept: 'application/json', Referer: page.url() },
    });
  }

  await openFor('CUS01-001');
  await email.fill(sharedEmail);
  const first = await createAndCheck('CUS01-001', sharedEmail);
  await clear.click();

  await openFor('CUS01-002');
  await email.fill('not-an-email');
  await submit.click();
  await expect(inlineError).toBeVisible();
  await expect(email).toHaveAttribute('aria-invalid', 'true');
  await expect(businessName).toHaveValue(name);
  expect((await lookup('CUS01-002')).status()).toBe(404);

  await email.fill(sharedEmail);
  const second = await createAndCheck('CUS01-002', sharedEmail);
  expect(second.id).not.toBe(first.id);
  await clear.click();

  await openFor('CUS01-003');
  await createAndCheck('CUS01-003', null);

  const existing = await lookup('CUS01-001');
  expect(existing.status()).toBe(200);
  expect(await existing.json()).toMatchObject({ id: first.id, tax_id: 'CUS01-001', tax_id_name: name, email: sharedEmail });
});
