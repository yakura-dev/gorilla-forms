<script lang="ts">
  import type { FormField } from '../../lib/types';
  import type { FormState } from '../stores/form-state.svelte';

  interface Props {
    field: FormField;
    formState: FormState;
  }
  let { field, formState }: Props = $props();

  const error = $derived(formState.errors[field.id]);
  const price = $derived((field.price as number) ?? 0);
  const productDesc = $derived((field.description as string) ?? '');
  const image = $derived((field.image as string) ?? '');
  const variants = $derived(
    (field.variants as Array<{ label: string; value: string; priceModifier?: number }>) ?? [],
  );
  const currentValue = $derived((formState.values[field.id] as Record<string, unknown>) ?? {});
  const isSelected = $derived(!!(currentValue as Record<string, unknown>)?.selected);

  function toggleSelect() {
    if (isSelected) {
      formState.setValue(field.id, { selected: false, variant: '', price: 0 });
    } else {
      const basePrice = variants.length > 0 ? price + (variants[0]?.priceModifier ?? 0) : price;
      formState.setValue(field.id, {
        selected: true,
        variant: variants[0]?.value ?? '',
        price: basePrice,
      });
    }
  }

  function selectVariant(variantValue: string) {
    const variant = variants.find((v) => v.value === variantValue);
    const variantPrice = price + (variant?.priceModifier ?? 0);
    formState.setValue(field.id, { selected: true, variant: variantValue, price: variantPrice });
  }

  function formatPrice(amount: number): string {
    return '$' + amount.toFixed(2);
  }
</script>

<div class="gf-field" id="gf-field-{field.id}">
  <div class="gf-product" class:is-selected={isSelected}>
    {#if image}
      <img src={image} alt={field.label} class="gf-product__image" />
    {/if}
    <div class="gf-product__info">
      <div class="gf-product__name">{field.label}</div>
      {#if productDesc}<p class="gf-product__desc">{productDesc}</p>{/if}
      <div class="gf-product__price">{formatPrice(price)}</div>
    </div>
    {#if variants.length > 0}
      <div class="gf-product__variants">
        <select
          class="gf-select"
          value={(currentValue as Record<string, unknown>)?.variant ?? ''}
          onchange={(e) => selectVariant((e.target as HTMLSelectElement).value)}
        >
          {#each variants as v (v.value)}
            <option value={v.value}
              >{v.label} {v.priceModifier ? `(+${formatPrice(v.priceModifier)})` : ''}</option
            >
          {/each}
        </select>
      </div>
    {/if}
    <button type="button" class="gf-product__select-btn" onclick={toggleSelect}>
      {isSelected ? '✓ Selected' : 'Select'}
    </button>
  </div>
  {#if error}<p class="gf-error" id="gf-err-{field.id}" role="alert">{error}</p>{/if}
</div>

<style>
  .gf-product {
    border: 2px solid #e5e7eb;
    border-radius: 8px;
    padding: 16px;
    transition: border-color 0.15s;
  }
  .gf-product.is-selected {
    border-color: #333;
  }
  .gf-product__image {
    width: 100%;
    max-height: 200px;
    object-fit: cover;
    border-radius: 4px;
    margin-bottom: 12px;
  }
  .gf-product__name {
    font-weight: 600;
    font-size: 16px;
  }
  .gf-product__desc {
    font-size: 14px;
    color: #6b7280;
    margin-top: 4px;
  }
  .gf-product__price {
    font-weight: 700;
    font-size: 18px;
    margin-top: 8px;
  }
  .gf-product__variants {
    margin-top: 12px;
  }
  .gf-product__select-btn {
    margin-top: 12px;
    width: 100%;
    padding: 8px;
    border: 1px solid #333;
    background: #fff;
    border-radius: 4px;
    cursor: pointer;
    font-weight: 600;
    transition: all 0.15s;
  }
  .gf-product.is-selected .gf-product__select-btn {
    background: #333;
    color: #fff;
  }
</style>
