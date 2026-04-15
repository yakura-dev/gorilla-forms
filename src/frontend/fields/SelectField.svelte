<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';
  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();
  const error = $derived(formState.errors[field.id]);
  const options = $derived((field.options as Array<{ label: string; value: string }>) ?? []);
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <label class="gf-label" for="gf-{field.id}"
    >{field.label}{#if field.required}<span class="gf-required">(Required)</span>{/if}</label
  >
  <select
    id="gf-{field.id}"
    class="gf-select"
    class:is-error={!!error}
    onchange={(e) => formState.setValue(field.id, (e.target as HTMLSelectElement).value)}
    aria-required={field.required ?? false}
    aria-invalid={!!error}
    aria-describedby={error ? `gf-err-${field.id}` : undefined}
  >
    <option value="">{field.placeholder || 'Select...'}</option>
    {#each options as opt (opt.value)}
      <option value={opt.value} selected={formState.values[field.id] === opt.value}
        >{opt.label}</option
      >
    {/each}
  </select>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>
