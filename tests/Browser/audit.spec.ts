import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { login } from './helpers';

test('report accessibility findings on the list and editor', async ({ page }, testInfo) => {
  await login(page);
  const list = await new AxeBuilder({ page }).analyze();
  await page.locator('.p-button-raised').click();
  await expect(page.locator('[role=dialog] input#name')).toBeVisible();
  const dialog = await new AxeBuilder({ page }).analyze();
  const findings = { list: list.violations, dialog: dialog.violations };
  await testInfo.attach('axe-violations.json', { body: JSON.stringify(findings, null, 2), contentType: 'application/json' });
  console.log(JSON.stringify(findings, null, 2));
  const serious = [...list.violations, ...dialog.violations].filter((violation) => ['serious', 'critical'].includes(violation.impact ?? ''));
  expect(serious, 'Serious and critical accessibility findings remain visible; no waivers.').toEqual([]);
});
