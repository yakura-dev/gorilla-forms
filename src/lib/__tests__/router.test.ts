import { describe, it, expect } from 'vitest';
import { parseHash } from '../router.svelte';

describe('parseHash', () => {
  it('returns forms page for empty hash', () => {
    expect(parseHash('')).toEqual({ page: 'forms', params: {} });
    expect(parseHash('#')).toEqual({ page: 'forms', params: {} });
    expect(parseHash('#/')).toEqual({ page: 'forms', params: {} });
  });

  it('parses forms list route', () => {
    expect(parseHash('#/forms')).toEqual({ page: 'forms', params: {} });
  });

  it('parses form edit route with ID', () => {
    expect(parseHash('#/forms/42/edit')).toEqual({
      page: 'form-edit',
      params: { id: '42' },
    });
  });

  it('parses form edit route with different IDs', () => {
    expect(parseHash('#/forms/1/edit').params.id).toBe('1');
    expect(parseHash('#/forms/999/edit').params.id).toBe('999');
  });

  it('parses entries route without form ID', () => {
    expect(parseHash('#/entries')).toEqual({ page: 'entries', params: {} });
  });

  it('parses entries route with form ID', () => {
    expect(parseHash('#/entries/5')).toEqual({
      page: 'entries',
      params: { formId: '5' },
    });
  });

  it('parses settings route', () => {
    expect(parseHash('#/settings')).toEqual({ page: 'settings', params: {} });
  });

  it('falls back to forms for unknown routes', () => {
    expect(parseHash('#/unknown')).toEqual({ page: 'forms', params: {} });
    expect(parseHash('#/foo/bar/baz')).toEqual({ page: 'forms', params: {} });
  });
});
