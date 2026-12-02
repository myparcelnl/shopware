import {expect, type Page} from '@playwright/test';
import {ADMIN} from './shopApi';

/**
 * Logs in on the Shopware admin and waits for the dashboard.
 */
export const loginToAdmin = async (page: Page): Promise<void> => {
  await page.goto('/admin');
  await page.locator('#sw-field--username').fill(ADMIN.username);
  await page.locator('#sw-field--password').fill(ADMIN.password);
  await page.getByRole('button', {name: /log in|inloggen/i}).click();
  await expect(page.locator('.sw-admin-menu')).toBeVisible({timeout: 60_000});
};
