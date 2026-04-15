/**
 * EditorStore tests.
 *
 * Tests the editor store's field operations, undo/redo, and pure utilities.
 * Svelte 5 runes ($state) work in the vitest environment with vite-plugin-svelte.
 */
import { describe, it, expect, vi, beforeEach } from 'vitest';

// Mock the api module before importing EditorStore
vi.mock('../api', () => ({
  fetchForm: vi.fn(),
  updateForm: vi.fn(),
  parseWPContext: () => ({
    restUrl: 'http://localhost/wp-json/test/v1/',
    nonce: 'test-nonce',
    siteName: 'Test Site',
    adminUrl: 'http://localhost/wp-admin/',
    version: '0.1.0',
    currentPage: '',
  }),
  wp: {
    restUrl: 'http://localhost/wp-json/test/v1/',
    nonce: 'test-nonce',
    siteName: 'Test Site',
    adminUrl: 'http://localhost/wp-admin/',
    version: '0.1.0',
    currentPage: '',
  },
}));

import { EditorStore } from '../stores/editor.svelte';
import { fetchForm, updateForm } from '../api';

const mockedFetchForm = vi.mocked(fetchForm);
const mockedUpdateForm = vi.mocked(updateForm);

const EMPTY_FORM_MOCK = {
  id: 1,
  title: 'Test Form',
  slug: 'test-form',
  status: 'draft',
  schema: {
    version: 1,
    title: 'Test Form',
    fields: [],
    pages: [],
    conditionalLogic: [],
    notifications: [],
    confirmations: [],
  },
  settings: {},
  version: 1,
  entry_count: 0,
  created_by: 1,
  created_at: '2024-01-01',
  updated_at: '2024-01-01',
};

/** Create a store with properly initialised history via load(). */
async function makeEmptyStore(): Promise<EditorStore> {
  const store = new EditorStore();
  mockedFetchForm.mockResolvedValueOnce({ ...EMPTY_FORM_MOCK } as any);
  await store.load(1);
  return store;
}

describe('EditorStore: initial state', () => {
  it('starts with null formId', () => {
    const store = new EditorStore();
    expect(store.formId).toBeNull();
  });

  it('starts with empty fields', () => {
    const store = new EditorStore();
    expect(store.fields).toEqual([]);
  });

  it('starts with no selection', () => {
    const store = new EditorStore();
    expect(store.selectedFieldId).toBeNull();
    expect(store.selectedField).toBeNull();
  });

  it('isLoading and isSaving are false', () => {
    const store = new EditorStore();
    expect(store.isLoading).toBe(false);
    expect(store.isSaving).toBe(false);
  });
});

describe('EditorStore: addField', () => {
  let store: EditorStore;

  beforeEach(async () => {
    store = await makeEmptyStore();
  });

  it('adds a text field', () => {
    store.addField('text');
    expect(store.fields.length).toBe(1);
    expect(store.fields[0].type).toBe('text');
    expect(store.fields[0].label).toBe('Text');
  });

  it('generates a unique field ID', () => {
    store.addField('text');
    expect(store.fields[0].id).toMatch(/^field_[0-9a-f]{8}$/);
  });

  it('auto-selects the added field', () => {
    store.addField('text');
    expect(store.selectedFieldId).toBe(store.fields[0].id);
  });

  it('switches right panel to settings', () => {
    store.addField('text');
    expect(store.rightPanelTab).toBe('settings');
  });

  it('adds field at specific index', () => {
    store.addField('text');
    store.addField('email');
    store.addField('number', 1); // insert between text and email
    expect(store.fields[0].type).toBe('text');
    expect(store.fields[1].type).toBe('number');
    expect(store.fields[2].type).toBe('email');
  });

  it('does nothing for unknown field type', () => {
    store.addField('nonexistent_type');
    expect(store.fields.length).toBe(0);
  });

  it('applies default values from definition', () => {
    store.addField('rating');
    const field = store.fields[0];
    expect(field.count).toBe(5);
    expect(field.iconType).toBe('star');
    expect(field.allowHalf).toBe(false);
  });
});

describe('EditorStore: removeField', () => {
  let store: EditorStore;

  beforeEach(async () => {
    store = await makeEmptyStore();
    store.addField('text');
    store.addField('email');
    store.addField('number');
  });

  it('removes a field by id', () => {
    const id = store.fields[1].id;
    store.removeField(id);
    expect(store.fields.length).toBe(2);
    expect(store.fields.find((f) => f.id === id)).toBeUndefined();
  });

  it('deselects the removed field', () => {
    const id = store.fields[1].id;
    store.selectField(id);
    store.removeField(id);
    expect(store.selectedFieldId).toBeNull();
  });

  it('does not deselect a different field', () => {
    const firstId = store.fields[0].id;
    const secondId = store.fields[1].id;
    store.selectField(firstId);
    store.removeField(secondId);
    expect(store.selectedFieldId).toBe(firstId);
  });
});

