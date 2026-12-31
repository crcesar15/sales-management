import { expect, test, type Page } from '@playwright/test';
import { signIn } from './helpers';

async function registerStore(page: Page, name: string, code: string) {
  await page.goto('/stores/create');
  await page.getByRole('textbox', { name: 'Nombre de la sucursal' }).fill(name);
  await page.getByRole('textbox', { name: 'Código', exact: true }).fill(code);
  await page.getByRole('button', { name: /^Guardar$/i }).click();
  await expect(page).toHaveURL(/\/stores\/\d+\/edit$/);
}

const search = (page: Page) => page.getByRole('searchbox', { name: 'Buscar' })
  .or(page.getByRole('textbox', { name: 'Buscar' }));

test('Stores uses the administrative results range and pagination in both layouts', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page);
  await registerStore(page, 'Parity Alpha', 'PARITY1');
  await registerStore(page, 'Parity Beta', 'PARITY2');
  await page.goto('/stores?filter=Parity&per_page=1');
  const pager = page.getByRole('navigation', { name: 'Paginación', exact: true });
  await expect(pager.getByText('Mostrando 1–1 de 2')).toBeVisible();
  await expect(pager.getByRole('combobox', { name: 'Por página', exact: true })).toBeVisible();
  await pager.getByRole('button', { name: /^(?:Siguiente|Página siguiente|Siguiente página|Next Page)$/i }).click();
  await expect(page).toHaveURL(url => url.searchParams.get('page') === '2' && url.searchParams.get('per_page') === '1');
  await expect(pager.getByText('Mostrando 2–2 de 2')).toBeVisible();
  await page.setViewportSize({ width: 390, height: 844 });
  await expect(pager.getByText('Mostrando 2–2 de 2')).toBeVisible();
  await expect(pager.getByRole('combobox', { name: 'Por página', exact: true })).toHaveCount(0);
  await expect(pager.locator('[aria-current="page"]')).toHaveText('2');
  const compactList = page.getByRole('list').filter({ hasText: 'Parity Beta' });
  await expect(compactList).toHaveCSS('border-top-width', '1px');
  await expect(compactList).toHaveCSS('border-bottom-width', '1px');
  await expect(compactList.locator('dd').last()).toHaveCSS('text-align', 'right');
  await page.goto('/stores?filter=Parity');
  await expect(pager.getByText('Mostrando 1–2 de 2')).toBeVisible();
  await expect(pager.locator('[aria-current="page"]')).toHaveText('1');
});

test('Stores reflects the applied sort and retains page size when searching', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page);
  await registerStore(page, 'Query Store', 'QUERY5054');
  await page.goto('/stores?status=active&filter=Query&order_by=name&order_direction=desc&per_page=7');
  await expect(page.getByRole('columnheader', { name: 'Nombre', exact: true })).toHaveAttribute('aria-sort', 'descending');
  await expect(page.getByRole('columnheader', { name: 'Dirección', exact: true })).not.toHaveAttribute('aria-sort', /.+/);
  await search(page).fill('Query Store');
  await expect(page).toHaveURL(url => url.searchParams.get('filter') === 'Query Store'
    && url.searchParams.get('per_page') === '7' && url.searchParams.get('order_direction') === 'desc');
  await expect(page.getByText('Query Store', { exact: true })).toBeVisible();
});

test('mobile Stores reflows results and exposes reachable named row actions', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await signIn(page);
  await registerStore(page, 'Compact Store', 'ROW5054');
  await page.goto('/stores?filter=Compact');
  const row = page.getByRole('listitem').filter({ hasText: 'Compact Store' });
  await expect(row.getByText('ROW5054')).toBeVisible();
  await expect(row.getByRole('button', { name: /Editar.*Compact Store/i })).toBeInViewport();
  const more = row.getByRole('button', { name: /Más acciones.*Compact Store/i });
  await expect(more).toBeInViewport();
  await more.click();
  await expect(page.getByRole('dialog').getByRole('button', { name: 'Archivar', exact: true })).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(more).toBeFocused();
});

