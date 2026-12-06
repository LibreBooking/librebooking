import { test, expect, type Locator, type Page } from '@playwright/test';

// Names from e2e-seed.sql. The resource is stored entity-encoded, as the admin
// pages store names; the group is stored raw, as the API stores them. Both must
// show as text: if their markup were parsed, the image would run its onerror.
const resourceName = 'Lab <img src=x onerror=window.e2eInjected=1>';
const groupName = 'Group <img src=x onerror=window.e2eInjected=1>';

async function expectShownAsText(label: Locator, name: string) {
  await expect(label).toHaveText(name);
  await expect(label.locator('img')).toHaveCount(0);
}

async function expectNothingInjected(page: Page) {
  expect(await page.evaluate(() => 'e2eInjected' in window)).toBe(false);
}

test.describe('resource and group names with markup', () => {
  test('show as text in the reservation resource tree and after adding the resource', async ({ page }) => {
    await page.goto('reservation.php?rid=1&sid=1');
    await page.locator('#btnAddResources').click();
    const dialog = page.locator('#dialogResourceGroups');
    await expect(dialog).toBeVisible();

    const group = dialog.locator('label', { has: page.locator('.additionalResourceGroupCheckbox') });
    await expectShownAsText(group.filter({ hasText: groupName }), groupName);

    // The resource is listed under the root group and under its own group.
    const resource = dialog.locator('label', { hasText: resourceName });
    await expect(resource).toHaveCount(2);
    for (const label of await resource.all()) {
      await expectShownAsText(label, resourceName);
    }

    await resource.first().locator('input[type="checkbox"]').check();
    await dialog.locator('.btnConfirmAddResources').click();
    await expect(dialog).toBeHidden();

    const added = page.locator('#additionalResources .resourceDetails');
    await expect(added).toHaveCount(1);
    await expectShownAsText(added, resourceName);
    await expectNothingInjected(page);
  });

  test('show as text in the resource groups tree of the resources page', async ({ page }) => {
    await page.goto('admin/manage_resources.php');

    await expectShownAsText(page.locator('#resourceGroups label', { hasText: groupName }), groupName);
    await expectNothingInjected(page);
  });
});
