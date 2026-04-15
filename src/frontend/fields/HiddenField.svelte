<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';
  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();
</script>

<input
  type="hidden"
  name={field.id}
  value={String(formState.values[field.id] ?? field.defaultValue ?? '')}
/>
