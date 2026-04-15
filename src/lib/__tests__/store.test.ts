import { describe, it, expect, vi, beforeEach } from 'vitest';

// Mock the api module before importing the store
vi.mock('../api', () => ({
  fetchSettings: vi.fn(),
  saveSettings: vi.fn(),
  parseWPContext: () => ({
    restUrl: 'http://localhost/wp-json/test/v1/',
    nonce: 'test-nonce',
    siteName: 'Test Site',
    adminUrl: 'http://localhost/wp-admin/',
    version: '0.1.0',
  }),
  wp: {
    restUrl: 'http://localhost/wp-json/test/v1/',
    nonce: 'test-nonce',
    siteName: 'Test Site',
    adminUrl: 'http://localhost/wp-admin/',
    version: '0.1.0',
  },
}));

import { SettingsStore } from '../store.svelte';
import { fetchSettings, saveSettings } from '../api';

const mockedFetch = vi.mocked(fetchSettings);
const mockedSave = vi.mocked(saveSettings);

describe('SettingsStore', () => {
  let store: SettingsStore;

  beforeEach(() => {
    vi.clearAllMocks();
    store = new SettingsStore();
  });

  it('initializes with default settings', () => {
    expect(store.settings.site_title).toBe('');
    expect(store.settings.enable_feature).toBe(false);
    expect(store.settings.theme).toBe('light');
    expect(store.settings.allow_remote_spam_providers).toBe(false);
    expect(store.settings.enable_frontend_analytics).toBe(false);
    expect(store.isLoading).toBe(false);
    expect(store.isSaving).toBe(false);
    expect(store.error).toBeNull();
  });

  it('loads settings from API', async () => {
    const mockSettings = {
      site_title: 'My Site',
      enable_feature: true,
      theme: 'dark' as const,
      allow_remote_spam_providers: true,
      enable_frontend_analytics: true,
    };
    mockedFetch.mockResolvedValueOnce(mockSettings);

    await store.load();

    expect(store.settings.site_title).toBe('My Site');
    expect(store.settings.enable_feature).toBe(true);
    expect(store.settings.theme).toBe('dark');
    expect(store.settings.allow_remote_spam_providers).toBe(true);
    expect(store.settings.enable_frontend_analytics).toBe(true);
    expect(store.isLoading).toBe(false);
    expect(store.error).toBeNull();
  });

  it('handles load errors', async () => {
    mockedFetch.mockRejectedValueOnce(new Error('Network error'));

    await store.load();

    expect(store.error).toBe('Network error');
    expect(store.isLoading).toBe(false);
  });

  it('tracks isDirty after update', async () => {
    const mockSettings = {
      site_title: '',
      enable_feature: false,
      theme: 'light' as const,
      allow_remote_spam_providers: false,
      enable_frontend_analytics: false,
    };
    mockedFetch.mockResolvedValueOnce(mockSettings);
    await store.load();

    expect(store.isDirty).toBe(false);

    store.update('site_title', 'New Title');
    expect(store.isDirty).toBe(true);
  });

  it('saves settings and resets dirty state', async () => {
    const initial = {
      site_title: '',
      enable_feature: false,
      theme: 'light' as const,
      allow_remote_spam_providers: false,
      enable_frontend_analytics: false,
    };
    mockedFetch.mockResolvedValueOnce(initial);
    await store.load();

    store.update('site_title', 'Updated');

    const saveResponse = {
      success: true,
      message: 'Settings saved.',
      settings: { ...initial, site_title: 'Updated' },
    };
    mockedSave.mockResolvedValueOnce(saveResponse);

    await store.save();

    expect(store.isDirty).toBe(false);
    expect(store.successMessage).toBe('Settings saved.');
    expect(store.isSaving).toBe(false);
  });

  it('does not save when not dirty', async () => {
    await store.save();
    expect(mockedSave).not.toHaveBeenCalled();
  });
});
