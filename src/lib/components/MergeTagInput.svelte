<script lang="ts">
  interface Props {
    value: string;
    oninput: (value: string) => void;
    placeholder?: string;
    label?: string;
    required?: boolean;
  }

  let { value, oninput, placeholder = '', label, required = false }: Props = $props();
</script>

{#if label}
  <label class="gf-sv-form__label" for="gf-merge-input-{label}">
    {label}
    {#if required}<span class="gf-sv-form__required">(Required)</span>{/if}
  </label>
{/if}
<div class="gf-sv-form__input-wrap">
  <input
    id={label ? `gf-merge-input-${label}` : undefined}
    type="text"
    class="gf-sv-form__input"
    {value}
    oninput={(e) => oninput((e.target as HTMLInputElement).value)}
    {placeholder}
  />
  <button type="button" class="gf-sv-form__merge-btn" title="Insert merge tag"
    >&#123;&#183;&#125;</button
  >
</div>
