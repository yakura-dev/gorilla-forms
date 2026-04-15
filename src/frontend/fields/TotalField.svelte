<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';

  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState: _formState }: Props = $props();

  const showBreakdown = $derived((field.showBreakdown as boolean) ?? true);
  const taxRate = $derived((field.taxRate as number) ?? 0);
  const taxLabel = $derived((field.taxLabel as string) ?? 'Tax');

  function formatPrice(amount: number): string {
    return '$' + amount.toFixed(2);
  }

  // Will be computed by the calculation engine later
  const total = $derived(0);
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <div class="gf-total">
    <div class="gf-total__header">{field.label}</div>
    <div class="gf-total__amount">{formatPrice(total)}</div>
    {#if showBreakdown && taxRate > 0}
      <div class="gf-total__breakdown">
        <div class="gf-total__line">
          <span>{taxLabel} ({taxRate}%)</span>
          <span>{formatPrice(0)}</span>
        </div>
      </div>
    {/if}
  </div>
</div>

<style>
  .gf-total {
    border-top: 2px solid currentColor;
    padding-top: 16px;
  }
  .gf-total__header {
    font-weight: 600;
    font-size: 1em;
    margin-bottom: 8px;
  }
  .gf-total__amount {
    font-weight: 700;
    font-size: 1.75em;
  }
  .gf-total__breakdown {
    margin-top: 12px;
    font-size: 0.875em;
    opacity: 0.65;
  }
  .gf-total__line {
    display: flex;
    justify-content: space-between;
    padding: 4px 0;
  }
</style>
