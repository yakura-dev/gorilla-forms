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

<div class="gf-field" id="gf-field-{field.id}">
  <label class="gf-label" for="gf-{field.id}">
    {field.label}
    {#if field.required}<span class="gf-required">(Required)</span>{/if}
  </label>
  <textarea
    id="gf-{field.id}"
    class="gf-textarea"
    class:is-error={!!error}
    value={(formState.values[field.id] as string) ?? ''}
    oninput={(e) => formState.setValue(field.id, (e.target as HTMLTextAreaElement).value)}
    placeholder={field.placeholder ?? ''}
    rows={(field.rows as number) ?? 4}
    aria-required={field.required ?? false}
    aria-invalid={!!error}
    aria-describedby={error ? `gf-err-${field.id}` : undefined}
  ></textarea>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-${field.id}" role="alert">{error}</p>{/if}
</div>
