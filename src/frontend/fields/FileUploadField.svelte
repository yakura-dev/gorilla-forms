<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';
  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();
  const error = $derived(formState.errors[field.id]);
  let fileNames = $state<string[]>([]);

  function handleFiles(e: Event) {
    const input = e.target as HTMLInputElement;
    if (!input.files) return;
    fileNames = Array.from(input.files).map((f) => f.name);
    formState.setValue(field.id, Array.from(input.files));
  }
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <label class="gf-label" for="gf-field-input-{field.id}"
    >{field.label}{#if field.required}<span class="gf-required">(Required)</span>{/if}</label
  >
  <label class="gf-upload-zone" class:is-error={!!error}>
    <svg
      width="24"
      height="24"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      stroke-width="2"
      ><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M17 8l-5-5-5 5M12 3v12" /></svg
    >
    {#if fileNames.length > 0}
      <span>{fileNames.join(', ')}</span>
    {:else}
      <span>Drop files or click to upload</span>
    {/if}
    <input
      id="gf-field-input-{field.id}"
      type="file"
      onchange={handleFiles}
      accept={field.allowedExtensions
        ? String(field.allowedExtensions)
            .split(',')
            .map((e: string) => '.' + e.trim())
            .join(',')
        : undefined}
      multiple={Number(field.maxFiles ?? 1) > 1}
    />
  </label>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>