describe('EditorStore: moveField', () => {
  let store: EditorStore;

  beforeEach(async () => {
    store = await makeEmptyStore();
    store.addField('text');
    store.addField('email');
    store.addField('number');
  });

  it('moves field from index 0 to index 2', () => {
    const id = store.fields[0].id;
    const types = () => store.fields.map((f) => f.type);
    expect(types()).toEqual(['text', 'email', 'number']);
    store.moveField(id, 2);
    // After moving field at 0 forward to 2:
    // splice removes at 0, then inserts at newIndex-1=1 because newIndex > oldIndex
    expect(types()).toEqual(['email', 'text', 'number']);
  });

  it('moves field from last to first', () => {
    const id = store.fields[2].id;
    store.moveField(id, 0);
    expect(store.fields[0].type).toBe('number');
  });

  it('no-op when moving to same position', () => {
    const id = store.fields[1].id;
    const before = store.fields.map((f) => f.id);
    store.moveField(id, 1);
    expect(store.fields.map((f) => f.id)).toEqual(before);
  });

  it('no-op for nonexistent field id', () => {
    const before = store.fields.map((f) => f.id);
    store.moveField('nonexistent', 0);
    expect(store.fields.map((f) => f.id)).toEqual(before);
  });
});

describe('EditorStore: updateField', () => {
  let store: EditorStore;

  beforeEach(async () => {
    store = await makeEmptyStore();
    store.addField('text');
  });

  it('updates a field property', () => {
    const id = store.fields[0].id;
    store.updateField(id, { label: 'Full Name' });
    expect(store.fields[0].label).toBe('Full Name');
  });

  it('updates multiple properties', () => {
    const id = store.fields[0].id;
    store.updateField(id, { label: 'Updated', placeholder: 'Enter...' });
    expect(store.fields[0].label).toBe('Updated');
    expect(store.fields[0].placeholder).toBe('Enter...');
  });

  it('preserves other properties', () => {
    const id = store.fields[0].id;
    const originalType = store.fields[0].type;
    store.updateField(id, { label: 'Changed' });
    expect(store.fields[0].type).toBe(originalType);
    expect(store.fields[0].id).toBe(id);
  });
});

describe('EditorStore: duplicateField', () => {
  let store: EditorStore;

  beforeEach(async () => {
    store = await makeEmptyStore();
    store.addField('text');
    store.updateField(store.fields[0].id, { label: 'Original' });
  });

  it('duplicates a field', () => {
    const id = store.fields[0].id;
    store.duplicateField(id);
    expect(store.fields.length).toBe(2);
  });

  it('copy has a different id', () => {
    const id = store.fields[0].id;
    store.duplicateField(id);
    expect(store.fields[1].id).not.toBe(id);
  });

  it('copy label has " (Copy)" suffix', () => {
    const id = store.fields[0].id;
    store.duplicateField(id);
    expect(store.fields[1].label).toBe('Original (Copy)');
  });

  it('copy is inserted after the original', () => {
    store.addField('email');
    const textId = store.fields[0].id;
    store.duplicateField(textId);
    expect(store.fields[0].type).toBe('text');
    expect(store.fields[1].type).toBe('text');
    expect(store.fields[2].type).toBe('email');
  });

  it('selects the duplicated field', () => {
    const id = store.fields[0].id;
    store.duplicateField(id);
    expect(store.selectedFieldId).toBe(store.fields[1].id);
  });
});

describe('EditorStore: selectField', () => {
  let store: EditorStore;

  beforeEach(async () => {
    store = await makeEmptyStore();
    store.addField('text');
    store.addField('email');
  });

  it('selects a field by id', () => {
    const id = store.fields[1].id;
    store.selectField(id);
    expect(store.selectedFieldId).toBe(id);
    expect(store.selectedField).toBeDefined();
    expect(store.selectedField!.type).toBe('email');
  });

  it('deselects when passing null', () => {
    store.selectField(store.fields[0].id);
    store.selectField(null);
    expect(store.selectedFieldId).toBeNull();
    expect(store.selectedField).toBeNull();
  });

  it('switches to settings tab on select', () => {
    store.rightPanelTab = 'fields';
    store.selectField(store.fields[0].id);
    expect(store.rightPanelTab).toBe('settings');
  });
});

