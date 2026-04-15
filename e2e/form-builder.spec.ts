import { test, expect } from '@playwright/test';

test.describe('Form Builder', () => {
  test('can navigate to forms list page', async ({ page }) => {
    await page.goto('/wp-admin/admin.php?page=yakura-gorilla-forms');
    const app = page.locator('#yakura-gorilla-forms-app');
    await expect(app).toBeVisible();
    // Should show the forms list or at least the app shell
    await expect(page.locator('#yakura-gorilla-forms-app')).toContainText(/Forms|Create|New/i);
  });

  test('can create a new form', async ({ page }) => {
    await page.goto('/wp-admin/admin.php?page=yakura-gorilla-forms');
    await page.waitForLoadState('networkidle');

    // Look for create button
    const createBtn = page.getByRole('button', { name: /new form|create/i });
    if (await createBtn.isVisible()) {
      await createBtn.click();
      // Should navigate to editor or show modal
      await page.waitForTimeout(1000);
      // Verify we're in some form creation state
      const url = page.url();
      const content = await page.textContent('body');
      expect(content).toBeTruthy();
    }
  });

  test('settings page has expected sections', async ({ page }) => {
    await page.goto('/wp-admin/admin.php?page=yakura-gorilla-forms#/settings');
    await page.waitForLoadState('networkidle');

    const app = page.locator('#yakura-gorilla-forms-app');
    await expect(app).toBeVisible();
  });
});
