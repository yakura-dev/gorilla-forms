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

<fieldset
  class="gf-field"
  id="gf-field-{field.id}"
  aria-describedby={error ? `gf-err-${field.id}` : undefined}
>
  <legend class="gf-label"
    >{field.label}{#if field.required}<span class="gf-required">(Required)</span>{/if}</legend
  >
  <div class="gf-choices">
    {#each options as opt (opt.value)}
      <label class="gf-choice">
        <input
          type="radio"
          name={field.id}
          value={opt.value}
          checked={formState.values[field.id] === opt.value}
          onchange={() => formState.setValue(field.id, opt.value)}
        />
        {opt.label}
      </label>
    {/each}
  </div>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</fieldset>
