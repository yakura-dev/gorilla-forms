<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';
  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();
  const error = $derived(formState.errors[field.id]);
</script>

<div class="gf-field" class:is-hidden={false} id="gf-field-{field.id}">
  <label class="gf-label" for="gf-{field.id}">
    {field.label}
    {#if field.required}<span class="gf-required">(Required)</span>{/if}
  </label>
  <input
    id="gf-{field.id}"
    type="text"
    class="gf-input"
    class:is-error={!!error}
    value={formState.values[field.id] ?? ''}
    oninput={(e) => formState.setValue(field.id, (e.target as HTMLInputElement).value)}
    placeholder={field.placeholder ?? ''}
    aria-required={field.required ?? false}
    aria-invalid={!!error}
    aria-describedby={error ? `gf-err-${field.id}` : undefined}
  />
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>
