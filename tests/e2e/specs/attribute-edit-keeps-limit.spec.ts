import { test, expect } from '@playwright/test';

// e2e-seed.sql limits attribute 5 (resource) and attribute 6 (reservation) to Conference Room 2.
const cases = [
  { kind: 'resource', category: '4', attributeId: 5 },
  { kind: 'reservation', category: '1', attributeId: 6 },
];

for (const { kind, category, attributeId } of cases) {
  test(`editing a ${kind} attribute and saving without changes keeps its limit`, async ({ page }) => {
    const row = page.locator(`#attributeList tr[attributeId="${attributeId}"]`);
    await page.goto('admin/manage_attributes.php');
    await page.locator('#attributeCategory').selectOption(category);
    await expect(row).toContainText('Conference Room 2');

    await row.locator('a.edit .bi-pencil-square').click();
    const dialog = page.locator('#editAttributeDialog');
    await expect(dialog).toBeVisible();

    const refreshed = page.waitForResponse((response) => response.url().includes('dr=attributes'));
    await dialog.locator('button.save').click();
    await expect(dialog).toBeHidden();
    await refreshed;

    await expect(row).toContainText('Conference Room 2');
  });
}

test('editing an unlimited attribute after a limited one shows that it applies to all', async ({ page }) => {
  const edit = (attributeId: number) =>
    page.locator(`#attributeList tr[attributeId="${attributeId}"] a.edit .bi-pencil-square`);
  const dialog = page.locator('#editAttributeDialog');
  await page.goto('admin/manage_attributes.php');
  await page.locator('#attributeCategory').selectOption('4');
  await expect(edit(5)).toBeVisible();

  await edit(5).click();
  await expect(dialog.locator('.attributeAsk')).toHaveValue('when');
  await expect(dialog.locator('.scopeCase')).toHaveCount(1);
  // Bootstrap ignores the dismiss while the dialog is still fading in
  await expect(async () => {
    await dialog.locator('button.cancel').click();
    await expect(dialog).toBeHidden({ timeout: 1000 });
  }).toPass();

  await edit(3).click();
  await expect(dialog.locator('.attributeAsk')).toHaveValue('always');
  await expect(dialog.locator('.scopeCase')).toHaveCount(0);
});
