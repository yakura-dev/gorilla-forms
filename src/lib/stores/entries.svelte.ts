import {
  fetchEntries,
  fetchForm,
  deleteEntry as apiDeleteEntry,
  updateEntry as apiUpdateEntry,
  type Entry,
  type FetchEntriesParams,
} from '../api';
import type { Form } from '../types';

export class EntriesStore {
  entries = $state<Entry[]>([]);
  form = $state<Form | null>(null);
  formId = $state(0);
  total = $state(0);
  totalPages = $state(0);
  page = $state(1);
  perPage = $state(20);
  status = $state('');
  isLoading = $state(false);
  error = $state<string | null>(null);

  async loadForm(formId: number) {
    this.formId = formId;
    try {
      this.form = await fetchForm(formId);
    } catch {
      this.form = null;
    }
  }

  async load(formId?: number) {
    const id = formId ?? this.formId;
    if (!id) return;

    this.formId = id;
    this.isLoading = true;
    this.error = null;

    try {
      if (!this.form || this.form.id !== id) {
        await this.loadForm(id);
      }

      const params: FetchEntriesParams = {
        status: this.status || undefined,
        page: this.page,
        per_page: this.perPage,
      };

      const result = await fetchEntries(id, params);
      this.entries = result.items;
      this.total = result.total;
      this.totalPages = result.total_pages;
      this.page = result.page;
    } catch (err: unknown) {
      this.error = err instanceof Error ? err.message : 'Failed to load entries';
    } finally {
      this.isLoading = false;
    }
  }

  async deleteEntry(entryId: number) {
    try {
      await apiDeleteEntry(this.formId, entryId);
      await this.load();
    } catch (err: unknown) {
      this.error = err instanceof Error ? err.message : 'Failed to delete entry';
    }
  }

  async starEntry(entryId: number, starred: boolean) {
    try {
      await apiUpdateEntry(this.formId, entryId, { is_starred: starred } as Partial<Entry>);
      this.entries = this.entries.map((e) =>
        e.id === entryId ? { ...e, is_starred: starred } : e,
      );
    } catch {
      // silent
    }
  }

  setStatus(status: string) {
    this.status = status;
    this.page = 1;
    this.load();
  }

  setPage(page: number) {
    this.page = page;
    this.load();
  }
}

export const entriesStore = new EntriesStore();
