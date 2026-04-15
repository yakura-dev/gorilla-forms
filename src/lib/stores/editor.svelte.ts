import type { FormSchema, FormField } from '../types';
import { fetchForm, updateForm } from '../api';
import { getFieldDefinition } from '../field-definitions';

function generateFieldId(): string {
  const hex = Array.from(crypto.getRandomValues(new Uint8Array(4)))
    .map((b) => b.toString(16).padStart(2, '0'))
    .join('');
  return `field_${hex}`;
}

function deepClone<T>(obj: T): T {
  return JSON.parse(JSON.stringify(obj));
}

const MAX_HISTORY = 50;

export class EditorStore {
  formId = $state<number | null>(null);
  formTitle = $state('');
  formStatus = $state<string>('draft');
  schema = $state<FormSchema>({
    version: 1,
    title: '',
    fields: [],
    pages: [],
    conditionalLogic: [],
    notifications: [],
    confirmations: [],
  });
  settings = $state<Record<string, unknown>>({});

  selectedFieldId = $state<string | null>(null);
  showRevisions = $state(false);
  rightPanelTab = $state<'fields' | 'settings' | 'form-settings'>('fields');

  isLoading = $state(false);
  isSaving = $state(false);
  error = $state<string | null>(null);
  saveMessage = $state<string | null>(null);

  // Undo/redo
  private history = $state<string[]>([]);
  private historyIndex = $state(-1);
  private skipHistory = false;

  get isDirty(): boolean {
    if (this.historyIndex < 0 || this.history.length === 0) return false;
    return this.historyIndex !== 0;
  }

  get canUndo(): boolean {
    return this.historyIndex > 0;
  }

  get canRedo(): boolean {
    return this.historyIndex < this.history.length - 1;
  }

  get selectedField(): FormField | null {
    if (!this.selectedFieldId) return null;
    return this.schema.fields.find((f) => f.id === this.selectedFieldId) ?? null;
  }

  get fields(): FormField[] {
    return this.schema.fields;
  }

  // ── Load form ──

  async load(formId: number) {
    this.isLoading = true;
    this.error = null;
    this.formId = formId;

    try {
      const form = await fetchForm(formId);
      this.formTitle = form.title;
      this.formStatus = form.status;
      this.schema = form.schema;
      this.settings = form.settings;
      this.selectedFieldId = null;

      // Initialize history
      this.history = [JSON.stringify(this.schema)];
      this.historyIndex = 0;
    } catch (err: unknown) {
      this.error = err instanceof Error ? err.message : 'Failed to load form';
    } finally {
      this.isLoading = false;
    }
  }

  // ── Save form ──

  async save() {
    if (!this.formId) return;

    this.isSaving = true;
    this.error = null;
    this.saveMessage = null;

    try {
      await updateForm(this.formId, {
        title: this.formTitle,
        schema: this.schema as unknown as Partial<import('../types').Form>['schema'],
        settings: this.settings,
        status: this.formStatus,
      } as Partial<import('../types').Form>);

      this.saveMessage = 'Form saved.';

      // Reset history base to current state
      this.history = [JSON.stringify(this.schema)];
      this.historyIndex = 0;

      setTimeout(() => {
        this.saveMessage = null;
      }, 3000);
    } catch (err: unknown) {
      this.error = err instanceof Error ? err.message : 'Failed to save form';
    } finally {
      this.isSaving = false;
    }
  }

  // ── History ──

  private pushHistory() {
    if (this.skipHistory) return;

    const snapshot = JSON.stringify(this.schema);

    // Remove any redo history
    if (this.historyIndex < this.history.length - 1) {
      this.history = this.history.slice(0, this.historyIndex + 1);
    }

    this.history.push(snapshot);

    // Cap history size
    if (this.history.length > MAX_HISTORY) {
      this.history = this.history.slice(this.history.length - MAX_HISTORY);
    }

    this.historyIndex = this.history.length - 1;
  }

  undo() {
    if (!this.canUndo) return;
    this.historyIndex--;
    this.skipHistory = true;
    this.schema = JSON.parse(this.history[this.historyIndex]);
    this.skipHistory = false;

    // Deselect if selected field no longer exists
    if (this.selectedFieldId && !this.schema.fields.find((f) => f.id === this.selectedFieldId)) {
      this.selectedFieldId = null;
    }
  }

  redo() {
    if (!this.canRedo) return;
    this.historyIndex++;
    this.skipHistory = true;
    this.schema = JSON.parse(this.history[this.historyIndex]);
    this.skipHistory = false;

    // Deselect if selected field no longer exists in the restored schema
    if (this.selectedFieldId && !this.schema.fields.find((f) => f.id === this.selectedFieldId)) {
      this.selectedFieldId = null;
    }
  }

  // ── Field operations ──

  addField(type: string, index?: number) {
    const def = getFieldDefinition(type);
    if (!def) return;

    const field: FormField = {
      id: generateFieldId(),
      type: def.type,
      label: def.defaults.label as string,
      ...deepClone(def.defaults),
    };

    const fields = [...this.schema.fields];
    if (index !== undefined && index >= 0 && index <= fields.length) {
      fields.splice(index, 0, field);
    } else {
      fields.push(field);
    }

    this.schema = { ...this.schema, fields };
    this.selectedFieldId = field.id;
    this.rightPanelTab = 'settings';
    this.pushHistory();
  }

  removeField(id: string) {
    this.schema = {
      ...this.schema,
      fields: this.schema.fields.filter((f) => f.id !== id),
    };

    if (this.selectedFieldId === id) {
      this.selectedFieldId = null;
    }

    this.pushHistory();
  }

  duplicateField(id: string) {
    const field = this.schema.fields.find((f) => f.id === id);
    if (!field) return;

    const copy: FormField = {
      ...deepClone(field),
      id: generateFieldId(),
      label: `${field.label} (Copy)`,
    };

    const index = this.schema.fields.findIndex((f) => f.id === id);
    const fields = [...this.schema.fields];
    fields.splice(index + 1, 0, copy);

    this.schema = { ...this.schema, fields };
    this.selectedFieldId = copy.id;
    this.pushHistory();
  }

  moveField(id: string, newIndex: number) {
    const fields = [...this.schema.fields];
    const oldIndex = fields.findIndex((f) => f.id === id);
    if (oldIndex === -1 || oldIndex === newIndex) return;

    const [field] = fields.splice(oldIndex, 1);
    fields.splice(newIndex > oldIndex ? newIndex - 1 : newIndex, 0, field);

    this.schema = { ...this.schema, fields };
    this.pushHistory();
  }

  updateField(id: string, changes: Partial<FormField>) {
    this.schema = {
      ...this.schema,
      fields: this.schema.fields.map((f) => (f.id === id ? { ...f, ...changes } : f)),
    };
    this.pushHistory();
  }

  selectField(id: string | null) {
    this.selectedFieldId = id;
    if (id) {
      this.rightPanelTab = 'settings';
    }
  }

  updateSettings(changes: Record<string, unknown>) {
    this.settings = { ...this.settings, ...changes };
  }
}

export const editorStore = new EditorStore();
