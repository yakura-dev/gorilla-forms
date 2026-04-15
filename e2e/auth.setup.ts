import { test as setup, expect } from '@playwright/test';

const AUTH_FILE = '.auth/user.json';

setup('authenticate as admin', async ({ page }) => {
  await page.goto('/wp-login.php');

  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill('password');
  await page.locator('#wp-submit').click();

  await expect(page).toHaveURL(/wp-admin/);

  await page.context().storageState({ path: AUTH_FILE });
});
