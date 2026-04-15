/**
 * Full coverage tests for router.svelte.ts
 *
 * Covers: parseHash, getInitialHash (via Router constructor),
 * hashchange listener, navigate(), page/params getters,
 * and WP admin page slug detection.
 */
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { parseHash } from '../router.svelte';

// ─── parseHash (pure function) ───────────────────────────

describe('parseHash', () => {
  it('returns forms page for empty hash', () => {
    expect(parseHash('')).toEqual({ page: 'forms', params: {} });
  });

  it('returns forms page for bare hash', () => {
    expect(parseHash('#')).toEqual({ page: 'forms', params: {} });
  });

  it('returns forms page for hash with trailing slash', () => {
    expect(parseHash('#/')).toEqual({ page: 'forms', params: {} });
  });

  it('parses #/forms', () => {
    expect(parseHash('#/forms')).toEqual({ page: 'forms', params: {} });
  });

  it('parses #/new', () => {
    expect(parseHash('#/new')).toEqual({ page: 'new', params: {} });
  });

  it('parses #/forms/:id/edit', () => {
    expect(parseHash('#/forms/42/edit')).toEqual({
      page: 'form-edit',
      params: { id: '42' },
    });
  });

  it('parses #/forms/:id/settings', () => {
    expect(parseHash('#/forms/7/settings')).toEqual({
      page: 'form-settings',
      params: { id: '7' },
    });
  });

  it('parses #/entries (no form id)', () => {
    expect(parseHash('#/entries')).toEqual({ page: 'entries', params: {} });
  });

  it('parses #/entries/:formId', () => {
    expect(parseHash('#/entries/5')).toEqual({
      page: 'entries',
      params: { formId: '5' },
    });
  });

  it('parses #/entries/:formId/:entryId (entry detail)', () => {
    expect(parseHash('#/entries/3/99')).toEqual({
      page: 'entry-detail',
      params: { formId: '3', entryId: '99' },
    });
  });

  it('parses #/analytics (no form id)', () => {
    expect(parseHash('#/analytics')).toEqual({ page: 'analytics', params: {} });
  });

  it('parses #/analytics/:formId', () => {
    expect(parseHash('#/analytics/10')).toEqual({
      page: 'analytics',
      params: { formId: '10' },
    });
  });

  it('parses #/settings', () => {
    expect(parseHash('#/settings')).toEqual({ page: 'settings', params: {} });
  });

  it('falls back to forms for unknown routes', () => {
    expect(parseHash('#/unknown')).toEqual({ page: 'forms', params: {} });
    expect(parseHash('#/foo/bar/baz')).toEqual({ page: 'forms', params: {} });
  });

  it('handles hash with query-like suffixes (no match)', () => {
    // The patterns are strict regexes; appended query strings won't match
    expect(parseHash('#/settings?tab=smtp')).toEqual({ page: 'forms', params: {} });
  });

  it('handles double slashes (no match)', () => {
    expect(parseHash('#//forms')).toEqual({ page: 'forms', params: {} });
  });

  it('handles encoded characters (no match for non-digit ids)', () => {
    expect(parseHash('#/forms/%2F/edit')).toEqual({ page: 'forms', params: {} });
  });
});

// ─── Router class (constructor, hashchange, navigate, getters) ──

