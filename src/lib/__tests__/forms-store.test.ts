/**
 * FormsStore tests.
 *
 * Tests the forms store's CRUD operations, pagination, filtering, and error handling.
 * Uses vi.mock to stub the API layer.
 */
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('../api', () => ({
  fetchForms: vi.fn(),
  fetchFormCounts: vi.fn(),
  deleteForm: vi.fn(),
  duplicateForm: vi.fn(),
  parseWPContext: () => ({
    restUrl: '',
    nonce: '',
    siteName: '',
    adminUrl: '',
    version: '',
    currentPage: '',
  }),
  wp: {
    restUrl: '',
    nonce: '',
    siteName: '',
    adminUrl: '',
    version: '',
    currentPage: '',
  },
}));

import { FormsStore } from '../stores/forms.svelte';
import { fetchForms, fetchFormCounts, deleteForm, duplicateForm } from '../api';

const mockedFetchForms = vi.mocked(fetchForms);
const mockedFetchFormCounts = vi.mocked(fetchFormCounts);
const mockedDeleteForm = vi.mocked(deleteForm);
const mockedDuplicateForm = vi.mocked(duplicateForm);

const MOCK_FORM = {
  id: 1,
  title: 'Contact Form',
  slug: 'contact-form',
  status: 'published' as const,
  schema: {
    version: 1,
    title: 'Contact Form',
    fields: [],
    pages: [],
    conditionalLogic: [],
    notifications: [],
    confirmations: [],
  },
  settings: {},
  version: 1,
  entry_count: 5,
  created_by: 1,
  created_at: '2024-01-01',
  updated_at: '2024-01-01',
};

const MOCK_FORM_2 = {
  ...MOCK_FORM,
  id: 2,
  title: 'Feedback Form',
  slug: 'feedback-form',
};

const MOCK_COUNTS = { all: 2, draft: 0, published: 2, archived: 0 };

function mockSuccessfulLoad() {
  mockedFetchForms.mockResolvedValueOnce({
    items: [MOCK_FORM, MOCK_FORM_2] as any,
    total: 2,
    total_pages: 1,
    page: 1,
    per_page: 20,
  });
  mockedFetchFormCounts.mockResolvedValueOnce(MOCK_COUNTS);
}

describe('FormsStore: initial state', () => {
  it('starts with empty forms array', () => {
    const store = new FormsStore();
    expect(store.forms).toEqual([]);
  });

  it('starts with zero counts', () => {
    const store = new FormsStore();
    expect(store.counts).toEqual({ all: 0, draft: 0, published: 0, archived: 0 });
  });

  it('starts with default pagination', () => {
    const store = new FormsStore();
    expect(store.total).toBe(0);
    expect(store.totalPages).toBe(0);
    expect(store.page).toBe(1);
    expect(store.perPage).toBe(20);
  });

  it('starts with empty filters', () => {
    const store = new FormsStore();
    expect(store.status).toBe('');
    expect(store.search).toBe('');
  });

  it('starts with isLoading false and no error', () => {
    const store = new FormsStore();
    expect(store.isLoading).toBe(false);
    expect(store.error).toBeNull();
  });
});

describe('FormsStore: load', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('fetches forms and populates items', async () => {
    const store = new FormsStore();
    mockSuccessfulLoad();

    await store.load();

    expect(store.forms).toHaveLength(2);
    expect(store.forms[0].title).toBe('Contact Form');
    expect(store.forms[1].title).toBe('Feedback Form');
    expect(store.total).toBe(2);
    expect(store.totalPages).toBe(1);
    expect(store.page).toBe(1);
    expect(store.perPage).toBe(20);
    expect(store.counts).toEqual(MOCK_COUNTS);
  });

  it('sets isLoading to false after load completes', async () => {
    const store = new FormsStore();
    mockSuccessfulLoad();

    await store.load();

    expect(store.isLoading).toBe(false);
  });

  it('clears error on successful load', async () => {
    const store = new FormsStore();
    store.error = 'previous error';
    mockSuccessfulLoad();

    await store.load();

    expect(store.error).toBeNull();
  });

  it('handles API errors', async () => {
    const store = new FormsStore();
    mockedFetchForms.mockRejectedValueOnce(new Error('Network error'));
    mockedFetchFormCounts.mockResolvedValueOnce(MOCK_COUNTS);

    await store.load();

    expect(store.error).toBe('Network error');
    expect(store.isLoading).toBe(false);
  });

  it('handles non-Error thrown values', async () => {
    const store = new FormsStore();
    mockedFetchForms.mockRejectedValueOnce('string error');
    mockedFetchFormCounts.mockResolvedValueOnce(MOCK_COUNTS);

    await store.load();

    expect(store.error).toBe('Failed to load forms');
    expect(store.isLoading).toBe(false);
  });

  it('merges explicit params over store defaults', async () => {
    const store = new FormsStore();
    store.status = 'draft';
    store.search = 'contact';
    mockSuccessfulLoad();

    await store.load({ page: 3 });

    expect(mockedFetchForms).toHaveBeenCalledWith(
      expect.objectContaining({
        status: 'draft',
        search: 'contact',
        page: 3,
        per_page: 20,
      }),
    );
  });

  it('omits empty status and search from params', async () => {
    const store = new FormsStore();
    mockSuccessfulLoad();

    await store.load();

    const calledWith = mockedFetchForms.mock.calls[0][0] as Record<string, unknown>;
    expect(calledWith.status).toBeUndefined();
    expect(calledWith.search).toBeUndefined();
  });
});

