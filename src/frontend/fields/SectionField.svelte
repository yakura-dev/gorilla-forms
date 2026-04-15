<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';
  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field }: Props = $props();
</script>

<div class="gf-section" id="gf-field-{field.id}">
  <div class="gf-section__title">{field.label}</div>
  {#if field.description}<div class="gf-section__desc">{field.description}</div>{/if}
</div>
