import { test, expect, request as playwrightRequest } from '@playwright/test';
import { apiRequest } from './helpers';

/**
 * Security Boundary E2E Tests
 *
 * Verifies authentication enforcement on admin endpoints, public endpoint
 * accessibility, rejection of submissions to unpublished forms, and
 * XSS sanitization on stored entry values.
 */
test.describe('Security Boundaries', () => {
  let publishedFormId: number;
  let draftFormId: number;
  let originalSettings: Record<string, unknown>;

  test.beforeAll(async ({ request }) => {
    const settingsResponse = await apiRequest(request, 'GET', 'settings');
    originalSettings = settingsResponse.data as Record<string, unknown>;
    await apiRequest(request, 'POST', 'settings', {
      ...originalSettings,
      enable_frontend_analytics: true,
    });

    // Create a published form for testing
    const { data: pubData } = await apiRequest(request, 'POST', 'forms', {
      title: 'Security E2E Published',
      status: 'published',
      schema: {
        version: 1,
        title: 'Security E2E Published',
        fields: [
          { id: 'f_text', type: 'text', label: 'Text Input' },
          { id: 'f_email', type: 'email', label: 'Email' },
        ],
        notifications: [],
        confirmations: [
          {
            id: 'c1',
            name: 'Default',
            type: 'message',
            message: 'Done!',
            isDefault: true,
          },
        ],
        conditionalLogic: [],
        pages: [],
      },
    });
    publishedFormId = (pubData as Record<string, unknown>).id as number;

    // Create a draft form (not published)
    const { data: draftData } = await apiRequest(request, 'POST', 'forms', {
      title: 'Security E2E Draft',
      status: 'draft',
      schema: {
        version: 1,
        title: 'Security E2E Draft',
        fields: [{ id: 'f1', type: 'text', label: 'Field' }],
        notifications: [],
        confirmations: [],
        conditionalLogic: [],
        pages: [],
      },
    });
    draftFormId = (draftData as Record<string, unknown>).id as number;
  });

  test.afterAll(async ({ request }) => {
    await apiRequest(request, 'POST', 'settings', originalSettings);
  });

  test.describe('Unauthenticated access denied on admin endpoints', () => {
    // Create a fresh context with NO auth cookies for each test in this group
    let unauthContext: Awaited<ReturnType<typeof playwrightRequest.newContext>>;

    test.beforeAll(async () => {
      unauthContext = await playwrightRequest.newContext({
        baseURL: 'http://localhost:8888',
      });
    });

    test.afterAll(async () => {
      await unauthContext.dispose();
    });

    test('GET /forms returns 401 without auth', async () => {
      const resp = await unauthContext.get('/wp-json/yakura-gorilla-forms/v1/forms');
      expect(resp.status()).toBe(401);
    });

    test('POST /settings returns 401 without auth', async () => {
      const resp = await unauthContext.post('/wp-json/yakura-gorilla-forms/v1/settings', {
        data: { theme: 'dark' },
        headers: { 'Content-Type': 'application/json' },
      });
      expect(resp.status()).toBe(401);
    });

    test('DELETE /forms/1 returns 401 without auth', async () => {
      const resp = await unauthContext.delete(
        `/wp-json/yakura-gorilla-forms/v1/forms/${publishedFormId}`,
      );
      expect(resp.status()).toBe(401);
    });

    test('GET /forms/{id}/entries returns 401 without auth', async () => {
      const resp = await unauthContext.get(
        `/wp-json/yakura-gorilla-forms/v1/forms/${publishedFormId}/entries`,
      );
      expect(resp.status()).toBe(401);
    });

    test('GET /forms/{id}/entries/export returns 401 without auth', async () => {
      const resp = await unauthContext.get(
        `/wp-json/yakura-gorilla-forms/v1/forms/${publishedFormId}/entries/export`,
      );
      expect(resp.status()).toBe(401);
    });
  });

  test.describe('Public endpoints work without auth', () => {
    let unauthContext: Awaited<ReturnType<typeof playwrightRequest.newContext>>;

    test.beforeAll(async () => {
      unauthContext = await playwrightRequest.newContext({
        baseURL: 'http://localhost:8888',
      });
    });

    test.afterAll(async () => {
      await unauthContext.dispose();
    });

    test('POST /forms/{id}/submissions is accessible without auth', async () => {
      const resp = await unauthContext.post(
        `/wp-json/yakura-gorilla-forms/v1/forms/${publishedFormId}/submissions`,
        {
          data: {
            values: { f_text: 'Public submit', f_email: 'public@test.com' },
            _ff_hp: '',
            _ff_t: Date.now() - 5000,
          },
          headers: { 'Content-Type': 'application/json' },
        },
      );
      // Should be 200 (success) or 400 (validation) but NOT 401
      expect(resp.status()).not.toBe(401);
      expect([200, 400]).toContain(resp.status());
    });

    test('POST /analytics/track is accessible without auth when analytics is enabled', async () => {
      const resp = await unauthContext.post('/wp-json/yakura-gorilla-forms/v1/analytics/track', {
        data: {
          form_id: publishedFormId,
          session_id: `session-${Date.now()}`,
          event_type: 'impression',
        },
        headers: { 'Content-Type': 'application/json' },
      });
      expect(resp.status()).toBe(200);
      const body = (await resp.json()) as Record<string, unknown>;
      expect(body.recorded).toBe(1);
    });

    test('POST /forms/{id}/coupons/validate is accessible without auth', async () => {
      const resp = await unauthContext.post(
        `/wp-json/yakura-gorilla-forms/v1/forms/${publishedFormId}/coupons/validate`,
        {
          data: { code: 'TESTCODE' },
          headers: { 'Content-Type': 'application/json' },
        },
      );
      // Should not require auth (200, 400, 404 are acceptable — not 401)
      expect(resp.status()).not.toBe(401);
    });
  });

  test('submission to unpublished (draft) form is blocked at the permission layer', async ({
    request,
  }) => {
    const resp = await request.post(
      `/wp-json/yakura-gorilla-forms/v1/forms/${draftFormId}/submissions`,
      {
        data: {
          values: { f1: 'Should not work' },
          _ff_hp: '',
          _ff_t: Date.now() - 5000,
        },
      },
    );

    // Public routes now reject draft forms before the handler runs.
    expect(resp.status()).toBe(401);
  });

  test('submission to non-existent form is blocked at the permission layer', async ({
    request,
  }) => {
    const resp = await request.post('/wp-json/yakura-gorilla-forms/v1/forms/999999/submissions', {
      data: {
        values: { f1: 'test' },
        _ff_hp: '',
        _ff_t: Date.now() - 5000,
      },
    });

    expect(resp.status()).toBe(401);
  });

  test('XSS payload in text field is sanitized in stored entry', async ({ request }) => {
    const xssPayload = '<script>alert("xss")</script>';

    // Submit with XSS payload
    const resp = await request.post(
      `/wp-json/yakura-gorilla-forms/v1/forms/${publishedFormId}/submissions`,
      {
        data: {
          values: {
            f_text: xssPayload,
            f_email: 'xss@test.com',
          },
          _ff_hp: '',
          _ff_t: Date.now() - 5000,
        },
      },
    );
    expect(resp.ok()).toBeTruthy();
    const result = (await resp.json()) as Record<string, unknown>;
    const entryId = result.entry_id as number;

    // Fetch the entry via admin API
    const { status, data } = await apiRequest(
      request,
      'GET',
      `forms/${publishedFormId}/entries/${entryId}`,
    );
    expect(status).toBe(200);
    const entry = data as Record<string, unknown>;
    const fields = entry.fields as Record<string, unknown>;

    // The <script> tag should have been stripped by sanitize_text_field()
    const storedValue = fields.f_text as string;
    expect(storedValue).not.toContain('<script>');
    expect(storedValue).not.toContain('</script>');
    // sanitize_text_field strips all HTML tags
    expect(storedValue).not.toContain('<');
    expect(storedValue).not.toContain('>');
  });

  test('XSS in textarea field is sanitized', async ({ request }) => {
    // Create a form with a textarea field specifically
    const { data: formData } = await apiRequest(request, 'POST', 'forms', {
      title: 'XSS Textarea Test',
      status: 'published',
      schema: {
        version: 1,
        title: 'XSS Textarea Test',
        fields: [{ id: 'f_area', type: 'textarea', label: 'Comment' }],
        notifications: [],
        confirmations: [
          { id: 'c1', name: 'Default', type: 'message', message: 'Done!', isDefault: true },
        ],
        conditionalLogic: [],
        pages: [],
      },
    });
    const taFormId = (formData as Record<string, unknown>).id as number;

    const xssPayload = '<img src=x onerror=alert(1)><script>document.cookie</script>';
    const resp = await request.post(
      `/wp-json/yakura-gorilla-forms/v1/forms/${taFormId}/submissions`,
      {
        data: {
          values: { f_area: xssPayload },
          _ff_hp: '',
          _ff_t: Date.now() - 5000,
        },
      },
    );
    expect(resp.ok()).toBeTruthy();
    const result = (await resp.json()) as Record<string, unknown>;
    const entryId = result.entry_id as number;

    const { data } = await apiRequest(request, 'GET', `forms/${taFormId}/entries/${entryId}`);
    const fields = (data as Record<string, unknown>).fields as Record<string, unknown>;
    const stored = fields.f_area as string;

    // sanitize_textarea_field strips HTML tags
    expect(stored).not.toContain('<script>');
    expect(stored).not.toContain('<img');
    expect(stored).not.toContain('onerror');
  });

  test('SQL injection payload is safely handled', async ({ request }) => {
    const sqlPayload = "'; DROP TABLE wp_posts; --";

    const resp = await request.post(
      `/wp-json/yakura-gorilla-forms/v1/forms/${publishedFormId}/submissions`,
      {
        data: {
          values: {
            f_text: sqlPayload,
            f_email: 'sql@test.com',
          },
          _ff_hp: '',
          _ff_t: Date.now() - 5000,
        },
      },
    );
    expect(resp.ok()).toBeTruthy();
    const result = (await resp.json()) as Record<string, unknown>;
    const entryId = result.entry_id as number;

    // Verify the entry was stored (DB wasn't damaged)
    const { status, data } = await apiRequest(
      request,
      'GET',
      `forms/${publishedFormId}/entries/${entryId}`,
    );
    expect(status).toBe(200);
    const entry = data as Record<string, unknown>;
    expect(entry.id).toBe(entryId);

    // The forms endpoint should still work (table wasn't dropped)
    const { status: formsStatus } = await apiRequest(request, 'GET', 'forms');
    expect(formsStatus).toBe(200);
  });

  test('honeypot filled submissions are blocked', async () => {
    const unauthCtx = await playwrightRequest.newContext({
      baseURL: 'http://localhost:8888',
    });

    const resp = await unauthCtx.post(
      `/wp-json/yakura-gorilla-forms/v1/forms/${publishedFormId}/submissions`,
      {
        data: {
          values: { f_text: 'Spam bot', f_email: 'bot@spam.com' },
          _ff_hp: 'I am a bot filling the honeypot',
          _ff_t: Date.now() - 5000,
        },
        headers: { 'Content-Type': 'application/json' },
      },
    );
    expect(resp.status()).toBe(403);

    await unauthCtx.dispose();
  });
});
