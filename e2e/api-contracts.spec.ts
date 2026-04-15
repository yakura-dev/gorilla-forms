import { test, expect } from '@playwright/test';
import { apiRequest } from './helpers';

// ─── Helpers ──────────────────────────────────────────────────────────────────

/** Assert that `obj` has exactly the listed keys (no extra, no missing). */
function expectExactKeys(obj: Record<string, unknown>, keys: string[]) {
  const actual = Object.keys(obj).sort();
  const expected = [...keys].sort();
  expect(actual).toEqual(expected);
}

/** Assert that `value` is of the expected JS type string. */
function expectType(value: unknown, type: string, label: string) {
  if (type === 'array') {
    expect(Array.isArray(value), `${label} should be an array`).toBe(true);
  } else {
    expect(typeof value, `${label} should be ${type}`).toBe(type);
  }
}

// ─── Shared state for cleanup ─────────────────────────────────────────────────

const createdFormIds: number[] = [];

/** Create a minimal test form and return its id. */
async function createTestForm(
  request: Parameters<typeof apiRequest>[0],
  overrides: Record<string, unknown> = {},
): Promise<Record<string, unknown>> {
  const payload: Record<string, unknown> = {
    title: `Contract Test Form ${Date.now()}`,
    status: 'published',
    schema: {
      fields: [
        {
          id: 'field_name',
          type: 'text',
          label: 'Your Name',
          required: true,
        },
        {
          id: 'field_email',
          type: 'email',
          label: 'Email',
          required: true,
        },
      ],
    },
    settings: {
      confirmation: {
        type: 'message',
        message: 'Thank you for your submission!',
      },
    },
    ...overrides,
  };

  const { status, data } = await apiRequest(request, 'POST', '/forms', payload);
  expect(status).toBe(201);

  const form = data as Record<string, unknown>;
  createdFormIds.push(form.id as number);
  return form;
}

// ─── Cleanup ──────────────────────────────────────────────────────────────────

test.afterAll(async ({ request }) => {
  for (const id of createdFormIds) {
    try {
      await apiRequest(request, 'DELETE', `/forms/${id}`);
    } catch {
      // best-effort cleanup
    }
  }
});

// ─── 1. GET /forms — list forms ──────────────────────────────────────────────

test.describe('GET /forms', () => {
  test('returns paginated list with correct shape', async ({ request }) => {
    // Ensure at least one form exists
    await createTestForm(request);

    const { status, data } = await apiRequest(request, 'GET', '/forms');

    expect(status).toBe(200);

    const body = data as Record<string, unknown>;
    expectExactKeys(body, ['items', 'total', 'total_pages', 'page', 'per_page']);

    // Type checks
    expectType(body.items, 'array', 'items');
    expectType(body.total, 'number', 'total');
    expectType(body.total_pages, 'number', 'total_pages');
    expectType(body.page, 'number', 'page');
    expectType(body.per_page, 'number', 'per_page');

    // Pagination values are sensible
    expect(body.total).toBeGreaterThanOrEqual(1);
    expect(body.page).toBeGreaterThanOrEqual(1);
    expect(body.per_page).toBeGreaterThanOrEqual(1);

    // Each item is a form object with the full form shape
    const items = body.items as Record<string, unknown>[];
    for (const item of items) {
      expectType(item.id, 'number', 'form.id');
      expectType(item.title, 'string', 'form.title');
      expectType(item.slug, 'string', 'form.slug');
      expectType(item.status, 'string', 'form.status');
    }
  });
});

// ─── 2. GET /forms/:id — single form ────────────────────────────────────────

test.describe('GET /forms/:id', () => {
  test('returns form with exact expected shape', async ({ request }) => {
    const created = await createTestForm(request);
    const { status, data } = await apiRequest(request, 'GET', `/forms/${created.id}`);

    expect(status).toBe(200);

    const form = data as Record<string, unknown>;
    const expectedKeys = [
      'id',
      'title',
      'slug',
      'schema',
      'settings',
      'status',
      'version',
      'entry_count',
      'created_by',
      'created_at',
      'updated_at',
    ];
    expectExactKeys(form, expectedKeys);

    // Type assertions
    expectType(form.id, 'number', 'id');
    expectType(form.title, 'string', 'title');
    expectType(form.slug, 'string', 'slug');
    expectType(form.schema, 'object', 'schema');
    expectType(form.settings, 'object', 'settings');
    expectType(form.status, 'string', 'status');
    expectType(form.version, 'number', 'version');
    expectType(form.entry_count, 'number', 'entry_count');
    expectType(form.created_by, 'number', 'created_by');
    expectType(form.created_at, 'string', 'created_at');
    expectType(form.updated_at, 'string', 'updated_at');
  });
});

