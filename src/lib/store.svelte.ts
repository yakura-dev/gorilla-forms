import type { Settings } from './types';
import { fetchSettings, saveSettings } from './api';

const DEFAULT_SETTINGS: Settings = {
  site_title: '',
  enable_feature: false,
  theme: 'light',
  spam_provider: 'none',
  allow_remote_spam_providers: false,
  enable_frontend_analytics: false,
};

export class SettingsStore {
  settings = $state<Settings>({ ...DEFAULT_SETTINGS });
  savedSettings = $state<Settings>({ ...DEFAULT_SETTINGS });
  isLoading = $state(false);
  isSaving = $state(false);
  error = $state<string | null>(null);
  successMessage = $state<string | null>(null);

  get isDirty(): boolean {
    return JSON.stringify(this.settings) !== JSON.stringify(this.savedSettings);
  }

  update<K extends keyof Settings>(key: K, value: Settings[K]) {
    this.settings[key] = value;
    this.successMessage = null;
  }

  async load() {
    this.isLoading = true;
    this.error = null;

    try {
      const data = await fetchSettings();
      this.settings = { ...data };
      this.savedSettings = { ...data };
    } catch (err: unknown) {
      this.error = err instanceof Error ? err.message : 'Failed to load settings';
    } finally {
      this.isLoading = false;
    }
  }

  async save() {
    if (!this.isDirty) return;

    this.isSaving = true;
    this.error = null;
    this.successMessage = null;

    try {
      const response = await saveSettings(this.settings);
      this.savedSettings = { ...response.settings };
      this.settings = { ...response.settings };
      this.successMessage = response.message;
    } catch (err: unknown) {
      this.error = err instanceof Error ? err.message : 'Failed to save settings';
    } finally {
      this.isSaving = false;
    }
  }
}

export const store = new SettingsStore();
