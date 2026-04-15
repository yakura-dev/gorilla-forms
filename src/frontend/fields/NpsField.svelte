<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';

  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();

  const error = $derived(formState.errors[field.id]);
  const currentValue = $derived(formState.values[field.id] as number | '');

  function getCategory(val: number): string {
    if (val <= 6) return 'Detractor';
    if (val <= 8) return 'Passive';
    return 'Promoter';
  }

  function getCategoryColor(val: number): string {
    if (val <= 6) return '#ef4444';
    if (val <= 8) return '#f59e0b';
    return '#22c55e';
  }

  function getButtonColor(index: number): string {
    if (index <= 6) return '#fef2f2';
    if (index <= 8) return '#fffbeb';
    return '#f0fdf4';
  }
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <!-- svelte-ignore a11y_label_has_associated_control -->
  <label class="gf-label" id="gf-label-{field.id}">
    {field.label}
    {#if field.required}<span class="gf-required">(Required)</span>{/if}
  </label>
  <div class="gf-nps" role="radiogroup" aria-labelledby="gf-label-{field.id}">
    <div class="gf-nps__buttons">
      {#each Array.from({ length: 11 }, (_, i) => i) as index (index)}
        <button
          type="button"
          role="radio"
          class="gf-nps__btn {currentValue === index ? 'is-selected' : ''}"
          style="--btn-bg: {getButtonColor(index)}"
          aria-checked={currentValue === index}
          onclick={() => formState.setValue(field.id, index)}
        >
          {index}
        </button>
      {/each}
    </div>
    <div class="gf-nps__labels">
      <span>Not at all likely</span>
      <span>Extremely likely</span>
    </div>
    {#if currentValue !== '' && typeof currentValue === 'number'}
      <div class="gf-nps__category" style="color: {getCategoryColor(currentValue)}">
        {getCategory(currentValue)}
      </div>
    {/if}
  </div>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>

<style>
  .gf-nps__buttons {
    display: flex;
    gap: 4px;
    flex-wrap: wrap;
  }
  .gf-nps__btn {
    width: 40px;
    height: 40px;
    border: 2px solid rgba(128, 128, 128, 0.3);
    border-radius: 6px;
    background: var(--btn-bg, transparent);
    cursor: pointer;
    font-weight: 600;
    font-size: inherit;
    transition: all 0.15s;
  }
  .gf-nps__btn.is-selected {
    border-color: currentColor;
    background: currentColor;
  }
  .gf-nps__btn:hover {
    border-color: rgba(128, 128, 128, 0.6);
  }
  .gf-nps__labels {
    display: flex;
    justify-content: space-between;
    font-size: 0.75em;
    opacity: 0.65;
    margin-top: 4px;
  }
  .gf-nps__category {
    font-weight: 600;
    font-size: 0.875em;
    margin-top: 8px;
  }
</style>