describe('FormsStore: deleteForm', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('calls API delete then reloads', async () => {
    const store = new FormsStore();
    mockedDeleteForm.mockResolvedValueOnce({ deleted: true, id: 1 });
    mockSuccessfulLoad();

    await store.deleteForm(1);

    expect(mockedDeleteForm).toHaveBeenCalledWith(1);
    expect(mockedFetchForms).toHaveBeenCalled();
  });

  it('sets error on delete failure', async () => {
    const store = new FormsStore();
    mockedDeleteForm.mockRejectedValueOnce(new Error('Permission denied'));

    await store.deleteForm(1);

    expect(store.error).toBe('Permission denied');
  });

  it('sets generic error on non-Error delete failure', async () => {
    const store = new FormsStore();
    mockedDeleteForm.mockRejectedValueOnce(42);

    await store.deleteForm(1);

    expect(store.error).toBe('Failed to delete form');
  });

  it('clears previous error before delete attempt', async () => {
    const store = new FormsStore();
    store.error = 'old error';
    mockedDeleteForm.mockResolvedValueOnce({ deleted: true, id: 1 });
    mockSuccessfulLoad();

    await store.deleteForm(1);

    expect(store.error).toBeNull();
  });
});

describe('FormsStore: duplicateForm', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('calls API duplicate then reloads', async () => {
    const store = new FormsStore();
    mockedDuplicateForm.mockResolvedValueOnce(MOCK_FORM as any);
    mockSuccessfulLoad();

    await store.duplicateForm(1);

    expect(mockedDuplicateForm).toHaveBeenCalledWith(1);
    expect(mockedFetchForms).toHaveBeenCalled();
  });

  it('sets error on duplicate failure', async () => {
    const store = new FormsStore();
    mockedDuplicateForm.mockRejectedValueOnce(new Error('Not found'));

    await store.duplicateForm(1);

    expect(store.error).toBe('Not found');
  });

  it('sets generic error on non-Error duplicate failure', async () => {
    const store = new FormsStore();
    mockedDuplicateForm.mockRejectedValueOnce(undefined);

    await store.duplicateForm(1);

    expect(store.error).toBe('Failed to duplicate form');
  });

  it('clears previous error before duplicate attempt', async () => {
    const store = new FormsStore();
    store.error = 'old error';
    mockedDuplicateForm.mockResolvedValueOnce(MOCK_FORM as any);
    mockSuccessfulLoad();

    await store.duplicateForm(1);

    expect(store.error).toBeNull();
  });
});

describe('FormsStore: setStatus', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('updates status and resets page to 1', async () => {
    const store = new FormsStore();
    store.page = 3;
    mockSuccessfulLoad();

    store.setStatus('draft');

    expect(store.status).toBe('draft');
    expect(store.page).toBe(1);
    // Wait for the internal load() to finish
    await vi.waitFor(() => expect(mockedFetchForms).toHaveBeenCalled());
  });

  it('passes updated status to the API', async () => {
    const store = new FormsStore();
    mockSuccessfulLoad();

    store.setStatus('archived');

    await vi.waitFor(() => expect(mockedFetchForms).toHaveBeenCalled());
    const calledWith = mockedFetchForms.mock.calls[0][0] as Record<string, unknown>;
    expect(calledWith.status).toBe('archived');
  });
});

describe('FormsStore: setSearch', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('updates search and resets page to 1', async () => {
    const store = new FormsStore();
    store.page = 5;
    mockSuccessfulLoad();

    store.setSearch('contact');

    expect(store.search).toBe('contact');
    expect(store.page).toBe(1);
    await vi.waitFor(() => expect(mockedFetchForms).toHaveBeenCalled());
  });

  it('passes updated search to the API', async () => {
    const store = new FormsStore();
    mockSuccessfulLoad();

    store.setSearch('newsletter');

    await vi.waitFor(() => expect(mockedFetchForms).toHaveBeenCalled());
    const calledWith = mockedFetchForms.mock.calls[0][0] as Record<string, unknown>;
    expect(calledWith.search).toBe('newsletter');
  });
});

describe('FormsStore: setPage', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('updates page and triggers load', async () => {
    const store = new FormsStore();
    mockSuccessfulLoad();

    store.setPage(3);

    expect(store.page).toBe(3);
    await vi.waitFor(() => expect(mockedFetchForms).toHaveBeenCalled());
  });
});
