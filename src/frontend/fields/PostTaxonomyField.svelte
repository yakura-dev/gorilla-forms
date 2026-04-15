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
  const checked = $derived((formState.values[field.id] as string[]) ?? []);
  const hasOptions = $derived(options.length > 0);

  function toggle(value: string) {
    const current = [...checked];
    const idx = current.indexOf(value);
    if (idx >= 0) {
      current.splice(idx, 1);
    } else {
      current.push(value);
    }
    formState.setValue(field.id, current);
  }
</script>

<div class="gf-field" id="gf-field-{field.id}">
  {#if hasOptions}
    <fieldset aria-describedby={error ? `gf-err-${field.id}` : undefined}>
      <legend class="gf-label"
        >{field.label}{#if field.required}<span class="gf-required">(Required)</span>{/if}</legend
      >
      <div class="gf-choices">
        {#each options as opt (opt.value)}
          <label class="gf-choice">
            <input
              type="checkbox"
              value={opt.value}
              checked={checked.includes(opt.value)}
              onchange={() => toggle(opt.value)}
            />
            {opt.label}
          </label>
        {/each}
      </div>
    </fieldset>
  {:else}
    <label class="gf-label" for="gf-{field.id}">
      {field.label}
      {#if field.required}<span class="gf-required">(Required)</span>{/if}
    </label>
    <input
      id="gf-{field.id}"
      type="text"
      class="gf-input"
      class:is-error={!!error}
      value={formState.values[field.id] ?? ''}
      oninput={(e) => formState.setValue(field.id, (e.target as HTMLInputElement).value)}
      placeholder={field.placeholder ?? 'Enter terms separated by commas'}
      aria-required={field.required ?? false}
      aria-invalid={!!error}
      aria-describedby={error ? `gf-err-${field.id}` : undefined}
    />
  {/if}
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>
