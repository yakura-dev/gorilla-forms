import { test, expect } from '@playwright/test';
import { apiRequest } from './helpers';

test.describe('Form Submission E2E', () => {
  let formId: number;

  test.beforeAll(async ({ request }) => {
    const { data } = await apiRequest(request, 'POST', 'forms', {
      title: 'Submission E2E Form',
      status: 'published',
      schema: {
        version: 1,
        title: 'Submission E2E Form',
        fields: [
          { id: 'field_name', type: 'text', label: 'Your Name', required: true },
          { id: 'field_email', type: 'email', label: 'Email', required: true },
          { id: 'field_message', type: 'textarea', label: 'Message' },
        ],
        notifications: [],
        confirmations: [
          {
            id: 'c1',
            name: 'Default',
            type: 'message',
            message: 'Thank you for your submission!',
            isDefault: true,
          },
        ],
        conditionalLogic: [],
        pages: [],
      },
    });
    formId = (data as Record<string, unknown>).id as number;
  });

  test('form preview renders', async ({ page }) => {
    await page.goto(
      `/wp-admin/admin-ajax.php?action=gorilla_forms_preview&id=${formId}`,
    );
    await page.waitForLoadState('networkidle');

    // The preview page should contain the form mount point
    const formEl = page.locator('[data-gf-form]');
    await expect(formEl).toBeVisible({ timeout: 10000 });
  });

  test('entry appears in admin after submission', async ({ request }) => {
    // Submit an entry
    const submitResp = await request.post(
      `/wp-json/yakura-gorilla-forms/v1/forms/${formId}/submissions`,
      {
        data: {
          values: {
            field_name: 'Admin Check User',
            field_email: 'admin-check@test.com',
            field_message: 'Checking admin view.',
          },
          _ff_hp: '',
          _ff_t: Date.now() - 5000,
        },
      },
    );
    expect(submitResp.ok()).toBeTruthy();

    // Fetch entries via API
    const { status, data } = await apiRequest(request, 'GET', `forms/${formId}/entries`);
    expect(status).toBe(200);
    const entries = data as Record<string, unknown>;
    expect(entries.total).toBeGreaterThanOrEqual(1);
  });

  test('admin entries page loads', async ({ page }) => {
    await page.goto(
      `/wp-admin/admin.php?page=yakura-gorilla-forms#/entries/${formId}`,
    );
    await page.waitForLoadState('networkidle');
    const app = page.locator('#yakura-gorilla-forms-app');
    await expect(app).toBeVisible();
  });
});
