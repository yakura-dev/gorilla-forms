/**
 * EntriesStore tests.
 *
 * Tests the entries store's load, pagination, filtering,
 * delete, star, and error handling.
 */
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('../api', () => ({
  fetchEntries: vi.fn(),
  fetchForm: vi.fn(),
  deleteEntry: vi.fn(),
  updateEntry: vi.fn(),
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

import { EntriesStore } from '../stores/entries.svelte';
import { fetchEntries, fetchForm, deleteEntry, updateEntry } from '../api';

const mockedFetchEntries = vi.mocked(fetchEntries);
const mockedFetchForm = vi.mocked(fetchForm);
const mockedDeleteEntry = vi.mocked(deleteEntry);
const mockedUpdateEntry = vi.mocked(updateEntry);

const MOCK_FORM: any = {
  id: 1,
  title: 'Contact Form',
  slug: 'contact-form',
  status: 'published',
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
  entry_count: 3,
  created_by: 1,
  created_at: '2024-01-01',
  updated_at: '2024-01-01',
};

const MOCK_ENTRY_1 = {
  id: 10,
  form_id: 1,
  status: 'active',
  is_read: false,
  is_starred: false,
  ip_address: '127.0.0.1',
  user_agent: 'test',
  user_id: 0,
  source_url: 'http://localhost',
  created_at: '2024-01-01',
  updated_at: '2024-01-01',
  fields: { name: 'Alice' },
};

const MOCK_ENTRY_2 = {
  ...MOCK_ENTRY_1,
  id: 11,
  fields: { name: 'Bob' },
};

function mockSuccessfulEntriesLoad() {
  mockedFetchEntries.mockResolvedValueOnce({
    items: [MOCK_ENTRY_1, MOCK_ENTRY_2] as any,
    total: 2,
    total_pages: 1,
    page: 1,
    per_page: 20,
  });
}

describe('EntriesStore: initial state', () => {
  it('starts with empty entries array', () => {
    const store = new EntriesStore();
    expect(store.entries).toEqual([]);
  });

  it('starts with null form', () => {
    const store = new EntriesStore();
    expect(store.form).toBeNull();
  });

  it('starts with zero formId', () => {
    const store = new EntriesStore();
    expect(store.formId).toBe(0);
  });

  it('starts with default pagination', () => {
    const store = new EntriesStore();
    expect(store.total).toBe(0);
    expect(store.totalPages).toBe(0);
    expect(store.page).toBe(1);
    expect(store.perPage).toBe(20);
  });

  it('starts with empty status filter', () => {
    const store = new EntriesStore();
    expect(store.status).toBe('');
  });

  it('starts with isLoading false and no error', () => {
    const store = new EntriesStore();
    expect(store.isLoading).toBe(false);
    expect(store.error).toBeNull();
  });
});

describe('EntriesStore: loadForm', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('fetches and stores form', async () => {
    const store = new EntriesStore();
    mockedFetchForm.mockResolvedValueOnce(MOCK_FORM);

    await store.loadForm(1);

    expect(store.formId).toBe(1);
    expect(store.form).toEqual(MOCK_FORM);
  });

  it('sets form to null on fetch error', async () => {
    const store = new EntriesStore();
    mockedFetchForm.mockRejectedValueOnce(new Error('Not found'));

    await store.loadForm(999);

    expect(store.formId).toBe(999);
    expect(store.form).toBeNull();
  });
});

describe('EntriesStore: load', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('returns early if no formId provided and none stored', async () => {
    const store = new EntriesStore();

    await store.load();

    expect(mockedFetchEntries).not.toHaveBeenCalled();
    expect(store.isLoading).toBe(false);
  });

  it('fetches entries for given formId', async () => {
    const store = new EntriesStore();
    mockedFetchForm.mockResolvedValueOnce(MOCK_FORM);
    mockSuccessfulEntriesLoad();

    await store.load(1);

    expect(store.entries).toHaveLength(2);
    expect(store.total).toBe(2);
    expect(store.totalPages).toBe(1);
    expect(store.page).toBe(1);
    expect(store.formId).toBe(1);
  });

  it('uses stored formId when no argument', async () => {
    const store = new EntriesStore();
    store.formId = 1;
    // Pre-set the form so it doesn't need to re-fetch
    store.form = MOCK_FORM;
    mockSuccessfulEntriesLoad();

    await store.load();

    expect(mockedFetchEntries).toHaveBeenCalledWith(1, expect.any(Object));
  });

  it('fetches form if not already loaded', async () => {
    const store = new EntriesStore();
    mockedFetchForm.mockResolvedValueOnce(MOCK_FORM);
    mockSuccessfulEntriesLoad();

    await store.load(1);

    expect(mockedFetchForm).toHaveBeenCalledWith(1);
  });

  it('skips form fetch if already loaded for same id', async () => {
    const store = new EntriesStore();
    store.form = MOCK_FORM;
    store.formId = 1;
    mockSuccessfulEntriesLoad();

    await store.load(1);

    expect(mockedFetchForm).not.toHaveBeenCalled();
  });

  it('re-fetches form when switching to different formId', async () => {
    const store = new EntriesStore();
    store.form = MOCK_FORM;
    store.formId = 1;
    const otherForm = { ...MOCK_FORM, id: 2 };
    mockedFetchForm.mockResolvedValueOnce(otherForm);
    mockSuccessfulEntriesLoad();

    await store.load(2);

    expect(mockedFetchForm).toHaveBeenCalledWith(2);
  });

  it('sets isLoading to false after load completes', async () => {
    const store = new EntriesStore();
    mockedFetchForm.mockResolvedValueOnce(MOCK_FORM);
    mockSuccessfulEntriesLoad();

    await store.load(1);

    expect(store.isLoading).toBe(false);
  });

  it('clears error on load start', async () => {
    const store = new EntriesStore();
    store.error = 'old error';
    mockedFetchForm.mockResolvedValueOnce(MOCK_FORM);
    mockSuccessfulEntriesLoad();

    await store.load(1);

    expect(store.error).toBeNull();
  });

  it('handles API error on entries fetch', async () => {
    const store = new EntriesStore();
    mockedFetchForm.mockResolvedValueOnce(MOCK_FORM);
    mockedFetchEntries.mockRejectedValueOnce(new Error('Server error'));

    await store.load(1);

    expect(store.error).toBe('Server error');
    expect(store.isLoading).toBe(false);
  });

  it('handles non-Error thrown values', async () => {
    const store = new EntriesStore();
    mockedFetchForm.mockResolvedValueOnce(MOCK_FORM);
    mockedFetchEntries.mockRejectedValueOnce('string error');

    await store.load(1);

    expect(store.error).toBe('Failed to load entries');
    expect(store.isLoading).toBe(false);
  });

  it('passes status filter to API params', async () => {
    const store = new EntriesStore();
    store.form = MOCK_FORM;
    store.formId = 1;
    store.status = 'spam';
    mockSuccessfulEntriesLoad();

    await store.load(1);

    expect(mockedFetchEntries).toHaveBeenCalledWith(1, expect.objectContaining({ status: 'spam' }));
  });

  it('omits empty status from params', async () => {
    const store = new EntriesStore();
    store.form = MOCK_FORM;
    store.formId = 1;
    mockSuccessfulEntriesLoad();

    await store.load(1);

    const calledWith = mockedFetchEntries.mock.calls[0][1] as Record<string, unknown>;
    expect(calledWith.status).toBeUndefined();
  });
});

describe('EntriesStore: deleteEntry', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('calls API delete then reloads entries', async () => {
    const store = new EntriesStore();
    store.formId = 1;
    store.form = MOCK_FORM;
    mockedDeleteEntry.mockResolvedValueOnce({ deleted: true, id: 10 });
    mockSuccessfulEntriesLoad();

    await store.deleteEntry(10);

    expect(mockedDeleteEntry).toHaveBeenCalledWith(1, 10);
    expect(mockedFetchEntries).toHaveBeenCalled();
  });

  it('sets error on delete failure', async () => {
    const store = new EntriesStore();
    store.formId = 1;
    mockedDeleteEntry.mockRejectedValueOnce(new Error('Forbidden'));

    await store.deleteEntry(10);

    expect(store.error).toBe('Forbidden');
  });

  it('sets generic error on non-Error delete failure', async () => {
    const store = new EntriesStore();
    store.formId = 1;
    mockedDeleteEntry.mockRejectedValueOnce(null);

    await store.deleteEntry(10);

    expect(store.error).toBe('Failed to delete entry');
  });
});