describe('EditorStore: undo / redo', () => {
  let store: EditorStore;

  beforeEach(async () => {
    store = await makeEmptyStore();
  });

  it('canUndo is false initially (after load)', () => {
    expect(store.canUndo).toBe(false);
  });

  it('canRedo is false initially', () => {
    expect(store.canRedo).toBe(false);
  });

  it('canUndo becomes true after adding a field', () => {
    store.addField('text');
    expect(store.canUndo).toBe(true);
  });

  it('undo reverts add field', () => {
    store.addField('text');
    expect(store.fields.length).toBe(1);
    store.undo();
    expect(store.fields.length).toBe(0);
  });

  it('redo re-applies after undo', () => {
    store.addField('text');
    store.undo();
    expect(store.fields.length).toBe(0);
    store.redo();
    expect(store.fields.length).toBe(1);
  });

  it('multiple undo steps', () => {
    store.addField('text');
    store.addField('email');
    store.addField('number');
    expect(store.fields.length).toBe(3);

    store.undo();
    expect(store.fields.length).toBe(2);

    store.undo();
    expect(store.fields.length).toBe(1);

    store.undo();
    expect(store.fields.length).toBe(0);
  });

  it('undo deselects if selected field is removed', () => {
    store.addField('text');
    const id = store.fields[0].id;
    store.selectField(id);
    store.undo();
    expect(store.selectedFieldId).toBeNull();
  });

  it('new action after undo clears redo history', () => {
    store.addField('text');
    store.addField('email');
    store.undo();
    expect(store.canRedo).toBe(true);

    store.addField('number');
    expect(store.canRedo).toBe(false);
  });

  it('undo is no-op when nothing to undo', () => {
    store.undo();
    expect(store.fields.length).toBe(0);
  });

  it('redo is no-op when nothing to redo', () => {
    store.redo();
    expect(store.fields.length).toBe(0);
  });
});

describe('EditorStore: load', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('loads form from API', async () => {
    const store = new EditorStore();
    const mockForm = {
      id: 1,
      title: 'Contact Form',
      slug: 'contact-form',
      status: 'published',
      schema: {
        version: 1,
        title: 'Contact Form',
        fields: [{ id: 'field_abc', type: 'text', label: 'Name' }],
        pages: [],
        conditionalLogic: [],
        notifications: [],
        confirmations: [],
      },
      settings: { theme: 'light' },
      version: 1,
      entry_count: 0,
      created_by: 1,
      created_at: '2024-01-01',
      updated_at: '2024-01-01',
    };
    mockedFetchForm.mockResolvedValueOnce(mockForm as any);

    await store.load(1);

    expect(store.formId).toBe(1);
    expect(store.formTitle).toBe('Contact Form');
    expect(store.fields.length).toBe(1);
    expect(store.fields[0].label).toBe('Name');
    expect(store.isLoading).toBe(false);
    expect(store.error).toBeNull();
  });

  it('handles load error', async () => {
    const store = new EditorStore();
    mockedFetchForm.mockRejectedValueOnce(new Error('Not found'));

    await store.load(999);

    expect(store.error).toBe('Not found');
    expect(store.isLoading).toBe(false);
  });
});

describe('EditorStore: save', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('calls updateForm with current data', async () => {
    const store = await makeEmptyStore();
    store.formTitle = 'My Form';
    store.formStatus = 'published';
    mockedUpdateForm.mockResolvedValueOnce({} as any);

    await store.save();

    expect(mockedUpdateForm).toHaveBeenCalledWith(
      1,
      expect.objectContaining({
        title: 'My Form',
        status: 'published',
      }),
    );
    expect(store.isSaving).toBe(false);
  });

  it('does nothing when formId is null', async () => {
    const store = new EditorStore();
    await store.save();
    expect(mockedUpdateForm).not.toHaveBeenCalled();
  });

  it('handles save error', async () => {
    const store = await makeEmptyStore();
    mockedUpdateForm.mockRejectedValueOnce(new Error('Save failed'));

    await store.save();

    expect(store.error).toBe('Save failed');
    expect(store.isSaving).toBe(false);
  });
});

// ────────────────────────────────────────────────────────
// Pure utility functions extracted from editor store
// ────────────────────────────────────────────────────────

describe('Pure utilities: deepClone (via field operations)', () => {
  it('add field defaults are deeply cloned (not shared references)', async () => {
    const store = await makeEmptyStore();
    store.addField('select');
    store.addField('select');

    const options1 = store.fields[0].options;
    const options2 = store.fields[1].options;

    // Modifying one should not affect the other
    expect(options1).toEqual(options2);
    expect(options1).not.toBe(options2);
  });
});

describe('Pure utilities: generateFieldId (via addField)', () => {
  it('generates unique IDs across multiple adds', async () => {
    const store = await makeEmptyStore();
    const ids = new Set<string>();
    for (let i = 0; i < 20; i++) {
      store.addField('text');
    }
    store.fields.forEach((f) => ids.add(f.id));
    expect(ids.size).toBe(20);
  });

  it('ID format is field_ followed by 8 hex chars', async () => {
    const store = await makeEmptyStore();
    store.addField('text');
    expect(store.fields[0].id).toMatch(/^field_[0-9a-f]{8}$/);
  });
});
