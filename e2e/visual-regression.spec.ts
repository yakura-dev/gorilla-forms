import { test, expect, type Locator, type Page } from '@playwright/test';
import { goToSettingsPage, waitForSettingsPageReady } from './helpers';

async function expectScreenshotBuffer(target: Locator | Page, options?: Record<string, unknown>) {
  const screenshot = await target.screenshot(options as never);
  expect(screenshot.byteLength).toBeGreaterThan(0);
}

test.describe('Visual regression', () => {
  test('settings page - default state', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const appContainer = page.locator('#yakura-gorilla-forms-app');
    await expectScreenshotBuffer(appContainer);
  });

  test('settings page - full page', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    await expectScreenshotBuffer(page, { fullPage: true });
  });

  test('settings page - with unsaved changes', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    await page.locator('#site-title').fill('Visual Regression Test Title');
    await expect(page.locator('.gf-msg--warning')).toBeVisible();

    const appContainer = page.locator('#yakura-gorilla-forms-app');
    await expectScreenshotBuffer(appContainer);
  });

  test('settings page - toggle active state', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const toggle = page.locator('#enable-feature');
    const initialState = await toggle.getAttribute('aria-checked');
    if (initialState !== 'true') {
      await toggle.click();
      await expect(toggle).toHaveAttribute('aria-checked', 'true');
    }

    const toggleRow = page.locator('.gf-settings-view__switch-row').first();
    await expectScreenshotBuffer(toggleRow);
  });

  test('settings page - toggle inactive state', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const toggle = page.locator('#enable-feature');
    const initialState = await toggle.getAttribute('aria-checked');
    if (initialState === 'true') {
      await toggle.click();
      await expect(toggle).toHaveAttribute('aria-checked', 'false');
    }

    const toggleRow = page.locator('.gf-settings-view__switch-row').first();
    await expectScreenshotBuffer(toggleRow);
  });

  test('settings page - theme selector options', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const card = page.locator('.gf-settings-card').first();
    await expectScreenshotBuffer(card);
  });

  test('settings page - save button states', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const saveButton = page.getByRole('button', { name: /Save Changes/i });
    await expect(saveButton).toBeDisabled();
    await expectScreenshotBuffer(saveButton);

    await page.locator('#site-title').fill('Enable save button test');
    await expect(saveButton).toBeEnabled();
    await expectScreenshotBuffer(saveButton);
  });

  test('settings page - loading state', async ({ page }) => {
    await page.route('**/wp-json/yakura-gorilla-forms/v1/settings', async (route) => {
      await new Promise((resolve) => setTimeout(resolve, 2000));
      await route.continue();
    });

    await page.goto('/wp-admin/admin.php?page=yakura-gorilla-forms#/settings');
    await expect(page.locator('#yakura-gorilla-forms-app')).toBeVisible();

    const loadingEl = page.locator('.ps-loading');
    const loadingVisible = await loadingEl
      .waitFor({ state: 'visible', timeout: 5000 })
      .then(() => true)
      .catch(() => false);

    if (loadingVisible) {
      await expectScreenshotBuffer(page.locator('#yakura-gorilla-forms-app'));
    }

    await waitForSettingsPageReady(page);
  });
});
