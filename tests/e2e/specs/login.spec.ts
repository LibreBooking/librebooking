import { test, expect, type BrowserContext } from '@playwright/test';
import { logIn } from '../support/auth';
import { cookiePath, getCookie } from '../support/cookies';

test.use({ storageState: { cookies: [], origins: [] } });

// A persistent login cookie as an earlier release with "Remember Me" set it.
async function addLeftoverLoginCookie(context: BrowserContext, baseURL: string) {
  await context.addCookies([
    { name: 'persist_login', value: '1|leftover', domain: new URL(baseURL).hostname, path: cookiePath(baseURL) },
  ]);
}

test('login page shows the sign-in form', async ({ page }) => {
  await page.goto('index.php');
  await expect(page.locator('#page-login')).toBeVisible();
  await expect(page.locator('#email')).toBeVisible();
  await expect(page.locator('#password')).toBeVisible();
});

test('wrong password keeps the visitor on the login page', async ({ page }) => {
  await page.goto('index.php');
  await page.locator('#email').fill('admin');
  await page.locator('#password').fill('not-the-password');
  await page.locator('#login button[type="submit"]').click();

  await expect(page.locator('#page-login')).toBeVisible();
  await expect(page.locator('#page-dashboard')).toHaveCount(0);
});

for (const target of ['dashboard.php', 'schedule.php']) {
  test(`${target} redirects a visitor to the login page`, async ({ page }) => {
    await page.goto(target);

    await expect(page).toHaveURL(/index\.php\?redirect=/);
    await expect(page.locator('#page-login')).toBeVisible();
    expect(new URL(page.url()).searchParams.get('redirect')).toContain(target);
  });
}

test('logging in after a redirect returns to the requested page', async ({ page }) => {
  await page.goto('schedule.php');
  await page.locator('#email').fill('admin');
  await page.locator('#password').fill('password');
  await page.locator('#login button[type="submit"]').click();

  await expect(page).toHaveURL(/schedule\.php/);
  await expect(page.locator('#page-schedule')).toBeVisible();
});

test.describe('login cookies', () => {
  test('logging in sets the session cookie for the application path', async ({ page, context, baseURL }) => {
    await logIn(page);

    const session = await getCookie(context, 'PHPSESSID');
    expect(session?.path).toBe(cookiePath(baseURL!));
    expect(await getCookie(context, 'persist_login')).toBeUndefined();
  });

  test('the login page offers no remember me option', async ({ page }) => {
    await page.goto('index.php');

    await expect(page.locator('#page-login')).toBeVisible();
    await expect(page.locator('#rememberMe')).toHaveCount(0);
  });

  test('a login cookie left over from an earlier release does not sign a visitor in', async ({
    page,
    context,
    baseURL,
  }) => {
    await addLeftoverLoginCookie(context, baseURL!);

    await page.goto('dashboard.php');

    await expect(page.locator('#page-login')).toBeVisible();
  });

  test('a lost session cookie means logging in again', async ({ page, context }) => {
    await logIn(page);
    await context.clearCookies({ name: 'PHPSESSID' });

    await page.goto('dashboard.php');

    await expect(page.locator('#page-login')).toBeVisible();
  });
});

test.describe('logout', () => {
  test('the sign out link ends the session', async ({ page }) => {
    await logIn(page);

    await page.getByRole('link', { name: 'Sign Out' }).click();

    await expect(page).toHaveURL(/index\.php/);
    await expect(page.locator('#page-login')).toBeVisible();

    await page.goto('dashboard.php');
    await expect(page).toHaveURL(/index\.php\?redirect=/);
    await expect(page.locator('#page-login')).toBeVisible();
  });

  test('logging out removes a login cookie left over from an earlier release', async ({ page, context, baseURL }) => {
    await logIn(page);
    await addLeftoverLoginCookie(context, baseURL!);

    await page.goto('logout.php');

    await expect(page.locator('#page-login')).toBeVisible();
    expect(await getCookie(context, 'persist_login')).toBeUndefined();
  });

  test('logging out without being logged in shows the login page', async ({ page }) => {
    await page.goto('logout.php');

    await expect(page).toHaveURL(/index\.php/);
    await expect(page.locator('#page-login')).toBeVisible();
  });
});
