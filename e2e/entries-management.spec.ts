import { test, expect } from '@playwright/test';
import { apiRequest } from './helpers';

/**
 * Entries Management E2E Tests
 *
 * Verifies the full entries lifecycle: creation via API submissions,
 * listing in the admin UI, detail view, status changes, and CSV export.
 */
test.describe('Entries Management', () => {
  let formId: number;
  const entryIds: number[] = [];

  const ENTRIES = [
    { name: 'Alice Johnson', email: 'alice@example.com', note: 'First entry' },
    { name: 'Bob Smith', email: 'bob@example.com', note: 'Second entry' },
    { name: 'Carol White', email: 'carol@example.com', note: 'Third entry' },
  ];

  test.beforeAll(async ({ request }) => {
    // Create a form
    const { status, data } = await apiRequest(request, 'POST', 'forms', {
      title: 'Entries Management E2E',
      status: 'published',
      schema: {
        version: 1,
        title: 'Entries Management E2E',
        fields: [
          { id: 'f_name', type: 'text', label: 'Name', required: true },
          { id: 'f_email', type: 'email', label: 'Email' },
          { id: 'f_note', type: 'textarea', label: 'Note' },
        ],
        notifications: [],
        confirmations: [
          {
            id: 'c1',
            name: 'Default',
            type: 'message',
            message: 'Thanks!',
            isDefault: true,
          },
        ],
        conditionalLogic: [],
        pages: [],
      },
    });
    expect(status).toBe(201);
    formId = (data as Record<string, unknown>).id as number;

    // Submit 3 entries via the public submission endpoint
    for (const entry of ENTRIES) {
      const resp = await request.post(
        `/wp-json/yakura-gorilla-forms/v1/forms/${formId}/submissions`,
        {
          data: {
            values: {
              f_name: entry.name,
              f_email: entry.email,
              f_note: entry.note,
            },
            _ff_hp: '',
            _ff_t: Date.now() - 5000,
          },
        },
      );
      expect(resp.ok()).toBeTruthy();
      const result = (await resp.json()) as Record<string, unknown>;
      entryIds.push(result.entry_id as number);
    }

    expect(entryIds).toHaveLength(3);
  });

  test('entries API returns correct count', async ({ request }) => {
    const { status, data } = await apiRequest(
      request,
      'GET',
      `forms/${formId}/entries`,
    );
    expect(status).toBe(200);
    const result = data as Record<string, unknown>;
    expect(result.total).toBe(3);
    expect((result.items as unknown[]).length).toBe(3);
  });

  test('admin entries page displays entries table', async ({ page }) => {
    await page.goto(
      `/wp-admin/admin.php?page=yakura-gorilla-forms#/entries/${formId}`,
    );
    await page.waitForLoadState('networkidle');

    const app = page.locator('#yakura-gorilla-forms-app');
    await expect(app).toBeVisible({ timeout: 10_000 });

    // Wait for entries to load (the table should appear)
    const table = page.locator('.gf-table');
    await expect(table).toBeVisible({ timeout: 10_000 });

    // Verify at least the names of our submitted entries appear in the table
    const tableText = await table.textContent();
    expect(tableText).toContain('Alice Johnson');
    expect(tableText).toContain('Bob Smith');
    expect(tableText).toContain('Carol White');
  });

  test('admin entries page shows total count', async ({ page }) => {
    await page.goto(
      `/wp-admin/admin.php?page=yakura-gorilla-forms#/entries/${formId}`,
    );
    await page.waitForLoadState('networkidle');

    const app = page.locator('#yakura-gorilla-forms-app');
    await expect(app).toBeVisible({ timeout: 10_000 });

    // The count indicator should show "3 items"
    const countEl = page.locator('.gf-tablenav__count');
    await expect(countEl).toBeVisible({ timeout: 10_000 });
    await expect(countEl).toContainText('3');
  });

  test('entry detail view loads for a specific entry', async ({ page }) => {
    // Navigate to the detail of the first entry
    await page.goto(
      `/wp-admin/admin.php?page=yakura-gorilla-forms#/entries/${formId}/${entryIds[0]}`,
    );
    await page.waitForLoadState('networkidle');

    const app = page.locator('#yakura-gorilla-forms-app');
    await expect(app).toBeVisible({ timeout: 10_000 });

    // The detail page should show the entry heading with entry ID
    const appText = await app.textContent();
    expect(appText).toMatch(/Entry\s*#?\d+/i);

    // A "Back to Entries" link or similar navigation should be present
    expect(appText).toMatch(/Back|Entries/i);
  });

  test('clicking an entry link navigates to detail view', async ({ page }) => {
    await page.goto(
      `/wp-admin/admin.php?page=yakura-gorilla-forms#/entries/${formId}`,
    );
    await page.waitForLoadState('networkidle');

    const table = page.locator('.gf-table');
    await expect(table).toBeVisible({ timeout: 10_000 });

    // The first column of each row contains a link to the entry detail.
    // Row actions may be hidden until hover, so click the main link in the
    // first data column (the strong/a element with the primary value).
    const entryLink = page.locator('.gf-form-link').first();
    await entryLink.click();

    // URL should change to include the entry ID
    await page.waitForTimeout(500);
    expect(page.url()).toContain(`#/entries/${formId}/`);

    // Entry detail content should be visible
    const app = page.locator('#yakura-gorilla-forms-app');
    const appText = await app.textContent();
    // Should show entry detail heading
    expect(appText).toMatch(/Entry\s*#?\d+/i);
  });

  test('entry status can be changed to trash via API', async ({ request }) => {
    const targetEntryId = entryIds[2]; // Trash the third entry

    // Update entry status to trash via PUT
    const { status } = await apiRequest(
      request,
      'PUT',
      `forms/${formId}/entries/${targetEntryId}`,
      { status: 'trash' },
    );
    expect(status).toBe(200);

    // Fetch entries with trash status filter
    const { data: trashData } = await apiRequest(
      request,
      'GET',
      `forms/${formId}/entries?status=trash`,
    );
    const trashResult = trashData as Record<string, unknown>;
    const trashItems = trashResult.items as Array<Record<string, unknown>>;

    // The trashed entry should be in the trash list
    const trashedIds = trashItems.map((e) => e.id);
    expect(trashedIds).toContain(targetEntryId);

    // Active entries should not include the trashed one
    const { data: activeData } = await apiRequest(
      request,
      'GET',
      `forms/${formId}/entries?status=active`,
    );
    const activeResult = activeData as Record<string, unknown>;
    expect(activeResult.total).toBe(2);
  });

  test('trash filter in admin UI reflects trashed entries', async ({
    page,
  }) => {
    await page.goto(
      `/wp-admin/admin.php?page=yakura-gorilla-forms#/entries/${formId}`,
    );
    await page.waitForLoadState('networkidle');

    const app = page.locator('#yakura-gorilla-forms-app');
    await expect(app).toBeVisible({ timeout: 10_000 });

    // Click the "Trash" status filter
    const trashBtn = page.locator('.gf-status-link', { hasText: 'Trash' });
    await trashBtn.click();

    // Wait for the entries to reload
    await page.waitForTimeout(1000);

    // The table should show the trashed entry
    const appText = await app.textContent();
    expect(appText).toContain(ENTRIES[2].name);
  });

  test('export endpoint returns CSV with correct headers', async ({
    request,
  }) => {
    const { status, data: _nonce } = await apiRequest(
      request,
      'GET',
      'settings',
    );
    expect(status).toBe(200);

    // Hit the export endpoint directly (it streams CSV)
    const nonce = await (async () => {
      const resp = await request.get(
        '/wp-admin/admin-ajax.php?action=rest-nonce',
      );
      return (await resp.text()).trim();
    })();

    const exportResp = await request.get(
      `/wp-json/yakura-gorilla-forms/v1/forms/${formId}/entries/export`,
      {
        headers: {
          'X-WP-Nonce': nonce,
        },
      },
    );

    // Verify the response is CSV
    const contentType = exportResp.headers()['content-type'] ?? '';
    expect(contentType).toContain('text/csv');

    const disposition = exportResp.headers()['content-disposition'] ?? '';
    expect(disposition).toContain('attachment');
    expect(disposition).toContain('.csv');

    // Parse the CSV body and verify headers include our field labels
    const csvBody = await exportResp.text();
    const firstLine = csvBody.split('\n')[0];
    expect(firstLine).toContain('Entry ID');
    expect(firstLine).toContain('Name');
    expect(firstLine).toContain('Email');
    expect(firstLine).toContain('Note');

    // Verify at least one data row exists (active entries)
    const lines = csvBody.trim().split('\n');
    expect(lines.length).toBeGreaterThanOrEqual(2); // header + at least 1 entry
  });

  test('single entry API returns correct field values', async ({ request }) => {
    const { status, data } = await apiRequest(
      request,
      'GET',
      `forms/${formId}/entries/${entryIds[0]}`,
    );
    expect(status).toBe(200);
    const entry = data as Record<string, unknown>;
    const fields = entry.fields as Record<string, unknown>;

    expect(fields.f_name).toBe(ENTRIES[0].name);
    expect(fields.f_email).toBe(ENTRIES[0].email);
    expect(fields.f_note).toBe(ENTRIES[0].note);
    expect(entry.status).toBe('active');
    expect(entry.form_id).toBe(formId);
  });
});
