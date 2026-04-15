<script lang="ts">
  import { onMount } from 'svelte';
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';
  import FieldRenderer from '../FieldRenderer.svelte';

  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();

  const error = $derived(formState.errors[field.id]);
  const subFields = $derived((field.fields as FormField[]) ?? []);
  const minRows = $derived((field.minRows as number) ?? 1);
  const maxRows = $derived((field.maxRows as number) ?? 10);
  const addLabel = $derived((field.addLabel as string) ?? 'Add Row');

  let rows = $state<Array<Record<string, unknown>>>([]);

  onMount(() => {
    const current = formState.values[field.id] as Array<Record<string, unknown>> | undefined;
    if (Array.isArray(current) && current.length > 0) {
      rows = current.map((r) => ({ ...r }));
    } else {
      rows = Array.from({ length: Math.max(1, minRows) }, () => ({}));
      syncToFormState();
    }
  });

  function syncToFormState() {
    formState.setValue(
      field.id,
      rows.map((r) => ({ ...r })),
    );
  }

  function addRow() {
    if (rows.length >= maxRows) return;
    rows = [...rows, {}];
    syncToFormState();
  }

  function removeRow(index: number) {
    if (rows.length <= minRows) return;
    rows = rows.filter((_, i) => i !== index);
    syncToFormState();
  }

  function createRowProxy(rowIndex: number): FormState {
    const proxy = {
      values: new Proxy({} as Record<string, unknown>, {
        get(_target, prop: string) {
          return rows[rowIndex]?.[prop] ?? '';
        },
      }),
      errors: {} as Record<string, string>,
      touched: new Set<string>(),
      isSubmitting: false,
      isSubmitted: false,
      confirmationHtml: '',
      submitError: null,
      loadedAt: Date.now(),
      get hasErrors() {
        return Object.keys(proxy.errors).length > 0;
      },
      setValue(fieldId: string, value: unknown) {
        if (rows[rowIndex]) {
          rows[rowIndex] = { ...rows[rowIndex], [fieldId]: value };
          rows = [...rows];
          syncToFormState();
        }
      },
      setError(fieldId: string, message: string) {
        proxy.errors = { ...proxy.errors, [fieldId]: message };
      },
      validate() {
        return true;
      },
      validateField() {
        return true;
      },
    } as unknown as FormState;
    return proxy;
  }
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <!-- svelte-ignore a11y_label_has_associated_control -->
  <label class="gf-label" id="gf-label-{field.id}">
    {field.label}
    {#if field.required}<span class="gf-required">(Required)</span>{/if}
  </label>
  <div class="gf-repeater" role="group" aria-labelledby="gf-label-{field.id}">
    {#each rows as _row, rowIndex (rowIndex)}
      <div class="gf-repeater__row">
        <div class="gf-repeater__row-header">
          <span class="gf-repeater__row-num">#{rowIndex + 1}</span>
          {#if rows.length > minRows}
            <button type="button" class="gf-repeater__remove" onclick={() => removeRow(rowIndex)}
              >&times;</button
            >
          {/if}
        </div>
        <div class="gf-repeater__row-fields">
          {#each subFields as subField (subField.id)}
            <FieldRenderer field={subField} formState={createRowProxy(rowIndex)} />
          {/each}
        </div>
      </div>
    {/each}
    {#if rows.length < maxRows}
      <button type="button" class="gf-repeater__add" onclick={addRow}>+ {addLabel}</button>
    {/if}
  </div>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>

<style>
  .gf-repeater__row {
    border: 1px solid;
    border-color: inherit;
    padding: 16px;
    margin-bottom: 12px;
    background: rgba(128, 128, 128, 0.03);
  }
  .gf-repeater__row-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
  }
  .gf-repeater__row-num {
    font-weight: 600;
    font-size: 0.8125em;
    opacity: 0.65;
  }
  .gf-repeater__remove {
    background: none;
    border: none;
    font-size: 1.125em;
    opacity: 0.45;
    cursor: pointer;
    padding: 0 4px;
  }
  .gf-repeater__remove:hover {
    color: #ef4444;
    opacity: 1;
  }
  .gf-repeater__add {
    display: block;
    width: 100%;
    padding: 10px;
    border: 2px dashed rgba(128, 128, 128, 0.35);
    cursor: pointer;
    opacity: 0.65;
    font-size: inherit;
    font-family: inherit;
    background: none;
    transition: opacity 0.15s;
  }
  .gf-repeater__add:hover {
    opacity: 0.9;
  }
</style>
