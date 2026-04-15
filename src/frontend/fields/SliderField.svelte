<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';

  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();

  const error = $derived(formState.errors[field.id]);
  const min = $derived((field.min as number) ?? 0);
  const max = $derived((field.max as number) ?? 100);
  const step = $derived((field.step as number) ?? 1);
  const showValue = $derived((field.showValue as boolean) ?? true);
  const currentValue = $derived(Number(formState.values[field.id]) || min);
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <label class="gf-label" for="gf-{field.id}">
    {field.label}
    {#if showValue}<span class="gf-slider__value">{currentValue}</span>{/if}
    {#if field.required}<span class="gf-required">(Required)</span>{/if}
  </label>
  <div class="gf-slider">
    <span class="gf-slider__min">{min}</span>
    <input
      id="gf-{field.id}"
      type="range"
      class="gf-slider__input"
      {min}
      {max}
      {step}
      value={currentValue}
      oninput={(e) => formState.setValue(field.id, Number((e.target as HTMLInputElement).value))}
      required={field.required ? true : undefined}
      aria-invalid={!!error}
      aria-describedby={error ? `gf-err-${field.id}` : undefined}
    />
    <span class="gf-slider__max">{max}</span>
  </div>
  {#if field.description}<p class="gf-description">{field.description}</p>{/if}
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>

<style>
  .gf-slider {
    display: flex;
    align-items: center;
    gap: 12px;
  }
  .gf-slider__input {
    flex: 1;
    height: 6px;
    -webkit-appearance: none;
    appearance: none;
    background: rgba(128, 128, 128, 0.2);
    border-radius: 3px;
    outline: none;
    cursor: pointer;
  }
  .gf-slider__input::-webkit-slider-thumb {
    -webkit-appearance: none;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: currentColor;
    cursor: pointer;
    border: 2px solid Canvas;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.2);
  }
  .gf-slider__input::-moz-range-thumb {
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: currentColor;
    cursor: pointer;
    border: 2px solid Canvas;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.2);
  }
  .gf-slider__min,
  .gf-slider__max {
    font-size: 0.75em;
    opacity: 0.5;
    min-width: 24px;
    text-align: center;
  }
  .gf-slider__value {
    font-size: 0.85em;
    opacity: 0.65;
    margin-left: 8px;
  }
</style>