describe('Router class', () => {
  let addEventListenerSpy: ReturnType<typeof vi.spyOn>;
  let replaceStateSpy: ReturnType<typeof vi.spyOn>;

  beforeEach(() => {
    // Reset hash
    window.location.hash = '';

    // Clear yakuraGorillaFormsData
    delete (window as any).yakuraGorillaFormsData;

    // Spy on history.replaceState to prevent actual navigation
    replaceStateSpy = vi.spyOn(history, 'replaceState').mockImplementation(() => {});
    addEventListenerSpy = vi.spyOn(window, 'addEventListener');
  });

  afterEach(() => {
    vi.restoreAllMocks();
    // Reset module cache so each test gets a fresh Router singleton
    vi.resetModules();
  });

  it('defaults to forms route when no hash and no WP data', async () => {
    const mod = await import('../router.svelte');
    expect(mod.router.page).toBe('forms');
    expect(mod.router.params).toEqual({});
  });

  it('registers a hashchange listener on construction', async () => {
    await import('../router.svelte');
    expect(addEventListenerSpy).toHaveBeenCalledWith('hashchange', expect.any(Function));
  });

  it('uses existing hash when present', async () => {
    window.location.hash = '#/settings';
    const mod = await import('../router.svelte');
    expect(mod.router.page).toBe('settings');
    expect(mod.router.params).toEqual({});
  });

  it('uses WP admin page slug when no hash is present', async () => {
    (window as any).yakuraGorillaFormsData = {
      restUrl: '',
      nonce: '',
      siteName: '',
      adminUrl: '',
      version: '',
      currentPage: 'yakura-gorilla-forms-entries',
    };
    const mod = await import('../router.svelte');
    expect(mod.router.page).toBe('entries');
    expect(replaceStateSpy).toHaveBeenCalled();
  });

  it('maps yakura-gorilla-forms slug to #/forms', async () => {
    (window as any).yakuraGorillaFormsData = {
      restUrl: '',
      nonce: '',
      siteName: '',
      adminUrl: '',
      version: '',
      currentPage: 'yakura-gorilla-forms',
    };
    const mod = await import('../router.svelte');
    expect(mod.router.page).toBe('forms');
  });

  it('maps yakura-gorilla-forms-new slug to #/new', async () => {
    (window as any).yakuraGorillaFormsData = {
      restUrl: '',
      nonce: '',
      siteName: '',
      adminUrl: '',
      version: '',
      currentPage: 'yakura-gorilla-forms-new',
    };
    const mod = await import('../router.svelte');
    expect(mod.router.page).toBe('new');
  });

  it('maps yakura-gorilla-forms-settings slug to #/settings', async () => {
    (window as any).yakuraGorillaFormsData = {
      restUrl: '',
      nonce: '',
      siteName: '',
      adminUrl: '',
      version: '',
      currentPage: 'yakura-gorilla-forms-settings',
    };
    const mod = await import('../router.svelte');
    expect(mod.router.page).toBe('settings');
  });

  it('falls back to #/forms when WP slug is unrecognised', async () => {
    (window as any).yakuraGorillaFormsData = {
      restUrl: '',
      nonce: '',
      siteName: '',
      adminUrl: '',
      version: '',
      currentPage: 'some-other-page',
    };
    const mod = await import('../router.svelte');
    expect(mod.router.page).toBe('forms');
    // Should NOT have called replaceState for unknown slug
    expect(replaceStateSpy).not.toHaveBeenCalled();
  });

  it('falls back to #/forms when yakuraGorillaFormsData exists but currentPage is empty', async () => {
    (window as any).yakuraGorillaFormsData = {
      restUrl: '',
      nonce: '',
      siteName: '',
      adminUrl: '',
      version: '',
      currentPage: '',
    };
    const mod = await import('../router.svelte');
    expect(mod.router.page).toBe('forms');
  });

  it('updates route on hashchange event', async () => {
    const mod = await import('../router.svelte');
    expect(mod.router.page).toBe('forms');

    // Simulate hash change
    window.location.hash = '#/settings';
    window.dispatchEvent(new Event('hashchange'));

    expect(mod.router.page).toBe('settings');
    expect(mod.router.params).toEqual({});
  });

  it('navigate() sets window.location.hash', async () => {
    const mod = await import('../router.svelte');
    mod.router.navigate('#/entries/42');

    expect(window.location.hash).toBe('#/entries/42');
  });

  it('route updates after navigate + hashchange', async () => {
    const mod = await import('../router.svelte');
    mod.router.navigate('#/forms/10/edit');
    // Dispatch event to trigger the listener (happy-dom may not auto-fire)
    window.dispatchEvent(new Event('hashchange'));

    expect(mod.router.page).toBe('form-edit');
    expect(mod.router.params).toEqual({ id: '10' });
  });

  it('page getter returns current route page', async () => {
    window.location.hash = '#/analytics';
    const mod = await import('../router.svelte');
    expect(mod.router.page).toBe('analytics');
  });

  it('params getter returns current route params', async () => {
    window.location.hash = '#/entries/8';
    const mod = await import('../router.svelte');
    expect(mod.router.params).toEqual({ formId: '8' });
  });
});
