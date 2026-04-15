import { test, expect } from '@playwright/test';

test('admin page loads with Svelte app', async ({ page }) => {
  await page.goto('/wp-admin/admin.php?page=yakura-gorilla-forms');

  // Wait for the Svelte mount point
  const app = page.locator('#yakura-gorilla-forms-app');
  await expect(app).toBeVisible();
});

test('settings page loads via hash route', async ({ page }) => {
  await page.goto('/wp-admin/admin.php?page=yakura-gorilla-forms#/settings');
  await page.waitForLoadState('networkidle');

  const app = page.locator('#yakura-gorilla-forms-app');
  await expect(app).toBeVisible();
});
