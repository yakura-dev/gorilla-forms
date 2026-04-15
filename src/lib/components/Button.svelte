<script lang="ts">
  import type { Snippet } from 'svelte';
  import type { HTMLButtonAttributes } from 'svelte/elements';

  interface Props extends HTMLButtonAttributes {
    variant?: 'primary' | 'secondary' | 'ghost';
    size?: 'sm' | 'md';
    children: Snippet;
  }

  let { variant = 'primary', size = 'md', children, class: className, ...rest }: Props = $props();

  const cls = $derived(
    `gf-btn gf-btn--${variant} gf-btn--${size}${className ? ` ${className}` : ''}`,
  );
</script>

<button type="button" class={cls} {...rest}>
  {@render children()}
</button>
