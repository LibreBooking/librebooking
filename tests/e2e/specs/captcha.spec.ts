import { test, expect } from '@playwright/test';

// The registration form has a captcha by default (registration.captcha.enabled).
test.use({ storageState: { cookies: [], origins: [] } });

test.describe('ALTCHA captcha', () => {
  test('is solved in the browser and lets a visitor register', async ({ page }) => {
    const login = `captcha${Date.now()}`;
    await page.goto('register.php');

    await expect(page.locator('altcha-widget input[name="captcha"]')).toHaveValue(/.{20,}/, { timeout: 30_000 });

    await page.locator('input[name="login"]').fill(login);
    await page.locator('input[name="email"]').fill(`${login}@example.com`);
    await page.locator('input[name="password"]').fill('Captcha-Test-2026');
    await page.locator('input[name="passwordConfirm"]').fill('Captcha-Test-2026');
    await page.locator('input[name="fname"]').fill('Captcha');
    await page.locator('input[name="lname"]').fill('Test');
    await page.locator('#btnUpdate').click();

    await expect(page).not.toHaveURL(/register\.php/);
  });
});
