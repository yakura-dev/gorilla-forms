<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';
  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();
  const isOn = $derived(!!formState.values[field.id]);
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <div class="gf-toggle">
    <button
      type="button"
      class="gf-toggle-track"
      class:is-on={isOn}
      onclick={() => formState.setValue(field.id, !isOn)}
      role="switch"
      aria-checked={isOn}
      aria-label={field.label}
    >
      <span class="gf-toggle-knob"></span>
    </button>
    <span class="gf-label" style="margin-bottom:0">{field.label}</span>
  </div>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
</div>
