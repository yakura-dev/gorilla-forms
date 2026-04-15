<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';
  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field }: Props = $props();
</script>

<div
  class="gf-field"
  id="gf-field-{field.id}"
  style:height="{field.height ?? 20}px"
  aria-hidden="true"
></div>
