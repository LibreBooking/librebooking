import type { BrowserContext } from '@playwright/test';

export async function getCookie(context: BrowserContext, name: string) {
  return (await context.cookies()).find((cookie) => cookie.name === name);
}

// The path the application sets its cookies on, the base URL without the trailing slash.
export const cookiePath = (baseURL: string) => new URL(baseURL).pathname.replace(/\/$/, '');
