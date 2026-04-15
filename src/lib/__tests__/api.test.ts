import { describe, it, expect, beforeEach } from 'vitest';
import { parseWPContext, APIError } from '../api';

describe('parseWPContext', () => {
  beforeEach(() => {
    // Reset window.yakuraGorillaFormsData
    (window as unknown as Record<string, unknown>).yakuraGorillaFormsData = undefined;
  });

  it('returns empty strings when no data injected', () => {
    const ctx = parseWPContext();
    expect(ctx.restUrl).toBe('');
    expect(ctx.nonce).toBe('');
    expect(ctx.siteName).toBe('');
  });

  it('parses injected data correctly', () => {
    (window as unknown as Record<string, unknown>).yakuraGorillaFormsData = {
      restUrl: 'https://example.com/wp-json/yakura-gorilla-forms/v1/',
      nonce: 'abc123',
      siteName: 'My Site',
      adminUrl: 'https://example.com/wp-admin/',
      version: '1.0.0',
      currentPage: 'forms',
    };
    const ctx = parseWPContext();
    expect(ctx.restUrl).toBe('https://example.com/wp-json/yakura-gorilla-forms/v1/');
    expect(ctx.nonce).toBe('abc123');
    expect(ctx.siteName).toBe('My Site');
    expect(ctx.version).toBe('1.0.0');
  });
});

describe('APIError', () => {
  it('creates error with status and code', () => {
    const err = new APIError('Not found', 404, 'not_found');
    expect(err.message).toBe('Not found');
    expect(err.status).toBe(404);
    expect(err.code).toBe('not_found');
    expect(err.name).toBe('APIError');
    expect(err instanceof Error).toBe(true);
  });

  it('defaults code to api_error', () => {
    const err = new APIError('fail', 500);
    expect(err.code).toBe('api_error');
  });
});