// ─── 3. POST /forms — create form ───────────────────────────────────────────

test.describe('POST /forms', () => {
  test('created form matches input and has generated fields', async ({ request }) => {
    const title = `Creation Test ${Date.now()}`;
    const form = await createTestForm(request, { title });

    // Verify returned form has expected fields
    expectType(form.id, 'number', 'id');
    expect(form.title).toBe(title);
    expectType(form.slug, 'string', 'slug');
    expectType(form.schema, 'object', 'schema');
    expectType(form.settings, 'object', 'settings');
    expectType(form.status, 'string', 'status');
    expect(form.status).toBe('published');

    // Generated fields should be present
    expectType(form.version, 'number', 'version');
    expectType(form.created_by, 'number', 'created_by');
    expectType(form.created_at, 'string', 'created_at');
    expectType(form.updated_at, 'string', 'updated_at');
    expectType(form.entry_count, 'number', 'entry_count');
    expect(form.entry_count).toBe(0);
  });
});

// ─── 4. GET /settings — all settings keys ────────────────────────────────────

test.describe('GET /settings', () => {
  test('returns all expected settings keys', async ({ request }) => {
    const { status, data } = await apiRequest(request, 'GET', '/settings');

    expect(status).toBe(200);

    const settings = data as Record<string, unknown>;

    // Verify the core settings keys are present
    const expectedKeys = [
      'site_title',
      'enable_feature',
      'theme',
      'spam_provider',
      'turnstile_site_key',
      'turnstile_secret_key',
      'recaptcha_site_key',
      'recaptcha_secret_key',
      'recaptcha_threshold',
      'smtp_provider',
      'smtp_sendgrid_api_key',
      'smtp_mailgun_username',
      'smtp_mailgun_password',
      'smtp_postmark_token',
      'smtp_ses_host',
      'smtp_ses_username',
      'smtp_ses_password',
      'smtp_custom_host',
      'smtp_custom_port',
      'smtp_custom_username',
      'smtp_custom_password',
      'smtp_custom_encryption',
    ];

    for (const key of expectedKeys) {
      expect(settings, `settings should have key "${key}"`).toHaveProperty(key);
    }

    // Type checks on core settings
    expectType(settings.site_title, 'string', 'site_title');
    expectType(settings.enable_feature, 'boolean', 'enable_feature');
    expectType(settings.theme, 'string', 'theme');
    expectType(settings.spam_provider, 'string', 'spam_provider');
    expectType(settings.smtp_provider, 'string', 'smtp_provider');
  });
});

// ─── 5. POST /forms/:id/submissions — success ───────────────────────────────

test.describe('POST /forms/:id/submissions', () => {
  test('success response has correct shape', async ({ request }) => {
    const form = await createTestForm(request);

    const { status, data } = await apiRequest(
      request,
      'POST',
      `/forms/${form.id}/submissions`,
      {
        values: {
          field_name: 'Jane Doe',
          field_email: 'jane@example.com',
        },
      },
    );

    expect(status).toBe(200);

    const body = data as Record<string, unknown>;
    expectExactKeys(body, ['success', 'entry_id', 'confirmation']);

    expectType(body.success, 'boolean', 'success');
    expect(body.success).toBe(true);
    expectType(body.entry_id, 'number', 'entry_id');

    // Confirmation sub-object
    const confirmation = body.confirmation as Record<string, unknown>;
    expectType(confirmation, 'object', 'confirmation');
    expectType(confirmation.type, 'string', 'confirmation.type');
    expectType(confirmation.message, 'string', 'confirmation.message');
  });
});

// ─── 6. POST /forms/:id/submissions — validation errors ─────────────────────

test.describe('POST /forms/:id/submissions with validation errors', () => {
  test('returns structured validation error response', async ({ request }) => {
    const form = await createTestForm(request);

    // Submit with missing required fields (empty values object)
    const { status, data } = await apiRequest(
      request,
      'POST',
      `/forms/${form.id}/submissions`,
      {
        values: {},
      },
    );

    // Expect a 400 validation error
    expect(status).toBe(400);

    const body = data as Record<string, unknown>;

    // Must have error structure
    expectExactKeys(body, ['code', 'message', 'validation_errors']);
    expectType(body.code, 'string', 'code');
    expectType(body.message, 'string', 'message');
    expect(body.code).toBe('validation_failed');

    const errors = body.validation_errors as Record<string, unknown>;
    expectType(errors, 'object', 'validation_errors');

    // At least one validation error should be present (for required fields)
    expect(Object.keys(errors).length).toBeGreaterThan(0);

    // Each validation error value should be a string message
    for (const [fieldId, msg] of Object.entries(errors)) {
      expectType(fieldId, 'string', 'validation_errors key');
      expectType(msg, 'string', `validation_errors.${fieldId}`);
    }
  });
});

