<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';

  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();

  const error = $derived(formState.errors[field.id]);
  const rows = $derived((field.matrixRows as Array<{ label: string; value: string }>) ?? []);
  const columns = $derived((field.matrixColumns as Array<{ label: string; value: string }>) ?? []);
  const inputType = $derived((field.inputType as 'radio' | 'checkbox') ?? 'radio');
  const value = $derived((formState.values[field.id] as Record<string, string | string[]>) ?? {});

  function isChecked(rowValue: string, colValue: string): boolean {
    const rowVal = value[rowValue];
    if (inputType === 'radio') {
      return rowVal === colValue;
    }
    return Array.isArray(rowVal) && rowVal.includes(colValue);
  }

  function handleChange(rowValue: string, colValue: string, e: Event) {
    const next = { ...value };

    if (inputType === 'radio') {
      next[rowValue] = colValue;
    } else {
      const current = Array.isArray(next[rowValue]) ? [...(next[rowValue] as string[])] : [];
      const checked = (e.target as HTMLInputElement).checked;
      if (checked) {
        current.push(colValue);
      } else {
        const idx = current.indexOf(colValue);
        if (idx >= 0) current.splice(idx, 1);
      }
      next[rowValue] = current;
    }

    formState.setValue(field.id, next);
  }
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <!-- svelte-ignore a11y_label_has_associated_control -->
  <label class="gf-label" id="gf-label-{field.id}">
    {field.label}
    {#if field.required}<span class="gf-required">(Required)</span>{/if}
  </label>
  <div class="gf-matrix">
    <table class="gf-matrix__table" aria-labelledby="gf-label-{field.id}">
      <thead>
        <tr>
          <th></th>
          {#each columns as col (col.value)}
            <th>{col.label}</th>
          {/each}
        </tr>
      </thead>
      <tbody>
        {#each rows as row (row.value)}
          <tr>
            <td class="gf-matrix__row-label">{row.label}</td>
            {#each columns as col (col.value)}
              <td class="gf-matrix__cell">
                <input
                  type={inputType}
                  name="gf-matrix-{field.id}-{row.value}"
                  value={col.value}
                  checked={isChecked(row.value, col.value)}
                  onchange={(e) => handleChange(row.value, col.value, e)}
                />
              </td>
            {/each}
          </tr>
        {/each}
      </tbody>
    </table>
  </div>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>

<style>
  .gf-matrix__table {
    width: 100%;
    border-collapse: collapse;
  }
  .gf-matrix__table th,
  .gf-matrix__table td {
    border: 1px solid;
    border-color: inherit;
    padding: 8px 12px;
    text-align: center;
  }
  .gf-matrix__table th {
    font-weight: 600;
    font-size: 0.8125em;
  }
  .gf-matrix__row-label {
    text-align: left !important;
    font-weight: 500;
  }
  .gf-matrix__cell {
    vertical-align: middle;
  }
  .gf-matrix__cell input {
    margin: 0;
    cursor: pointer;
  }

  @media (max-width: 600px) {
    .gf-matrix__table,
    .gf-matrix__table thead,
    .gf-matrix__table tbody,
    .gf-matrix__table tr,
    .gf-matrix__table th,
    .gf-matrix__table td {
      display: block;
    }
    .gf-matrix__table thead {
      display: none;
    }
    .gf-matrix__table tr {
      margin-bottom: 12px;
      border: 1px solid;
      border-color: inherit;
      overflow: hidden;
    }
    .gf-matrix__row-label {
      font-weight: 600;
    }
    .gf-matrix__cell {
      display: flex;
      align-items: center;
      gap: 8px;
      text-align: left !important;
      border: none;
      border-top: 1px solid;
      border-color: inherit;
    }
  }
</style>
