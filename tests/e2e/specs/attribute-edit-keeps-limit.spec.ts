import { test, expect, type Page } from '@playwright/test';

// e2e-seed.sql limits attribute 5 (resource) and attribute 6 (reservation) to Conference Room 2.
const cases = [
  { kind: 'resource', category: '4', attributeId: 5 },
  { kind: 'reservation', category: '1', attributeId: 6 },
];

for (const { kind, category, attributeId } of cases) {
  test(`editing a ${kind} attribute and saving without changes keeps its limit`, async ({ page }) => {
    const row = (p: Page) => p.locator(`#attributeList tr[attributeId="${attributeId}"]`);
    await page.goto('admin/manage_attributes.php');
    await page.locator('#attributeCategory').selectOption(category);
    await expect(row(page)).toContainText('Conference Room 2');

    await row(page).locator('a.edit .bi-pencil-square').click();
    const dialog = page.locator('#editAttributeDialog');
    await expect(dialog).toBeVisible();

    const refreshed = page.waitForResponse((response) => response.url().includes('dr=attributes'));
    await dialog.locator('button.save').click();
    await expect(dialog).toBeHidden();
    await refreshed;

    await expect(row(page)).toContainText('Conference Room 2');
  });
}
