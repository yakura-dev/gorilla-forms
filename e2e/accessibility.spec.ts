import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { goToSettingsPage, waitForSettingsPageReady } from './helpers';

test.describe('Accessibility - WCAG 2.1 AA compliance', () => {
  test('admin settings page passes axe audit', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const results = await new AxeBuilder({ page })
      .include('#yakura-gorilla-forms-app')
      .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
      .analyze();

    expect(results.violations).toEqual([]);
  });

  test('admin settings page has no critical violations (full page)', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const results = await new AxeBuilder({ page })
      .withTags(['wcag2a', 'wcag2aa'])
      .exclude('#adminmenumain')
      .exclude('#wpadminbar')
      .analyze();

    const criticalViolations = results.violations.filter(
      (violation) => violation.impact === 'critical' || violation.impact === 'serious',
    );

    expect(criticalViolations).toEqual([]);
  });

  test('settings form controls have proper label associations', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const siteTitle = page.locator('#site-title');
    await expect(siteTitle).toBeVisible();
    const siteTitleLabel = page.locator('label[for="site-title"]');
    await expect(siteTitleLabel).toBeVisible();
    await expect(siteTitleLabel).toHaveText(/Site Title/i);

    const themeSelect = page.locator('#theme-select');
    await expect(themeSelect).toBeVisible();
    const themeLabel = page.locator('label[for="theme-select"]');
    await expect(themeLabel).toBeVisible();
    await expect(themeLabel).toHaveText(/Theme/i);

    const toggle = page.locator('#enable-feature');
    await expect(toggle).toBeVisible();
    await expect(toggle).toHaveRole('switch');
    await expect(toggle).toHaveAttribute('aria-label', 'Honeypot Protection');
    await expect(toggle).toHaveAttribute('aria-checked', /(true|false)/);
  });

  test('settings page has proper heading hierarchy', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const headings = page.locator(
      '#yakura-gorilla-forms-app h1, #yakura-gorilla-forms-app h2, #yakura-gorilla-forms-app h3',
    );
    const count = await headings.count();
    expect(count).toBeGreaterThan(0);

    const firstHeading = headings.first();
    const tagName = await firstHeading.evaluate((el) => el.tagName.toLowerCase());
    expect(tagName).toBe('h1');
  });

  test('interactive elements are keyboard-focusable', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const siteTitle = page.locator('#site-title');
    const enableFeature = page.locator('#enable-feature');
    const themeSelect = page.locator('#theme-select');
    const saveButton = page.getByRole('button', { name: /Save Changes/i });
    await siteTitle.fill('Keyboard focus test');

    await siteTitle.focus();
    await expect(siteTitle).toBeFocused();

    await enableFeature.focus();
    await expect(enableFeature).toBeFocused();

    await themeSelect.focus();
    await expect(themeSelect).toBeFocused();

    await saveButton.focus();
    await expect(saveButton).toBeFocused();
  });

  test('toggle switch can be activated with keyboard', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const toggle = page.locator('#enable-feature');
    const initialState = await toggle.getAttribute('aria-checked');
    const expectedState = initialState === 'true' ? 'false' : 'true';

    await toggle.focus();
    await page.keyboard.press('Enter');
    await expect(toggle).toHaveAttribute('aria-checked', expectedState);
  });

  test('status notices are announced properly', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const siteTitle = page.locator('#site-title');
    await siteTitle.fill('Accessibility Save Test');

    const unsavedMessage = page.locator('.gf-msg--warning');
    await expect(unsavedMessage).toBeVisible();
    await expect(unsavedMessage).toHaveText(/unsaved changes/i);

    const saveButton = page.getByRole('button', { name: /Save Changes/i });
    await expect(saveButton).toBeEnabled();
    await saveButton.click();

    const successNotice = page.locator('.gf-notice--success');
    await expect(successNotice).toBeVisible();
    await expect(successNotice).toHaveAttribute('role', 'status');
  });

  test('color contrast meets WCAG AA requirements', async ({ page }) => {
    await goToSettingsPage(page);
    await waitForSettingsPageReady(page);

    const results = await new AxeBuilder({ page })
      .include('#yakura-gorilla-forms-app')
      .withRules(['color-contrast'])
      .analyze();

    expect(results.violations).toEqual([]);
  });
});