describe('EntriesStore: starEntry', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('calls updateEntry and updates local state', async () => {
    const store = new EntriesStore();
    store.formId = 1;
    store.entries = [{ ...MOCK_ENTRY_1 }, { ...MOCK_ENTRY_2 }] as any;
    mockedUpdateEntry.mockResolvedValueOnce({ ...MOCK_ENTRY_1, is_starred: true } as any);

    await store.starEntry(10, true);

    expect(mockedUpdateEntry).toHaveBeenCalledWith(1, 10, { is_starred: true });
    expect(store.entries[0].is_starred).toBe(true);
    // Other entry unchanged
    expect(store.entries[1].is_starred).toBe(false);
  });

  it('un-stars an entry', async () => {
    const store = new EntriesStore();
    store.formId = 1;
    store.entries = [{ ...MOCK_ENTRY_1, is_starred: true }] as any;
    mockedUpdateEntry.mockResolvedValueOnce({ ...MOCK_ENTRY_1, is_starred: false } as any);

    await store.starEntry(10, false);

    expect(store.entries[0].is_starred).toBe(false);
  });

  it('silently handles star API failure', async () => {
    const store = new EntriesStore();
    store.formId = 1;
    store.entries = [{ ...MOCK_ENTRY_1 }] as any;
    mockedUpdateEntry.mockRejectedValueOnce(new Error('fail'));

    await store.starEntry(10, true);

    // No error set, entry unchanged
    expect(store.error).toBeNull();
    expect(store.entries[0].is_starred).toBe(false);
  });
});

describe('EntriesStore: setStatus', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('updates status, resets page, and triggers load', async () => {
    const store = new EntriesStore();
    store.formId = 1;
    store.form = MOCK_FORM;
    store.page = 5;
    mockSuccessfulEntriesLoad();

    store.setStatus('trash');

    expect(store.status).toBe('trash');
    expect(store.page).toBe(1);
    await vi.waitFor(() => expect(mockedFetchEntries).toHaveBeenCalled());
  });
});

describe('EntriesStore: setPage', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('updates page and triggers load', async () => {
    const store = new EntriesStore();
    store.formId = 1;
    store.form = MOCK_FORM;
    mockSuccessfulEntriesLoad();

    store.setPage(2);

    expect(store.page).toBe(2);
    await vi.waitFor(() => expect(mockedFetchEntries).toHaveBeenCalled());
  });
});
