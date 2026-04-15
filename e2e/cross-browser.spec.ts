import { test, expect } from '@playwright/test';
import { apiRequest, goToSettingsPage, waitForSettingsPageReady } from './helpers';

test.describe('Cross-browser smoke tests', () => {
  test('admin settings page loads and renders', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    await expect(page.locator('#site-title')).toBeVisible();
    await expect(page.locator('#enable-feature')).toBeVisible();
    await expect(page.locator('#theme-select')).toBeVisible();
    await expect(page.getByRole('button', { name: /Save Changes/i })).toBeVisible();
  });

  test('REST API returns settings', async ({ request }) => {
    const { status, data } = await apiRequest(request, 'GET', 'settings');
    expect(status).toBe(200);

    const body = data as Record<string, unknown>;
    expect(body).toHaveProperty('site_title');
    expect(body).toHaveProperty('enable_feature');
    expect(body).toHaveProperty('theme');
  });

  test('settings form interaction works', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const siteTitle = page.locator('#site-title');
    await siteTitle.fill('Cross-browser test');
    await expect(siteTitle).toHaveValue('Cross-browser test');

    const toggle = page.locator('#enable-feature');
    const initialState = await toggle.getAttribute('aria-checked');
    const expectedState = initialState === 'true' ? 'false' : 'true';
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-checked', expectedState);

    const themeSelect = page.locator('#theme-select');
    await themeSelect.selectOption('dark');
    await expect(themeSelect).toHaveValue('dark');

    const saveButton = page.getByRole('button', { name: /Save Changes/i });
    await expect(saveButton).toBeEnabled();
    await expect(page.locator('.gf-msg--warning')).toBeVisible();
  });

  test('page navigation preserves admin layout', async ({ page }) => {
    await page.goto('/wp-admin/');
    await page.waitForLoadState('domcontentloaded');

    await expect(page.locator('#wpadminbar')).toBeVisible();
    await expect(page.locator('#adminmenumain')).toHaveCount(1);

    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    await expect(page.locator('#wpadminbar')).toBeVisible();
    await expect(page.locator('#adminmenumain')).toHaveCount(1);
    await expect(page).toHaveURL(/page=yakura-gorilla-forms/);
  });

  test('settings save round-trip works', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const uniqueTitle = `E2E Test ${Date.now()}`;
    const siteTitle = page.locator('#site-title');
    await siteTitle.fill(uniqueTitle);

    const saveButton = page.getByRole('button', { name: /Save Changes/i });
    await expect(saveButton).toBeEnabled();
    await saveButton.click();
    await expect(saveButton).not.toHaveText(/Saving/);
    await expect(page.locator('.gf-notice--success')).toBeVisible();

    await page.reload();
    await waitForSettingsPageReady(page);
    await expect(page.locator('#site-title')).toHaveValue(uniqueTitle);
  });
});
