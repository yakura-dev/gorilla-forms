<script lang="ts">
  import type { Snippet } from 'svelte';

  interface Props {
    label: string;
    type?: 'text' | 'number' | 'email' | 'url' | 'password' | 'textarea' | 'select';
    value: string | number;
    oninput?: (value: string) => void;
    onchange?: (value: string) => void;
    placeholder?: string;
    help?: string;
    children?: Snippet;
  }

  let {
    label,
    type = 'text',
    value,
    oninput,
    onchange,
    placeholder,
    help,
    children,
  }: Props = $props();

  const uid = `gf-sf-${crypto.randomUUID().slice(0, 8)}`;

  function handleInput(e: Event) {
    const target = e.target as HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;
    oninput?.(target.value);
  }

  function handleChange(e: Event) {
    const target = e.target as HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;
    onchange?.(target.value);
  }
</script>

<div class="gf-settings-field">
  <label class="gf-settings-label" for={uid}>{label}</label>

  {#if type === 'textarea'}
    <textarea
      id={uid}
      class="gf-settings-textarea"
      {value}
      oninput={handleInput}
      onchange={handleChange}
      {placeholder}
    ></textarea>
  {:else if type === 'select'}
    <select
      id={uid}
      class="gf-settings-input"
      {value}
      oninput={handleInput}
      onchange={handleChange}
    >
      {#if children}
        {@render children()}
      {/if}
    </select>
  {:else}
    <input
      id={uid}
      {type}
      class="gf-settings-input"
      {value}
      oninput={handleInput}
      onchange={handleChange}
      {placeholder}
    />
  {/if}

  {#if help}
    <p class="gf-settings-help">{help}</p>
  {/if}
</div>
