import { test, expect } from '@playwright/test';

// The e2e stack runs with email turned off (LB_EMAIL_ENABLED=false) and
// password reset allowed, so an administrator is told on every page that
// the reset email is never sent.
const banner = '#email-config-warning';

test.describe('email configuration warning', () => {
  test('is shown to an administrator, with a link to the configuration page', async ({ page }) => {
    await page.goto('schedule.php');

    await expect(page.locator(banner)).toBeVisible();
    await expect(page.locator(banner)).toHaveAttribute('role', 'alert');
    await expect(page.locator(banner)).toContainText('password reset is allowed');
    await expect(page.locator(`${banner} a`)).toHaveAttribute('href', /admin\/manage_configuration\.php$/);
  });

  test.describe('without an administrator session', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    test('is not shown to a visitor who is not signed in', async ({ page }) => {
      await page.goto('index.php');

      await expect(page.locator('#login')).toBeVisible();
      await expect(page.locator(banner)).toHaveCount(0);
    });

    test('is not shown to a signed-in user who is not an administrator', async ({ page }) => {
      await page.goto('index.php');
      await page.locator('#email').fill('user');
      await page.locator('#password').fill('password');
      await page.locator('#login button[type="submit"]').click();

      await expect(page.locator('#page-dashboard')).toBeVisible();
      await expect(page.locator(banner)).toHaveCount(0);
    });
  });
});