test('archived row visibility mirrors the existing Restore permission, not Edit', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page);
  let permission = 'store.restore';
  await page.route('**/stores?status=archived', async route => {
    const response = await route.fetch();
    const html = await response.text();
    const pageScript = /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/;
    expect(html).toMatch(pageScript);
    const body = html.replace(pageScript, (_, opening, json, closing) => {
      const inertia = JSON.parse(json);
      inertia.props.auth.user.permissions = ['store.view', permission];
      inertia.props.stores.data = [{ id: 99, name: 'Archived Store', code: 'DEMO99', status: 'inactive', deleted_at: '2025-01-01', users_count: 0 }];
      Object.assign(inertia.props.stores.meta, { total: 1, current_page: 1, last_page: 1 });
      return opening + JSON.stringify(inertia).replaceAll('<', '\\u003c') + closing;
    });
    await route.fulfill({ response, body });
  });
  await page.goto('/stores?status=archived');
  const row = page.getByRole('row').filter({ hasText: 'Archived Store' });
  await expect(row.getByRole('button', { name: /Restaurar.*Archived Store/i })).toBeVisible();
  permission = 'store.edit';
  await page.reload();
  await expect(row).toBeVisible();
  await expect(row.getByRole('button', { name: /Restaurar/i })).toHaveCount(0);
});

test('a failed list visit can be retried without changing the applied filters', async ({ page }) => {
  await signIn(page);
  await page.goto('/stores?status=archived&per_page=7');
  let fail = true;
  await page.route(url => url.pathname === '/stores' && url.searchParams.get('filter') === 'No matching store', async route => {
    if (fail) await route.abort();
    else await route.continue();
  });
  await search(page).fill('No matching store');
  const retry = page.getByRole('button', { name: 'Reintentar', exact: true });
  await expect(retry).toBeVisible();
  expect(new URL(page.url()).searchParams.get('filter')).toBeNull();
  fail = false;
  await retry.click();
  await expect(page).toHaveURL(url => url.searchParams.get('filter') === 'No matching store'
    && url.searchParams.get('status') === 'archived' && url.searchParams.get('per_page') === '7');
  await expect(page.getByText('No se encontraron resultados', { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Limpiar búsqueda y filtros', exact: true })).toBeVisible();
});

test('retry uses the latest search rather than a superseded failed query', async ({ page }) => {
  await signIn(page);
  await page.goto('/stores?per_page=7');
  await page.route(url => url.pathname === '/stores' && url.searchParams.get('filter') === 'Old query', route => route.abort());
  await search(page).fill('Old query');
  const retry = page.getByRole('button', { name: 'Reintentar', exact: true });
  await expect(retry).toBeVisible();
  // Start the debounce and click within the same browser event turn.
  await search(page).evaluate(input => {
    (input as HTMLInputElement).value = 'New query';
    input.dispatchEvent(new Event('input', { bubbles: true }));
    const button = Array.from(document.querySelectorAll('button')).find(candidate => candidate.textContent?.trim() === 'Reintentar');
    if (!button) throw new Error('Retry control missing');
    button.click();
  });
  await expect(page).toHaveURL(url => url.searchParams.get('filter') === 'New query' && url.searchParams.get('per_page') === '7');
  await expect(search(page)).toHaveValue('New query');
});

test('a failed sort rolls the table indicator back to the applied order', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page);
  await registerStore(page, 'Sort Probe', 'SORT5054');
  await page.goto('/stores?order_by=name&order_direction=asc');
  const name = page.getByRole('columnheader', { name: 'Nombre', exact: true });
  await page.route(url => url.pathname === '/stores' && url.searchParams.get('order_direction') === 'desc', route => route.abort());
  await name.click();
  await expect(page.getByRole('button', { name: 'Reintentar', exact: true })).toBeVisible();
  await expect(name).toHaveAttribute('aria-sort', 'ascending');
  expect(new URL(page.url()).searchParams.get('order_direction')).toBe('asc');
});
