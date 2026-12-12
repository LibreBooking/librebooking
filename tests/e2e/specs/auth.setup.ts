import { test as setup, type Page } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import path from 'node:path';
import { authFile, logIn } from '../support/auth';

async function logInAndSave(page: Page, username: string, password: string, file: string) {
  mkdirSync(path.dirname(file), { recursive: true });

  await logIn(page, username, password);
  await page.context().storageState({ path: file });
}

setup('log in as admin', async ({ page }) => {
  await logInAndSave(page, 'admin', 'password', authFile('admin.json'));
});
