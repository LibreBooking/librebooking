import { test, expect, type BrowserContext, type Page } from '@playwright/test';

// Sign in through the form, as auth.setup.ts does, without the saved login.
test.use({ storageState: { cookies: [], origins: [] } });

const sessionCookie = async (context: BrowserContext) =>
  (await context.cookies()).find((cookie) => cookie.name === 'PHPSESSID');

const signIn = async (page: Page) => {
  await page.locator('#email').fill('admin');
  await page.locator('#password').fill('password');
  // The login captcha is on by default; its widget solves before signing in.
  await expect(page.locator('altcha-widget input[name="captcha"]')).toHaveValue(/.{20,}/, { timeout: 30_000 });
  await page.locator('#login button[type="submit"]').click();
  await expect(page.locator('#page-dashboard')).toBeVisible();
};

test.describe('session cookie', () => {
  test('is renewed on sign-in and is HttpOnly', async ({ page, context }) => {
    await page.goto('index.php');
    const before = await sessionCookie(context);
    expect(before).toBeDefined();

    await signIn(page);

    const after = await sessionCookie(context);
    expect(after).toBeDefined();
    expect(after!.value).not.toBe(before!.value);
    expect(after!.httpOnly).toBe(true);
  });

  test('does not keep the signed-in session after sign-out', async ({ page, context }) => {
    await page.goto('index.php');
    await signIn(page);
    const signedIn = await sessionCookie(context);
    expect(signedIn).toBeDefined();

    await page.goto('logout.php');
    await expect(page.locator('#login')).toBeVisible();

    const after = await sessionCookie(context);
    expect(after?.value).not.toBe(signedIn!.value);
  });
});
