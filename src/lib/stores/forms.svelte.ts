import type { Form, FormCounts } from '../types';
import {
  fetchForms,
  fetchFormCounts,
  deleteForm as apiDeleteForm,
  duplicateForm as apiDuplicateForm,
  type FetchFormsParams,
} from '../api';

export class FormsStore {
  forms = $state<Form[]>([]);
  counts = $state<FormCounts>({ all: 0, draft: 0, published: 0, archived: 0 });
  total = $state(0);
  totalPages = $state(0);
  page = $state(1);
  perPage = $state(20);
  status = $state('');
  search = $state('');
  isLoading = $state(false);
  error = $state<string | null>(null);

  async load(params: FetchFormsParams = {}) {
    this.isLoading = true;
    this.error = null;

    try {
      const mergedParams: FetchFormsParams = {
        status: this.status || undefined,
        search: this.search || undefined,
        page: this.page,
        per_page: this.perPage,
        ...params,
      };

      const [result, counts] = await Promise.all([fetchForms(mergedParams), fetchFormCounts()]);

      this.forms = result.items;
      this.total = result.total;
      this.totalPages = result.total_pages;
      this.page = result.page;
      this.perPage = result.per_page;
      this.counts = counts;
    } catch (err: unknown) {
      this.error = err instanceof Error ? err.message : 'Failed to load forms';
    } finally {
      this.isLoading = false;
    }
  }

  async deleteForm(id: number) {
    this.error = null;

    try {
      await apiDeleteForm(id);
      await this.load();
    } catch (err: unknown) {
      this.error = err instanceof Error ? err.message : 'Failed to delete form';
    }
  }

  async duplicateForm(id: number) {
    this.error = null;

    try {
      await apiDuplicateForm(id);
      await this.load();
    } catch (err: unknown) {
      this.error = err instanceof Error ? err.message : 'Failed to duplicate form';
    }
  }

  setStatus(status: string) {
    this.status = status;
    this.page = 1;
    this.load();
  }

  setSearch(search: string) {
    this.search = search;
    this.page = 1;
    this.load();
  }

  setPage(page: number) {
    this.page = page;
    this.load();
  }
}

export const formsStore = new FormsStore();
