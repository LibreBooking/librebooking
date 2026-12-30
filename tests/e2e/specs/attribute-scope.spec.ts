import { test, expect, type Locator, type Page } from '@playwright/test';

// Seed data (e2e-seed.sql): user 1 is in "E2E Group", admin (2) is not. Resources
// 1 and 2 are on the default schedule, resource 4 is on "Second Schedule".
const reservationCategory = '1';
const user = 1;
const admin = 2;
// Labels end with the run's time, so a rerun or a CI retry does not meet the attributes of an earlier run.
const run = Date.now();
const label = (name: string) => `E2E ${name} ${run}`;
const exactly = (text: string) => new RegExp(`^${text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}$`);

type Case = { rule: string; choices: string[] }[];

async function openAttributes(page: Page) {
  await page.goto('admin/manage_attributes.php');
  await page.locator('#attributeCategory').selectOption(reservationCategory);
  await expect(page.locator('#attributeListTable')).toBeVisible();
}

// Adds each rule of a case: picks it in the "+ rule" menu, then its choices in the Select2.
// Every step waits for what it changes: the new rule, the loaded choices, the chosen tag.
async function fillCase(block: Locator, rules: Case) {
  for (const [index, { rule, choices }] of rules.entries()) {
    await block.locator('.addRule').selectOption({ label: rule });
    await expect(block.locator('.scopeRule')).toHaveCount(index + 1);
    const row = block.locator('.scopeRule').last();
    for (const choice of choices) {
      // The choices load from the API once the rule is there; the Select2 lists them only then.
      await expect(row.locator('option').filter({ hasText: exactly(choice) })).toBeAttached();
      await row.locator('.select2-selection').click();
      await block
        .page()
        .locator('.select2-container--open .select2-results__option')
        .filter({ hasText: exactly(choice) })
        .click();
      await expect(row.locator('option:checked').filter({ hasText: exactly(choice) })).toHaveCount(1);
    }
  }
}

async function fillCases(dialog: Locator, cases: Case[]) {
  await dialog.locator('.attributeAsk').selectOption('when');
  for (const [index, rules] of cases.entries()) {
    if (index > 0) {
      await dialog.locator('.addCase').click();
    }
    await fillCase(dialog.locator('.scopeCase').nth(index), rules);
  }
}

async function save(page: Page, dialog: Locator) {
  // The list reloads after a save.
  const reloaded = page.waitForResponse(
    (response) => response.url().includes('dr=attributes') && response.request().method() === 'GET'
  );
  await dialog.locator('button.save').click();
  await expect(dialog).toBeHidden();
  await reloaded;
}

async function addAttribute(page: Page, label: string, cases: Case[] = []) {
  await openAttributes(page);
  await page.locator('#addAttributeButton').click();
  const dialog = page.locator('#addAttributeDialog');
  await expect(dialog).toBeVisible();
  await dialog.locator('#ATTRIBUTE_LABEL').fill(label);
  if (cases.length > 0) {
    await fillCases(dialog, cases);
  }
  await save(page, dialog);
  await expect(row(page, label)).toBeVisible();
}

function row(page: Page, label: string) {
  return page.locator('#attributeListTable tbody tr').filter({ hasText: label });
}

async function openEdit(page: Page, label: string) {
  // The link's own box is the visually hidden text; its icon is what a user clicks.
  await row(page, label).locator('a.edit i.icon').click();
  const dialog = page.locator('#editAttributeDialog');
  await expect(dialog).toBeVisible();
  return dialog;
}

// Adds a resource through the admin page and returns its id.
async function addResource(page: Page, name: string) {
  await page.goto('admin/manage_resources.php');
  await page.locator('.add-resource').first().click();
  const dialog = page.locator('#add-resource-dialog');
  await expect(dialog).toBeVisible();
  await dialog.locator('#resourceName').fill(name);
  const added = page.waitForResponse(
    (response) => response.url().includes('action=add') && response.request().method() === 'POST'
  );
  await dialog.locator('button.save').click();
  await added;
  await page.goto('admin/manage_resources.php');
  const id = await resourceItem(page, name).locator('.resourceDetails').getAttribute('data-resourceId');
  expect(id).toMatch(/^\d+$/);
  return id!;
}

function resourceItem(page: Page, name: string) {
  return page.locator('.resourceItem').filter({ hasText: name });
}

async function deleteResource(page: Page, name: string) {
  await page.goto('admin/manage_resources.php');
  const item = resourceItem(page, name);
  await item.locator('.accordion-button').click();
  await item.locator('a.deleteButton i.icon').click();
  const dialog = page.locator('#deletePrompt');
  await expect(dialog).toBeVisible();
  const deleted = page.waitForResponse(
    (response) => response.url().includes('action=delete') && response.request().method() === 'POST'
  );
  await dialog.locator('button.save').click();
  await deleted;
  await expect(item).toHaveCount(0);
}

