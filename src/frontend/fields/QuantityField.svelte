<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';

  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();

  const error = $derived(formState.errors[field.id]);
  const min = $derived((field.min as number) ?? 1);
  const max = $derived((field.max as number) ?? 99);
  const step = $derived((field.step as number) ?? 1);
  const currentValue = $derived(Number(formState.values[field.id]) || min);

  function increment() {
    const next = Math.min(max, currentValue + step);
    formState.setValue(field.id, next);
  }

  function decrement() {
    const next = Math.max(min, currentValue - step);
    formState.setValue(field.id, next);
  }
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <label class="gf-label" for="gf-{field.id}">
    {field.label}
  </label>
  <div class="gf-quantity">
    <button
      type="button"
      class="gf-quantity__btn"
      onclick={decrement}
      disabled={currentValue <= min}>−</button
    >
    <input
      id="gf-{field.id}"
      type="number"
      class="gf-quantity__input"
      value={currentValue}
      {min}
      {max}
      {step}
      oninput={(e) => formState.setValue(field.id, Number((e.target as HTMLInputElement).value))}
      aria-invalid={!!error}
    />
    <button
      type="button"
      class="gf-quantity__btn"
      onclick={increment}
      disabled={currentValue >= max}>+</button
    >
  </div>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>

<style>
  .gf-quantity {
    display: inline-flex;
    align-items: center;
    border: 1px solid;
    border-color: inherit;
    overflow: hidden;
  }
  .gf-quantity__btn {
    width: 40px;
    height: 40px;
    border: none;
    background: rgba(128, 128, 128, 0.1);
    cursor: pointer;
    font-size: 1.125em;
    font-weight: 600;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background 0.15s;
  }
  .gf-quantity__btn:hover:not(:disabled) {
    background: rgba(128, 128, 128, 0.2);
  }
  .gf-quantity__btn:disabled {
    opacity: 0.3;
    cursor: not-allowed;
  }
  .gf-quantity__input {
    width: 60px;
    height: 40px;
    text-align: center;
    border: none;
    border-left: 1px solid;
    border-right: 1px solid;
    border-color: inherit;
    font-size: inherit;
    font-family: inherit;
    font-weight: 600;
    appearance: textfield;
    -moz-appearance: textfield;
  }
  .gf-quantity__input::-webkit-inner-spin-button,
  .gf-quantity__input::-webkit-outer-spin-button {
    appearance: none;
    -webkit-appearance: none;
  }
</style>
