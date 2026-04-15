import { test, expect } from '@playwright/test';
import { apiRequest } from './helpers';

/**
 * Conditional Logic E2E Tests
 *
 * Verifies that conditional logic show/hide rules work both on the
 * frontend (Svelte renderer) and on the server (submission processing).
 */
test.describe('Conditional Logic', () => {
  let formId: number;

  const TRIGGER_FIELD_ID = 'trigger_select';
  const TARGET_FIELD_ID = 'target_text';

  test.beforeAll(async ({ request }) => {
    // Create a form with:
    //   - A select field (trigger) with options "show" and "hide"
    //   - A text field (target) with conditional logic: show when trigger = "show"
    const { status, data } = await apiRequest(request, 'POST', 'forms', {
      title: 'Conditional Logic E2E',
      status: 'published',
      schema: {
        version: 1,
        title: 'Conditional Logic E2E',
        fields: [
          {
            id: TRIGGER_FIELD_ID,
            type: 'select',
            label: 'Trigger',
            required: false,
            options: [
              { label: 'Show Target', value: 'show' },
              { label: 'Hide Target', value: 'hide' },
            ],
          },
          {
            id: TARGET_FIELD_ID,
            type: 'text',
            label: 'Target Field',
            required: false,
            conditionalLogic: {
              type: 'all',
              rules: [
                {
                  field: TRIGGER_FIELD_ID,
                  operator: 'is',
                  value: 'show',
                },
              ],
              actions: [{ type: 'show', target: TARGET_FIELD_ID }],
            },
          },
        ],
        notifications: [],
        confirmations: [
          {
            id: 'c1',
            name: 'Default',
            type: 'message',
            message: 'Submission received!',
            isDefault: true,
          },
        ],
        conditionalLogic: [],
        pages: [],
      },
    });

    expect(status).toBe(201);
    formId = (data as Record<string, unknown>).id as number;
    expect(formId).toBeGreaterThan(0);
  });

  test('target field is hidden when trigger has no value selected', async ({
    page,
  }) => {
    await page.goto(
      `/wp-admin/admin-ajax.php?action=gorilla_forms_preview&id=${formId}`,
    );
    await page.waitForLoadState('networkidle');

    // The form mount point should be visible
    const formEl = page.locator('[data-gf-form]');
    await expect(formEl).toBeVisible({ timeout: 10_000 });

    // Trigger select should be visible
    const trigger = page.locator(`#gf-${TRIGGER_FIELD_ID}`);
    await expect(trigger).toBeVisible();

    // Target field should NOT be rendered (conditional logic hides it when
    // trigger is empty, since "is empty" !== "show")
    const target = page.locator(`#gf-field-${TARGET_FIELD_ID}`);
    await expect(target).not.toBeVisible();
  });

  test('target field appears when trigger is set to "show"', async ({
    page,
  }) => {
    await page.goto(
      `/wp-admin/admin-ajax.php?action=gorilla_forms_preview&id=${formId}`,
    );
    await page.waitForLoadState('networkidle');

    const formEl = page.locator('[data-gf-form]');
    await expect(formEl).toBeVisible({ timeout: 10_000 });

    // Select the "show" option
    await page.locator(`#gf-${TRIGGER_FIELD_ID}`).selectOption('show');

    // Target field should now be visible
    const target = page.locator(`#gf-field-${TARGET_FIELD_ID}`);
    await expect(target).toBeVisible();
  });

  test('target field hides again when trigger changes to "hide"', async ({
    page,
  }) => {
    await page.goto(
      `/wp-admin/admin-ajax.php?action=gorilla_forms_preview&id=${formId}`,
    );
    await page.waitForLoadState('networkidle');

    const formEl = page.locator('[data-gf-form]');
    await expect(formEl).toBeVisible({ timeout: 10_000 });

    // First show it
    await page.locator(`#gf-${TRIGGER_FIELD_ID}`).selectOption('show');
    const target = page.locator(`#gf-field-${TARGET_FIELD_ID}`);
    await expect(target).toBeVisible();

    // Then hide it
    await page.locator(`#gf-${TRIGGER_FIELD_ID}`).selectOption('hide');
    await expect(target).not.toBeVisible();
  });

  test('submission with target hidden does NOT include target value', async ({
    request,
  }) => {
    // Submit with trigger = "hide" -- target field should be excluded server-side
    const resp = await request.post(
      `/wp-json/yakura-gorilla-forms/v1/forms/${formId}/submissions`,
      {
        data: {
          values: {
            [TRIGGER_FIELD_ID]: 'hide',
            [TARGET_FIELD_ID]: 'should-be-ignored',
          },
          _ff_hp: '',
          _ff_t: Date.now() - 5000,
        },
      },
    );
    expect(resp.ok()).toBeTruthy();
    const result = (await resp.json()) as Record<string, unknown>;
    expect(result.success).toBe(true);
    const entryId = result.entry_id as number;

    // Fetch the entry via admin API and verify target value is absent
    const { status, data } = await apiRequest(
      request,
      'GET',
      `forms/${formId}/entries/${entryId}`,
    );
    expect(status).toBe(200);
    const entry = data as Record<string, unknown>;
    const fields = entry.fields as Record<string, unknown>;

    // The server should not have saved the target field since it was hidden.
    // The column may exist as null or be absent entirely depending on schema.
    const targetValue = fields[TARGET_FIELD_ID];
    expect(
      targetValue === undefined || targetValue === null || targetValue === '',
    ).toBe(true);
    // The trigger field should be saved
    expect(fields[TRIGGER_FIELD_ID]).toBe('hide');
  });

  test('submission with target visible includes target value', async ({
    request,
  }) => {
    // Submit with trigger = "show" -- target field should be included
    const resp = await request.post(
      `/wp-json/yakura-gorilla-forms/v1/forms/${formId}/submissions`,
      {
        data: {
          values: {
            [TRIGGER_FIELD_ID]: 'show',
            [TARGET_FIELD_ID]: 'visible-value',
          },
          _ff_hp: '',
          _ff_t: Date.now() - 5000,
        },
      },
    );
    expect(resp.ok()).toBeTruthy();
    const result = (await resp.json()) as Record<string, unknown>;
    expect(result.success).toBe(true);
    const entryId = result.entry_id as number;

    // Fetch the entry and verify target value IS present
    const { status, data } = await apiRequest(
      request,
      'GET',
      `forms/${formId}/entries/${entryId}`,
    );
    expect(status).toBe(200);
    const entry = data as Record<string, unknown>;
    const fields = entry.fields as Record<string, unknown>;

    expect(fields[TARGET_FIELD_ID]).toBe('visible-value');
    expect(fields[TRIGGER_FIELD_ID]).toBe('show');
  });

  test('conditional logic toggles correctly in the browser and form submits', async ({
    page,
  }) => {
    await page.goto(
      `/wp-admin/admin-ajax.php?action=gorilla_forms_preview&id=${formId}`,
    );
    await page.waitForLoadState('networkidle');

    const formEl = page.locator('[data-gf-form]');
    await expect(formEl).toBeVisible({ timeout: 10_000 });

    // Target should be hidden initially
    const target = page.locator(`#gf-field-${TARGET_FIELD_ID}`);
    await expect(target).not.toBeVisible();

    // Select "show" to reveal the target
    await page.locator(`#gf-${TRIGGER_FIELD_ID}`).selectOption('show');
    await expect(target).toBeVisible();

    // Fill in the target field
    await page.locator(`#gf-${TARGET_FIELD_ID}`).fill('Browser test value');

    // Wait at least 2 seconds after page load to pass the spam speed check.
    // The form records its load timestamp and the server rejects submissions
    // that arrive in under 2 seconds.
    await page.waitForTimeout(2500);

    // Submit the form
    const submitBtn = page.locator('button[type="submit"], input[type="submit"]');
    await submitBtn.click();

    // Wait for confirmation message or validation summary
    const confirmation = page.locator('.gf-confirmation');
    await expect(confirmation).toBeVisible({ timeout: 10_000 });
    await expect(confirmation).toContainText('Submission received');
  });
});
