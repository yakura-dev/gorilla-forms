<script lang="ts">
  import { onMount } from 'svelte';
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';

  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();

  const error = $derived(formState.errors[field.id]);
  const items = $derived((field.items as Array<{ label: string; value: string }>) ?? []);

  let order = $state<string[]>([]);
  let dragIndex = $state<number | null>(null);

  onMount(() => {
    const current = formState.values[field.id] as string[] | undefined;
    if (Array.isArray(current) && current.length > 0) {
      order = [...current];
    } else {
      order = items.map((i) => i.value);
      formState.setValue(field.id, order);
    }
  });

  function getLabel(value: string): string {
    return items.find((i) => i.value === value)?.label ?? value;
  }

  function swap(a: number, b: number) {
    if (b < 0 || b >= order.length) return;
    const next = [...order];
    [next[a], next[b]] = [next[b], next[a]];
    order = next;
    formState.setValue(field.id, order);
  }

  function handleDragStart(index: number) {
    dragIndex = index;
  }

  function handleDragOver(e: DragEvent) {
    e.preventDefault();
  }

  function handleDrop(index: number) {
    if (dragIndex === null || dragIndex === index) return;
    const next = [...order];
    const [moved] = next.splice(dragIndex, 1);
    next.splice(index, 0, moved);
    order = next;
    dragIndex = null;
    formState.setValue(field.id, order);
  }

  function handleKeydown(index: number, e: KeyboardEvent) {
    if (e.key === 'ArrowUp') {
      e.preventDefault();
      swap(index, index - 1);
    }
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      swap(index, index + 1);
    }
  }
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <!-- svelte-ignore a11y_label_has_associated_control -->
  <label class="gf-label" id="gf-label-{field.id}">
    {field.label}
    {#if field.required}<span class="gf-required">(Required)</span>{/if}
  </label>
  <div class="gf-ranking" role="listbox" aria-labelledby="gf-label-{field.id}">
    {#each order as value, index (value)}
      <div
        class="gf-ranking__item"
        role="option"
        tabindex="0"
        draggable="true"
        aria-selected="false"
        aria-label="{getLabel(value)}, position {index + 1} of {order.length}"
        ondragstart={() => handleDragStart(index)}
        ondragover={handleDragOver}
        ondrop={() => handleDrop(index)}
        onkeydown={(e) => handleKeydown(index, e)}
      >
        <span class="gf-ranking__number">{index + 1}</span>
        <span class="gf-ranking__grip">&#10303;</span>
        <span class="gf-ranking__label">{getLabel(value)}</span>
      </div>
    {/each}
  </div>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>

<style>
  .gf-ranking__item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 12px;
    border: 1px solid;
    border-color: inherit;
    margin-bottom: 4px;
    cursor: grab;
    user-select: none;
    transition: background 0.15s;
  }
  .gf-ranking__item:hover {
    background: rgba(128, 128, 128, 0.05);
  }
  .gf-ranking__item:focus {
    outline: 2px solid currentColor;
    outline-offset: -2px;
  }
  .gf-ranking__number {
    font-weight: 700;
    opacity: 0.5;
    min-width: 20px;
  }
  .gf-ranking__grip {
    opacity: 0.35;
  }
  .gf-ranking__label {
    flex: 1;
  }
</style>
