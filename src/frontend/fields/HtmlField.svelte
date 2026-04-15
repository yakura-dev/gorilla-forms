<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';
  import { sanitizeHtml } from '../utils/sanitize-html';
  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field }: Props = $props();
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <!-- eslint-disable-next-line svelte/no-at-html-tags -->
  {@html sanitizeHtml(String(field.content ?? ''))}
</div>
