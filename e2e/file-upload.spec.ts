import { test, expect } from '@playwright/test';
import { apiRequest } from './helpers';

test.describe('File Upload E2E', () => {
  let formId: number;

  test.beforeAll(async ({ request }) => {
    const { status, data } = await apiRequest(request, 'POST', 'forms', {
      title: 'File Upload Test Form',
      status: 'published',
      schema: {
        version: 1,
        title: 'File Upload Test Form',
        fields: [
          {
            id: 'field_file',
            type: 'file_upload',
            label: 'Upload Document',
            required: true,
            allowedExtensions: 'pdf',
          },
          {
            id: 'field_name',
            type: 'text',
            label: 'Your Name',
          },
        ],
        notifications: [],
        confirmations: [
          {
            id: 'c1',
            name: 'Default',
            type: 'message',
            message: 'Thank you for your submission.',
            isDefault: true,
          },
        ],
        conditionalLogic: [],
        pages: [],
      },
    });

    expect(status).toBe(201);
    formId = (data as Record<string, unknown>).id as number;
    expect(formId).toBeDefined();
  });

  test('submit form with multipart file data and verify entry stores uploaded URLs', async ({
    request,
  }) => {
    const submitResponse = await request.post(
      `/wp-json/yakura-gorilla-forms/v1/forms/${formId}/submissions`,
      {
        multipart: {
          'values[field_name]': 'Test User',
          _ff_hp: '',
          _ff_t: String(Date.now() - 5000),
          'files[field_file]': {
            name: 'test-document.pdf',
            mimeType: 'application/pdf',
            buffer: Buffer.from(['%PDF-1.4', '1 0 obj', '<<>>', 'endobj'].join('\n')),
          },
        },
      },
    );

    expect(submitResponse.ok()).toBeTruthy();
    const submitBody = (await submitResponse.json()) as Record<string, unknown>;
    const entryId = submitBody.entry_id as number;
    expect(entryId).toBeGreaterThan(0);

    const { status, data } = await apiRequest(request, 'GET', `forms/${formId}/entries/${entryId}`);
    expect(status).toBe(200);

    const entryBody = data as Record<string, unknown>;
    const fields = entryBody.fields as Record<string, unknown>;
    const fileValue = fields.field_file;
    expect(fileValue).toBeDefined();

    const parsed = typeof fileValue === 'string' ? JSON.parse(fileValue) : fileValue;
    expect(Array.isArray(parsed)).toBeTruthy();
    expect(parsed.length).toBeGreaterThan(0);
    expect(typeof parsed[0]).toBe('string');
    expect(parsed[0]).toMatch(/test-document(?:-\d+)?\.pdf$/);
  });

  test.afterAll(async ({ request }) => {
    if (formId) {
      await apiRequest(request, 'DELETE', `forms/${formId}?force=1`);
    }
  });
});