// What the booking form loads (reservation.js, LoadCustomAttributes): the
// reservation attributes collected for a new reservation by this user on this resource.
async function isAsked(page: Page, label: string, userId: number, resourceId: number) {
  const response = await page.request.get('ajax/reservation_attributes.php', {
    params: { uid: userId, rn: '', ro: 'false', 'rid[]': resourceId },
  });
  expect(response.ok()).toBe(true);
  return (await response.text()).includes(label);
}

test.describe('attribute scope editor', () => {
  test('keeps the scope when only the label changes', async ({ page }) => {
    const before = label('keep scope');
    const after = label('kept scope');
    // The sentence itself is pinned in AttributeScopeSummaryTest (PHP and JS).
    const rules = ['E2E Group', 'Conference Room 1', 'Second Schedule'];
    await addAttribute(page, before, [
      [
        { rule: 'the resource is', choices: ['Conference Room 1'] },
        { rule: 'the person booking is in group', choices: ['E2E Group'] },
      ],
      [{ rule: 'the schedule is', choices: ['Second Schedule'] }],
    ]);
    for (const rule of rules) {
      await expect(row(page, before)).toContainText(rule);
    }

    const dialog = await openEdit(page, before);
    await dialog.locator('#editAttributeLabel').fill(after);
    await save(page, dialog);

    for (const rule of rules) {
      await expect(row(page, after)).toContainText(rule);
    }
    // The group member on the resource, and anyone on the second schedule.
    expect(await isAsked(page, after, user, 1)).toBe(true);
    expect(await isAsked(page, after, admin, 4)).toBe(true);
    // Not a member, or another resource of the default schedule.
    expect(await isAsked(page, after, admin, 1)).toBe(false);
    expect(await isAsked(page, after, user, 2)).toBe(false);
  });

  test('sets view and edit level', async ({ page }) => {
    await addAttribute(page, label('levels'));

    const dialog = await openEdit(page, label('levels'));
    const view = dialog.locator('.attributeViewLevel');
    const edit = dialog.locator('.attributeEditLevel');
    await expect(view).toHaveValue('everyone');
    await expect(edit).toHaveValue('owner');

    // A stricter view level raises the edit level.
    await view.selectOption('admin');
    await expect(edit).toHaveValue('admin');
    await expect(dialog.locator('.attributeScopeSummary')).toContainText('administrators only');
    await save(page, dialog);

    await expect(row(page, label('levels'))).toContainText('administrators only');
    const reopened = await openEdit(page, label('levels'));
    await expect(reopened.locator('.attributeViewLevel')).toHaveValue('admin');
    await expect(reopened.locator('.attributeEditLevel')).toHaveValue('admin');
  });

  test('switching to always clears the rules', async ({ page }) => {
    await addAttribute(page, label('back to always'), [[{ rule: 'the resource is', choices: ['Conference Room 1'] }]]);
    expect(await isAsked(page, label('back to always'), user, 2)).toBe(false);

    const dialog = await openEdit(page, label('back to always'));
    await dialog.locator('.attributeAsk').selectOption('always');
    await save(page, dialog);

    await expect(row(page, label('back to always'))).toContainText('Always collected.');
    await expect(row(page, label('back to always'))).not.toContainText('Conference Room 1');
    expect(await isAsked(page, label('back to always'), user, 2)).toBe(true);

    const reopened = await openEdit(page, label('back to always'));
    await expect(reopened.locator('.attributeAsk')).toHaveValue('always');
    await expect(reopened.locator('.scopeRule')).toHaveCount(0);
  });

  test('keeps the limit to a deleted resource as its id', async ({ page }) => {
    const name = label('doomed room');
    const attribute = label('deleted resource');
    const id = await addResource(page, name);
    await addAttribute(page, attribute, [[{ rule: 'the resource is', choices: [name] }]]);
    await expect(row(page, attribute)).toContainText(name);

    await deleteResource(page, name);

    // The name is gone; the limit stays and shows the id.
    await openAttributes(page);
    await expect(row(page, attribute)).toContainText(`#${id}`);
    const dialog = await openEdit(page, attribute);
    const tag = dialog.locator('.scopeRule .select2-selection__choice');
    await expect(tag).toHaveCount(1);
    await expect(tag).toContainText(`#${id}`);

    // Saved unchanged, the limit still points at the deleted resource.
    await save(page, dialog);
    await expect(row(page, attribute)).toContainText(`#${id}`);
    const reopened = await openEdit(page, attribute);
    await expect(reopened.locator('.scopeRule .select2-selection__choice')).toContainText(`#${id}`);
  });
});
