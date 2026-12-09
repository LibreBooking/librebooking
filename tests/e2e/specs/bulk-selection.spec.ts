import { test, expect, type Page } from '@playwright/test';

// On a narrow screen DataTables Responsive moves the columns that do not fit
// into an expandable child row. The bulk selection column must stay in the
// table: its header holds "Select all" and the delete button, and a checkbox
// moved into a child row is detached from the page when the row collapses,
// so the bulk handlers would no longer find it.
test.use({ viewport: { width: 400, height: 800 } });

const pages = [
  { name: 'manage reservations', url: 'admin/manage_reservations.php', tableId: 'reservationTable' },
  { name: 'manage users', url: 'admin/manage_users.php', tableId: 'userList' },
];

// Clicks the expand control drawn at the start of the cell, not the link in it.
async function toggleChildRow(page: Page, tableId: string) {
  const control = page.locator(`#${tableId} > tbody > tr:not(.child)`).first().locator('td.dtr-control');
  const box = await control.boundingBox();
  expect(box).not.toBeNull();
  await control.click({ position: { x: 10, y: box!.height / 2 } });
}

for (const { name, url, tableId } of pages) {
  test(`${name} keeps the bulk selection usable on a narrow screen`, async ({ page }) => {
    await page.goto(url);
    const table = page.locator(`#${tableId}`);
    await expect(table.locator('tr.child')).toHaveCount(0);

    // Responsive hides some columns at this width, but not the bulk selection.
    await expect(table.locator('thead th.dtr-hidden').first()).toBeAttached();
    await expect(page.locator('#delete-all')).toBeVisible();

    await toggleChildRow(page, tableId);
    await expect(table.locator('tr.child')).toHaveCount(1);

    const checkbox = table.locator(':scope > tbody > tr:not(.child)').first().locator('.delete-multiple');
    await expect(checkbox).toBeVisible();
    await checkbox.check();

    await toggleChildRow(page, tableId);
    await expect(table.locator('tr.child')).toHaveCount(0);

    await expect(table.locator('.delete-multiple:checked')).toHaveCount(1);
    await expect(page.locator('#delete-selected')).toBeVisible();
  });
}
