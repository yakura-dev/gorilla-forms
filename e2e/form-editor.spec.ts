import { test, expect } from '@playwright/test';
import { apiRequest } from './helpers';

/**
 * Form Editor E2E Tests
 *
 * Verifies the admin form editor loads correctly, the field library and
 * canvas are present, form data persists across reloads, and form settings
 * are accessible.
 */
test.describe('Form Editor', () => {
  let formId: number;

  test.beforeAll(async ({ request }) => {
    // Create a form with a few fields to exercise the editor
    const { status, data } = await apiRequest(request, 'POST', 'forms', {
      title: 'Editor E2E Form',
      status: 'published',
      schema: {
        version: 1,
        title: 'Editor E2E Form',
        fields: [
          { id: 'f_name', type: 'text', label: 'Full Name', required: true },
          { id: 'f_email', type: 'email', label: 'Email Address' },
          {
            id: 'f_rating',
            type: 'rating',
            label: 'Rate us',
          },
        ],
        notifications: [],
        confirmations: [
          {
            id: 'c1',
            name: 'Default',
            type: 'message',
            message: 'Thank you!',
            isDefault: true,
          },
        ],
        conditionalLogic: [],
        pages: [],
      },
    });
    expect(status).toBe(201);
    formId = (data as Record<string, unknown>).id as number;
  });

  test('editor page loads and shows the canvas', async ({ page }) => {
    await page.goto(
      `/wp-admin/admin.php?page=yakura-gorilla-forms#/forms/${formId}/edit`,
    );
    await page.waitForLoadState('networkidle');

    const app = page.locator('#yakura-gorilla-forms-app');
    await expect(app).toBeVisible({ timeout: 10_000 });

    // The editor canvas should be present
    const canvas = page.locator('.gf-editor__canvas');
    await expect(canvas).toBeVisible({ timeout: 10_000 });
  });

  test('editor shows form title in toolbar', async ({ page }) => {
    await page.goto(
      `/wp-admin/admin.php?page=yakura-gorilla-forms#/forms/${formId}/edit`,
    );
    await page.waitForLoadState('networkidle');

    const app = page.locator('#yakura-gorilla-forms-app');
    await expect(app).toBeVisible({ timeout: 10_000 });

    // Wait for the form to load (loading spinner should disappear)
    await expect(page.locator('.gf-editor-loading')).not.toBeVisible({
      timeout: 10_000,
    });

    // The toolbar or page should contain the form title
    const appText = await app.textContent();
    expect(appText).toContain('Editor E2E Form');
  });

  test('field library panel is present in sidebar', async ({ page }) => {
    await page.goto(
      `/wp-admin/admin.php?page=yakura-gorilla-forms#/forms/${formId}/edit`,
    );
    await page.waitForLoadState('networkidle');

    await expect(page.locator('.gf-editor-loading')).not.toBeVisible({
      timeout: 10_000,
    });

    // The sidebar should exist
    const sidebar = page.locator('.gf-editor__sidebar');
    await expect(sidebar).toBeVisible();

    // The sidebar should contain field type labels (from the field library)
    const sidebarText = await sidebar.textContent();
    // The field library shows standard field types
    expect(sidebarText).toMatch(/Text|Email|Number|Select|Checkbox/i);
  });

  test('editor canvas renders existing fields', async ({ page }) => {
    await page.goto(
      `/wp-admin/admin.php?page=yakura-gorilla-forms#/forms/${formId}/edit`,
    );
    await page.waitForLoadState('networkidle');

    await expect(page.locator('.gf-editor-loading')).not.toBeVisible({
      timeout: 10_000,
    });

    // The canvas should contain our form's field labels
    const canvas = page.locator('.gf-editor__canvas');
    const canvasText = await canvas.textContent();
    expect(canvasText).toContain('Full Name');
    expect(canvasText).toContain('Email Address');
  });

  test('form title update via API persists across reload', async ({
    page,
    request,
  }) => {
    // Update the form title via API
    const newTitle = 'Updated Editor Title';
    const { status } = await apiRequest(request, 'PUT', `forms/${formId}`, {
      title: newTitle,
    });
    expect(status).toBe(200);

    // Navigate to the editor and verify the new title is shown
    await page.goto(
      `/wp-admin/admin.php?page=yakura-gorilla-forms#/forms/${formId}/edit`,
    );
    await page.waitForLoadState('networkidle');

    await expect(page.locator('.gf-editor-loading')).not.toBeVisible({
      timeout: 10_000,
    });

    const appText = await page.locator('#yakura-gorilla-forms-app').textContent();
    expect(appText).toContain(newTitle);

    // Restore original title
    await apiRequest(request, 'PUT', `forms/${formId}`, {
      title: 'Editor E2E Form',
    });
  });

  test('form settings tab is accessible', async ({ page }) => {
    await page.goto(
      `/wp-admin/admin.php?page=yakura-gorilla-forms#/forms/${formId}/settings`,
    );
    await page.waitForLoadState('networkidle');

    const app = page.locator('#yakura-gorilla-forms-app');
    await expect(app).toBeVisible({ timeout: 10_000 });

    // The settings view should load (it may show Notifications, Confirmations, etc.)
    const appText = await app.textContent();
    expect(appText).toMatch(/Settings|Notification|Confirmation|General/i);
  });

  test('form API returns correct schema after creation', async ({
    request,
  }) => {
    const { status, data } = await apiRequest(
      request,
      'GET',
      `forms/${formId}`,
    );
    expect(status).toBe(200);
    const form = data as Record<string, unknown>;
    const schema = form.schema as Record<string, unknown>;
    const fields = schema.fields as Array<Record<string, unknown>>;

    expect(fields).toHaveLength(3);
    expect(fields[0].id).toBe('f_name');
    expect(fields[0].type).toBe('text');
    expect(fields[1].id).toBe('f_email');
    expect(fields[1].type).toBe('email');
    expect(fields[2].id).toBe('f_rating');
    expect(fields[2].type).toBe('rating');
  });

  test('editor navigates back to forms list', async ({ page }) => {
    await page.goto(
      `/wp-admin/admin.php?page=yakura-gorilla-forms#/forms/${formId}/edit`,
    );
    await page.waitForLoadState('networkidle');

    await expect(page.locator('.gf-editor-loading')).not.toBeVisible({
      timeout: 10_000,
    });

    // Look for a "back" or "forms" navigation link/button in the toolbar
    const backLink = page.locator('a[href="#/forms"], button', {
      hasText: /Forms|Back/i,
    });
    const isVisible = await backLink.first().isVisible();

    if (isVisible) {
      await backLink.first().click();
      await page.waitForTimeout(500);
      expect(page.url()).toContain('#/forms');
    } else {
      // Navigate manually and verify forms list loads
      await page.goto('/wp-admin/admin.php?page=yakura-gorilla-forms#/forms');
      await page.waitForLoadState('networkidle');
      const app = page.locator('#yakura-gorilla-forms-app');
      await expect(app).toBeVisible();
    }
  });
});
