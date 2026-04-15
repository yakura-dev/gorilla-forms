import { test, expect } from '@playwright/test';
import { apiRequest } from './helpers';

test.describe('REST API via authenticated requests', () => {
  test('GET /forms returns list', async ({ request }) => {
    const { status, data } = await apiRequest(request, 'GET', 'forms');
    expect(status).toBe(200);
    const d = data as Record<string, unknown>;
    expect(d).toHaveProperty('items');
    expect(d).toHaveProperty('total');
  });

  test('GET /settings returns settings', async ({ request }) => {
    const { status, data } = await apiRequest(request, 'GET', 'settings');
    expect(status).toBe(200);
    const d = data as Record<string, unknown>;
    expect(d).toHaveProperty('theme');
    expect(d).toHaveProperty('spam_provider');
  });

  test('POST /settings updates theme', async ({ request }) => {
    const { status, data } = await apiRequest(request, 'POST', 'settings', { theme: 'dark' });
    expect(status).toBe(200);
    const d = data as Record<string, unknown>;
    expect(d).toHaveProperty('success', true);

    // Restore
    await apiRequest(request, 'POST', 'settings', { theme: 'light' });
  });

  test('form CRUD lifecycle', async ({ request }) => {
    // Create
    const { status: cStatus, data: cData } = await apiRequest(request, 'POST', 'forms', {
      title: 'E2E CRUD Test',
    });
    expect(cStatus).toBe(201);
    const form = cData as Record<string, unknown>;
    const formId = form.id as number;
    expect(formId).toBeGreaterThan(0);

    // Read
    const { status: rStatus } = await apiRequest(request, 'GET', `forms/${formId}`);
    expect(rStatus).toBe(200);

    // Update
    const { status: uStatus, data: uData } = await apiRequest(request, 'PUT', `forms/${formId}`, {
      title: 'E2E CRUD Updated',
    });
    expect(uStatus).toBe(200);
    expect((uData as Record<string, unknown>).title).toBe('E2E CRUD Updated');

    // Duplicate
    const { status: dupStatus, data: dupData } = await apiRequest(
      request,
      'POST',
      `forms/${formId}/duplicate`,
    );
    expect(dupStatus).toBe(201);
    const dupId = (dupData as Record<string, unknown>).id as number;

    // Delete (soft)
    const { status: dStatus } = await apiRequest(request, 'DELETE', `forms/${formId}`);
    expect(dStatus).toBe(200);

    // Delete duplicate (force)
    const { status: fdStatus } = await apiRequest(request, 'DELETE', `forms/${dupId}?force=1`);
    expect(fdStatus).toBe(200);
  });

  test('form submission via public endpoint', async ({ request }) => {
    // Create a published form
    const { data: formData } = await apiRequest(request, 'POST', 'forms', {
      title: 'E2E Submit Test',
      status: 'published',
      schema: {
        version: 1,
        title: 'E2E Submit Test',
        fields: [
          { id: 'field_name', type: 'text', label: 'Name', required: true },
          { id: 'field_email', type: 'email', label: 'Email' },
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
    const formId = (formData as Record<string, unknown>).id;

    // Submit (public — no nonce needed)
    const resp = await request.post(
      `/wp-json/yakura-gorilla-forms/v1/forms/${formId}/submissions`,
      {
        data: {
          values: { field_name: 'E2E User', field_email: 'e2e@test.com' },
          _ff_hp: '',
          _ff_t: Date.now() - 5000,
        },
      },
    );
    expect(resp.ok()).toBeTruthy();
    const data = (await resp.json()) as Record<string, unknown>;
    expect(data.success).toBe(true);
    expect(data.entry_id).toBeGreaterThan(0);
  });

  test('submission rejects missing required field', async ({ request }) => {
    const { data: formData } = await apiRequest(request, 'POST', 'forms', {
      title: 'Required Field Test',
      status: 'published',
      schema: {
        version: 1,
        title: 'Required Field Test',
        fields: [{ id: 'f1', type: 'text', label: 'Required Field', required: true }],
        notifications: [],
        confirmations: [],
        conditionalLogic: [],
        pages: [],
      },
    });
    const formId = (formData as Record<string, unknown>).id;

    const resp = await request.post(
      `/wp-json/yakura-gorilla-forms/v1/forms/${formId}/submissions`,
      {
        data: {
          values: { f1: '' },
          _ff_hp: '',
          _ff_t: Date.now() - 5000,
        },
      },
    );
    const data = (await resp.json()) as Record<string, unknown>;
    expect(data).toHaveProperty('validation_errors');
  });

  test('submission rejects honeypot', async ({ request }) => {
    const { data: formData } = await apiRequest(request, 'POST', 'forms', {
      title: 'Honeypot Test',
      status: 'published',
      schema: {
        version: 1,
        title: 'Honeypot Test',
        fields: [{ id: 'f1', type: 'text', label: 'F1' }],
        notifications: [],
        confirmations: [],
        conditionalLogic: [],
        pages: [],
      },
    });
    const formId = (formData as Record<string, unknown>).id;

    const resp = await request.post(
      `/wp-json/yakura-gorilla-forms/v1/forms/${formId}/submissions`,
      {
        data: {
          values: { f1: 'test' },
          _ff_hp: 'bot text',
          _ff_t: Date.now() - 5000,
        },
      },
    );
    expect(resp.status()).toBe(403);
  });

  test('coupon validation rejects empty code', async ({ request }) => {
    const { data: formData } = await apiRequest(request, 'POST', 'forms', {
      title: 'Coupon Test',
      status: 'published',
    });
    const formId = (formData as Record<string, unknown>).id;

    const resp = await request.post(
      `/wp-json/yakura-gorilla-forms/v1/forms/${formId}/coupons/validate`,
      { data: { code: '' } },
    );
    expect(resp.status()).toBe(400);
    const data = (await resp.json()) as Record<string, unknown>;
    expect(data.code).toBe('missing_code');
  });
});
