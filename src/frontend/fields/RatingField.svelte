<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';

  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();

  const error = $derived(formState.errors[field.id]);
  const count = $derived((field.count as number) ?? 5);
  const allowHalf = $derived((field.allowHalf as boolean) ?? false);
  const currentValue = $derived(Number(formState.values[field.id]) || 0);

  let hoverValue = $state(0);

  function handleClick(value: number) {
    formState.setValue(field.id, value);
  }

  function handleMouseMove(index: number, e: MouseEvent) {
    if (allowHalf) {
      const rect = (e.currentTarget as HTMLElement).getBoundingClientRect();
      const isLeft = e.clientX - rect.left < rect.width / 2;
      hoverValue = isLeft ? index - 0.5 : index;
    } else {
      hoverValue = index;
    }
  }

  function handleKeydown(e: KeyboardEvent) {
    const val = currentValue;
    const step = allowHalf ? 0.5 : 1;
    if (e.key === 'ArrowRight' || e.key === 'ArrowUp') {
      e.preventDefault();
      const next = Math.min(count, val + step);
      formState.setValue(field.id, next);
    } else if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') {
      e.preventDefault();
      const next = Math.max(0, val - step);
      formState.setValue(field.id, next);
    }
  }

  function getStarClass(index: number): string {
    const v = hoverValue || currentValue;
    if (v >= index) return 'gf-rating__star--full';
    if (allowHalf && v >= index - 0.5) return 'gf-rating__star--half';
    return '';
  }
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <!-- svelte-ignore a11y_label_has_associated_control -->
  <label class="gf-label" id="gf-label-{field.id}">
    {field.label}
    {#if field.required}<span class="gf-required">(Required)</span>{/if}
  </label>
  <div
    class="gf-rating"
    role="slider"
    tabindex="0"
    aria-labelledby="gf-label-{field.id}"
    aria-valuemin="0"
    aria-valuemax={count}
    aria-valuenow={currentValue}
    onkeydown={handleKeydown}
    onmouseleave={() => (hoverValue = 0)}
  >
    {#each Array.from({ length: count }, (_, i) => i + 1) as index (index)}
      <button
        type="button"
        class="gf-rating__star {getStarClass(index)}"
        onclick={() => handleClick(hoverValue || index)}
        onmousemove={(e) => handleMouseMove(index, e)}
        aria-label="Rate {index} of {count}"
      >
        ★
      </button>
    {/each}
  </div>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>

<style>
  .gf-rating {
    display: inline-flex;
    gap: 4px;
  }
  .gf-rating__star {
    background: none;
    border: none;
    cursor: pointer;
    font-size: 1.75em;
    opacity: 0.25;
    padding: 0;
    line-height: 1;
    transition: opacity 0.15s;
  }
  .gf-rating__star--full {
    color: #f59e0b;
    opacity: 1;
  }
  .gf-rating__star--half {
    color: #f59e0b;
    opacity: 0.6;
  }
  .gf-rating__star:hover {
    transform: scale(1.1);
  }
</style>
