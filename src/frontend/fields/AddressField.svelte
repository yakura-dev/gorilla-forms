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
    (formState.values[field.id] as Record<string, string>) ?? {
      street: '',
      city: '',
      state: '',
      zip: '',
      country: '',
    },
  );

  function update(part: string, val: string) {
    formState.setValue(field.id, { ...value, [part]: val });
  }
</script>

<fieldset class="gf-field" id="gf-field-{field.id}">
  <legend class="gf-label"
    >{field.label}{#if field.required}<span class="gf-required">(Required)</span>{/if}</legend
  >
  <div class="gf-sub-field" style="margin-bottom:12px">
    <input
      type="text"
      class="gf-input"
      class:is-error={!!error}
      value={value.street ?? ''}
      oninput={(e) => update('street', (e.target as HTMLInputElement).value)}
      aria-label="Street address"
    />
    <span class="gf-sub-label">Street Address</span>
  </div>
  <div class="gf-multi-row gf-multi-row--2" style="margin-bottom:12px">
    <div class="gf-sub-field">
      <input
        type="text"
        class="gf-input"
        class:is-error={!!error}
        value={value.city ?? ''}
        oninput={(e) => update('city', (e.target as HTMLInputElement).value)}
        aria-label="City"
      />
      <span class="gf-sub-label">City</span>
    </div>
    <div class="gf-sub-field">
      <input
        type="text"
        class="gf-input"
        class:is-error={!!error}
        value={value.state ?? ''}
        oninput={(e) => update('state', (e.target as HTMLInputElement).value)}
        aria-label="State / Province"
      />
      <span class="gf-sub-label">State / Province</span>
    </div>
  </div>
  <div class="gf-multi-row gf-multi-row--2">
    <div class="gf-sub-field">
      <input
        type="text"
        class="gf-input"
        class:is-error={!!error}
        value={value.zip ?? ''}
        oninput={(e) => update('zip', (e.target as HTMLInputElement).value)}
        aria-label="ZIP / Postal code"
      />
      <span class="gf-sub-label">ZIP / Postal Code</span>
    </div>
    <div class="gf-sub-field">
      <input
        type="text"
        class="gf-input"
        class:is-error={!!error}
        value={value.country ?? ''}
        oninput={(e) => update('country', (e.target as HTMLInputElement).value)}
        aria-label="Country"
      />
      <span class="gf-sub-label">Country</span>
    </div>
  </div>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</fieldset>
