import { expect, type Page } from '@playwright/test';
import path from 'node:path';

// Resolved from this file: the VS Code extension starts Playwright in the repo root.
export const authFile = (name: string) => path.join(__dirname, '..', '.auth', name);

export async function logIn(page: Page, username = 'admin', password = 'password') {
  await page.goto('index.php');
  await page.locator('#email').fill(username);
  await page.locator('#password').fill(password);
  await page.locator('#login button[type="submit"]').click();
  await expect(page.locator('#page-dashboard')).toBeVisible();
}
