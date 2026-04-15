<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';
  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();
  const error = $derived(formState.errors[field.id]);
  const value = $derived(
    (formState.values[field.id] as Record<string, string>) ?? { first: '', last: '' },
  );

  function update(part: string, val: string) {
    formState.setValue(field.id, { ...value, [part]: val });
  }
</script>

<fieldset class="gf-field" id="gf-field-{field.id}">
  <legend class="gf-label"
    >{field.label}{#if field.required}<span class="gf-required">(Required)</span>{/if}</legend
  >
  <div class="gf-multi-row gf-multi-row--2">
    <div class="gf-sub-field">
      <input
        type="text"
        class="gf-input"
        class:is-error={!!error}
        value={value.first ?? ''}
        oninput={(e) => update('first', (e.target as HTMLInputElement).value)}
        aria-label="First name"
      />
      <span class="gf-sub-label">First</span>
    </div>
    <div class="gf-sub-field">
      <input
        type="text"
        class="gf-input"
        class:is-error={!!error}
        value={value.last ?? ''}
        oninput={(e) => update('last', (e.target as HTMLInputElement).value)}
        aria-label="Last name"
      />
      <span class="gf-sub-label">Last</span>
    </div>
  </div>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</fieldset>
