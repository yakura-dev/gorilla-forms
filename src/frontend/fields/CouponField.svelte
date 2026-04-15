<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';

  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();

  const error = $derived(formState.errors[field.id]);
  let inputValue = $state('');
  let applied = $state(false);
  let applyMessage = $state('');

  function handleApply() {
    if (!inputValue.trim()) return;
    // For now, store the code directly. Full validation will be added with commerce engine.
    formState.setValue(field.id, { code: inputValue.trim(), applied: true });
    applied = true;
    applyMessage = 'Coupon applied!';
  }

  function handleRemove() {
    formState.setValue(field.id, { code: '', applied: false });
    inputValue = '';
    applied = false;
    applyMessage = '';
  }
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <label class="gf-label" for="gf-{field.id}">{field.label}</label>
  <div class="gf-coupon">
    <input
      id="gf-{field.id}"
      type="text"
      class="gf-input gf-coupon__input"
      value={inputValue}
      oninput={(e) => (inputValue = (e.target as HTMLInputElement).value)}
      placeholder={field.placeholder ?? 'Enter coupon code'}
      disabled={applied}
    />
    {#if applied}
      <button type="button" class="gf-coupon__btn gf-coupon__btn--remove" onclick={handleRemove}
        >Remove</button
      >
    {:else}
      <button
        type="button"
        class="gf-coupon__btn"
        onclick={handleApply}
        disabled={!inputValue.trim()}>Apply</button
      >
    {/if}
  </div>
  {#if applyMessage}<p class="gf-description" style="color: #16a34a;">{applyMessage}</p>{/if}
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>

<style>
  .gf-coupon {
    display: flex;
    gap: 8px;
  }
  .gf-coupon__input {
    flex: 1;
  }
  .gf-coupon__btn {
    cursor: pointer;
    white-space: nowrap;
    font-size: inherit;
    font-family: inherit;
  }
  .gf-coupon__btn:disabled {
    opacity: 0.4;
    cursor: not-allowed;
  }
</style>
