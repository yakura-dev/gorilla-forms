<script lang="ts">
  import { FIELD_TYPES, FIELD_CATEGORIES } from '../field-definitions';

  let { onselect, onclose }: { onselect: (type: string) => void; onclose: () => void } = $props();

  let query = $state('');
  let highlightIndex = $state(0);
  let inputEl: HTMLInputElement | undefined = $state();

  const filtered = $derived(
    FIELD_TYPES.filter((f) => {
      const q = query.toLowerCase();
      return f.label.toLowerCase().includes(q) || f.type.toLowerCase().includes(q);
    }),
  );

  const grouped = $derived(
    FIELD_CATEGORIES.map((cat) => ({
      ...cat,
      fields: filtered.filter((f) => f.category === cat.key),
    })).filter((g) => g.fields.length > 0),
  );

  const flatList = $derived(grouped.flatMap((g) => g.fields));

  $effect(() => {
    // Reset highlight when query changes
    void query;
    highlightIndex = 0;
  });

  $effect(() => {
    inputEl?.focus();
  });

  function select(type: string) {
    onselect(type);
  }

  function handleKeydown(e: KeyboardEvent) {
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      highlightIndex = (highlightIndex + 1) % Math.max(flatList.length, 1);
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      highlightIndex = (highlightIndex - 1 + flatList.length) % Math.max(flatList.length, 1);
    } else if (e.key === 'Enter') {
      e.preventDefault();
      if (flatList.length > 0) {
        select(flatList[highlightIndex].type);
      }
    } else if (e.key === 'Escape') {
      e.preventDefault();
      onclose();
    }
  }
</script>

<!-- svelte-ignore a11y_click_events_have_key_events -->
<!-- svelte-ignore a11y_no_static_element_interactions -->
<div class="gf-command-palette__backdrop" onclick={onclose}>
  <!-- svelte-ignore a11y_click_events_have_key_events -->
  <!-- svelte-ignore a11y_no_static_element_interactions -->
  <div class="gf-command-palette" onclick={(e) => e.stopPropagation()}>
    <input
      type="text"
      class="gf-command-palette__input"
      placeholder="Search fields..."
      bind:value={query}
      bind:this={inputEl}
      onkeydown={handleKeydown}
    />
    <div class="gf-command-palette__results">
      {#each grouped as group (group.label)}
        <div class="gf-command-palette__category">{group.label}</div>
        {#each group.fields as field (field.type)}
          {@const idx = flatList.indexOf(field)}
          <button
            class="gf-command-palette__item {idx === highlightIndex ? 'is-highlighted' : ''}"
            onclick={() => select(field.type)}
          >
            <span class="gf-command-palette__icon">{field.icon}</span>
            <span>{field.label}</span>
          </button>
        {/each}
      {/each}
      {#if flatList.length === 0}
        <div class="gf-command-palette__empty">No fields found</div>
      {/if}
    </div>
  </div>
</div>
