import { test, expect, type Page } from '@playwright/test';

test.describe('configuration page sidebar', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('admin/manage_configuration.php');
  });

  test('shows one section at a time and lists a subsection under its parent', async ({ page }) => {
    await expect(page.locator('#config-general')).toBeVisible();
    await expect(page.locator('#config-section-email')).toBeHidden();

    await page.locator('#configNav [data-bs-target="#config-section-email"]').click();
    await expect(page.locator('#config-section-email')).toBeVisible();
    await expect(page.locator('#config-general')).toBeHidden();

    const names = (await page.locator('#configNav .nav-link').allTextContents()).map((name) => name.trim());
    const parent = names.indexOf('reservation');
    expect(parent).toBeGreaterThan(-1);
    expect(names.indexOf('labels')).toBe(parent + 1);
    expect(names.indexOf('notify')).toBeGreaterThan(parent);
    expect(names.indexOf('notify')).toBeLessThan(names.indexOf('schedule'));

    // The dotted section id is a valid tab target.
    await page.locator('#configNav [data-bs-target="#config-section-reservation.notify"]').click();
    await expect(page.locator('[id="config-section-reservation.notify"]')).toBeVisible();
  });

  test('search shows matching settings from every section', async ({ page }) => {
    await page.locator('#configSearch').fill('smtp.host');

    await expect(page.locator('[data-config-key="phpmailer.smtp.host"]')).toBeVisible();
    await expect(page.locator('[data-config-key="app.title"]')).toBeHidden();

    // True and False are choices of a yes/no setting, not part of its label or description.
    await page.locator('#configSearch').fill('true');
    await expect(page.locator('[data-config-key="app.debug"]')).toBeHidden();

    await page.locator('#configSearch').fill('no-such-setting');
    await expect(page.locator('#configNoResults')).toBeVisible();

    await page.locator('#configSearch').fill('');
    await expect(page.locator('#configNoResults')).toBeHidden();
    await expect(page.locator('[data-config-key="app.title"]')).toBeVisible();
  });

  test('marks an edited setting and counts it on its section until saved', async ({ page }) => {
    const row = page.locator('[data-config-key="app.title"]');
    const original = await row.locator('input').inputValue();
    await row.locator('input').fill('Edited title');
    await row.locator('input').blur();

    await expect(row).toHaveClass(/config-changed/);
    await expect(page.locator('#configNav [data-bs-target="#config-general"] .badge')).toHaveText('1');

    // Typing the saved value back clears the mark.
    await row.locator('input').fill(original);
    await row.locator('input').blur();
    await expect(row).not.toHaveClass(/config-changed/);
    await expect(page.locator('#configNav [data-bs-target="#config-general"] .badge')).toHaveCount(0);
  });

  // Revert puts every setting back to its saved value without asking and without a request.
  test.describe('reverting unsaved changes', () => {
    const revert = (page: Page) => page.locator('#revertButton');
    const row = (page: Page, key: string) => page.locator(`[data-config-key="${key}"]`);
    const badge = (page: Page) => page.locator('#configNav [data-bs-target="#config-general"] .badge');

    test('is disabled until a setting differs from its saved value', async ({ page }) => {
      await expect(revert(page)).toBeVisible();
      await expect(revert(page)).toBeDisabled();

      const title = row(page, 'app.title').locator('input');
      const original = await title.inputValue();
      await title.fill('Edited title');
      await title.blur();
      await expect(revert(page)).toBeEnabled();

      await title.fill(original);
      await title.blur();
      await expect(revert(page)).toBeDisabled();
    });

    test('restores text, yes/no and select settings and clears the marks', async ({ page }) => {
      const title = row(page, 'app.title').locator('input');
      const debug = row(page, 'app.debug').locator('input[type="radio"]');
      const homepage = row(page, 'default.homepage').locator('select');
      const originalTitle = await title.inputValue();
      const originalDebug = await debug.evaluateAll(
        (radios) => (radios as HTMLInputElement[]).find((radio) => radio.checked)!.value
      );
      const originalHomepage = await homepage.inputValue();
      const otherDebug = originalDebug === 'true' ? 'false' : 'true';
      const otherHomepage = await homepage
        .locator(`option:not([value="${originalHomepage}"])`)
        .first()
        .getAttribute('value');

      await title.fill('Edited title');
      await page.locator(`[data-config-key="app.debug"] input[type="radio"][value="${otherDebug}"]`).check();
      await homepage.selectOption(otherHomepage!);
      await expect(badge(page)).toHaveText('3');

      // Revert must not leave the section or the search, and must not send anything.
      const posts: string[] = [];
      page.on('request', (request) => {
        if (request.method() === 'POST') {
          posts.push(request.url());
        }
      });
      await revert(page).click();

      await expect(title).toHaveValue(originalTitle);
      await expect(
        page.locator(`[data-config-key="app.debug"] input[type="radio"][value="${originalDebug}"]`)
      ).toBeChecked();
      await expect(homepage).toHaveValue(originalHomepage);
      await expect(page.locator('.config-changed')).toHaveCount(0);
      await expect(badge(page)).toHaveCount(0);
      await expect(revert(page)).toBeDisabled();
      await expect(page.locator('#config-general')).toBeVisible();
      expect(posts).toEqual([]);
    });

    test('keeps the search filter', async ({ page }) => {
      await page.locator('#configSearch').fill('title');
      const title = row(page, 'app.title').locator('input');
      await title.fill('Edited title');
      await revert(page).click();

      await expect(page.locator('#configSearch')).toHaveValue('title');
      await expect(row(page, 'app.title')).toBeVisible();
      await expect(row(page, 'app.debug')).toBeHidden();
      await expect(revert(page)).toBeDisabled();
    });

    test('lets the file selector switch without a question afterwards', async ({ page }) => {
      const other = await page.locator('#cf option:not(:checked)').first().getAttribute('value');
      expect(other).toBeTruthy();

      const title = row(page, 'app.title').locator('input');
      await title.fill('Edited title');
      await title.blur();
      await revert(page).click();

      const dialogs: string[] = [];
      page.on('dialog', (dialog) => {
        dialogs.push(dialog.type());
        void dialog.accept();
      });
      await page.locator('#cf').selectOption(other!);

      await expect(page).toHaveURL(new RegExp(`cf=${encodeURIComponent(other!)}`));
      expect(dialogs).toEqual([]);
    });
  });

  // The selector reloads the page with the other file, so unsaved edits ask first.
  test.describe('switching the config file with unsaved changes', () => {
    const title = (page: Page) => page.locator('[data-config-key="app.title"] input');

    test('stays on the loaded file when the question is dismissed', async ({ page }) => {
      const loaded = await page.locator('#cf').inputValue();
      const other = await page.locator('#cf option:not(:checked)').first().getAttribute('value');
      expect(other).toBeTruthy();

      await title(page).fill('Edited title');
      await title(page).blur();

      page.once('dialog', (dialog) => dialog.dismiss());
      await page.locator('#cf').selectOption(other!);

      // The settings on screen still belong to the loaded file, so does the selector.
      await expect(page.locator('#cf')).toHaveValue(loaded);
      await expect(title(page)).toHaveValue('Edited title');
      expect(page.url()).not.toContain(`cf=${encodeURIComponent(other!)}`);
    });

    test('loads the other file when the question is accepted', async ({ page }) => {
      const other = await page.locator('#cf option:not(:checked)').first().getAttribute('value');
      expect(other).toBeTruthy();

      await title(page).fill('Edited title');
      await title(page).blur();

      // The only prompt is the question; the browser's leave-page prompt would fail on a second dialog.
      const dialogs: string[] = [];
      page.on('dialog', (dialog) => {
        dialogs.push(dialog.type());
        void dialog.accept();
      });
      await page.locator('#cf').selectOption(other!);

      await expect(page).toHaveURL(new RegExp(`cf=${encodeURIComponent(other!)}`));
      await expect(page.locator('#cf')).toHaveValue(other!);
      expect(dialogs).toEqual(['confirm']);
    });
  });
});