// ─── 7. GET /forms/:form_id/entries — paginated entries ──────────────────────

test.describe('GET /forms/:form_id/entries', () => {
  test('returns paginated list with correct entry shape', async ({ request }) => {
    const form = await createTestForm(request);

    // Create an entry so the list is non-empty
    const submission = await apiRequest(
      request,
      'POST',
      `/forms/${form.id}/submissions`,
      {
        values: {
          field_name: 'Entry Author',
          field_email: 'entry@example.com',
        },
      },
    );
    expect(submission.status).toBe(200);

    const { status, data } = await apiRequest(
      request,
      'GET',
      `/forms/${form.id}/entries`,
    );

    expect(status).toBe(200);

    const body = data as Record<string, unknown>;

    // Pagination envelope
    expectExactKeys(body, ['items', 'total', 'total_pages', 'page', 'per_page']);

    expectType(body.items, 'array', 'items');
    expectType(body.total, 'number', 'total');
    expectType(body.total_pages, 'number', 'total_pages');
    expectType(body.page, 'number', 'page');
    expectType(body.per_page, 'number', 'per_page');

    expect(body.total).toBeGreaterThanOrEqual(1);

    // Entry shape
    const entries = body.items as Record<string, unknown>[];
    expect(entries.length).toBeGreaterThanOrEqual(1);

    for (const entry of entries) {
      expectType(entry.id, 'number', 'entry.id');
      expectType(entry.form_id, 'number', 'entry.form_id');
      expect(entry.form_id).toBe(form.id);
      expectType(entry.status, 'string', 'entry.status');
      expectType(entry.is_read, 'boolean', 'entry.is_read');
      expectType(entry.is_starred, 'boolean', 'entry.is_starred');
      expectType(entry.created_at, 'string', 'entry.created_at');
      expectType(entry.updated_at, 'string', 'entry.updated_at');
      expect(entry).toHaveProperty('fields');
      expectType(entry.fields, 'object', 'entry.fields');
    }
  });
});

// ─── 8. GET /fields — field type definitions ─────────────────────────────────

test.describe('GET /fields', () => {
  test('returns types, categories, and grouped structure', async ({ request }) => {
    const { status, data } = await apiRequest(request, 'GET', '/fields');

    expect(status).toBe(200);

    const body = data as Record<string, unknown>;
    expectExactKeys(body, ['types', 'categories', 'grouped']);

    // types is an object keyed by field type name
    expectType(body.types, 'object', 'types');
    const types = body.types as Record<string, Record<string, unknown>>;
    expect(Object.keys(types).length).toBeGreaterThan(0);

    // Each type should have type, label, category, icon, defaults
    for (const [key, t] of Object.entries(types)) {
      expectType(t, 'object', `types.${key}`);
      expectType(t.type, 'string', `types.${key}.type`);
      expectType(t.label, 'string', `types.${key}.label`);
      expectType(t.category, 'string', `types.${key}.category`);
      expectType(t.icon, 'string', `types.${key}.icon`);
      expectType(t.defaults, 'object', `types.${key}.defaults`);
    }

    // categories is an object keyed by category slug with label values
    expectType(body.categories, 'object', 'categories');
    const categories = body.categories as Record<string, unknown>;
    expect(Object.keys(categories).length).toBeGreaterThan(0);
    for (const [cat, label] of Object.entries(categories)) {
      expectType(cat, 'string', 'categories key');
      expectType(label, 'string', `categories.${cat}`);
    }

    // grouped is an object keyed by category with arrays of field types
    expectType(body.grouped, 'object', 'grouped');
    const grouped = body.grouped as Record<string, unknown>;
    for (const [category, fieldList] of Object.entries(grouped)) {
      expectType(category, 'string', 'grouped key');
      expectType(fieldList, 'array', `grouped.${category}`);
    }
  });
});

// ─── 9. GET /forms/counts — status counts ────────────────────────────────────

test.describe('GET /forms/counts', () => {
  test('returns counts for all expected statuses', async ({ request }) => {
    // Ensure at least one form exists
    await createTestForm(request);

    const { status, data } = await apiRequest(request, 'GET', '/forms/counts');

    expect(status).toBe(200);

    const body = data as Record<string, unknown>;
    expectExactKeys(body, ['all', 'draft', 'published', 'archived']);

    expectType(body.all, 'number', 'all');
    expectType(body.draft, 'number', 'draft');
    expectType(body.published, 'number', 'published');
    expectType(body.archived, 'number', 'archived');

    // 'all' excludes archived, so all >= published + draft
    expect(body.all).toBeGreaterThanOrEqual(1);
    expect(body.all).toBeGreaterThanOrEqual(
      (body.draft as number) + (body.published as number),
    );
  });
});
