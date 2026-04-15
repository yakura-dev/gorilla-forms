<script lang="ts">
  import { untrack } from 'svelte';
  import type { FormSchema, FormField } from '../lib/types';
  import type { FormState } from './stores/form-state.svelte';
  import FieldRenderer from './FieldRenderer.svelte';

  interface Props {
    schema: FormSchema;
    formState: FormState;
    fieldVisibility: Record<string, boolean>;
    initialPage?: number;
    onPageChange?: (isLast: boolean) => void;
  }

  let { schema, formState, fieldVisibility, initialPage = 0, onPageChange }: Props = $props();

  // Split fields into pages at page_break fields
  const pages = $derived(splitIntoPages(schema.fields));
  let currentPage = $state(untrack(() => initialPage));

  function splitIntoPages(fields: FormField[]): FormField[][] {
    const result: FormField[][] = [[]];
    for (const field of fields) {
      if (field.type === 'page_break') {
        result.push([]);
      } else {
        result[result.length - 1].push(field);
      }
    }
    return result.filter((p) => p.length > 0);
  }

  const totalPages = $derived(pages.length);
  const isFirstPage = $derived(currentPage === 0);
  const isLastPage = $derived(currentPage === totalPages - 1);
  const progress = $derived(totalPages > 1 ? ((currentPage + 1) / totalPages) * 100 : 100);

  const currentFields = $derived(pages[currentPage] ?? []);

  function validateCurrentPage(): boolean {
    const visibleFields = currentFields.filter((f) => fieldVisibility[f.id] !== false);
    return formState.validate(visibleFields);
  }

  function nextPage() {
    if (!validateCurrentPage()) return;
    if (currentPage < totalPages - 1) {
      currentPage++;
      scrollToTop();
      onPageChange?.(currentPage === totalPages - 1);
    }
  }

  function prevPage() {
    if (currentPage > 0) {
      currentPage--;
      scrollToTop();
      onPageChange?.(currentPage === totalPages - 1);
    }
  }

  // Notify parent of initial page state
  $effect(() => {
    onPageChange?.(isLastPage);
  });

  function scrollToTop() {
    const el = document.querySelector('.gf-form');
    if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
</script>

<!-- Progress bar -->
{#if totalPages > 1}
  <div class="gf-progress">
    <div class="gf-progress__bar">
      <div class="gf-progress__fill" style:width="{progress}%"></div>
    </div>
    <div class="gf-progress__text">Step {currentPage + 1} of {totalPages}</div>
  </div>
{/if}

<!-- Current page fields -->
{#each currentFields as field (field.id)}
  {#if fieldVisibility[field.id] !== false}
    <FieldRenderer {field} {formState} />
  {/if}
{/each}

<!-- Navigation -->
{#if totalPages > 1}
  <div class="gf-step-nav">
    {#if !isFirstPage}
      <button type="button" class="gf-step-nav__prev" onclick={prevPage}> Previous </button>
    {/if}

    {#if !isLastPage}
      <button type="button" class="gf-step-nav__next" onclick={nextPage}> Next </button>
    {/if}
  </div>
{/if}
