<script lang="ts">
  import type { Snippet } from 'svelte';
  import { X } from '@lucide/svelte';

  interface Props {
    title: string;
    subtitle?: string;
    onclose: () => void;
    children: Snippet;
  }

  let { title, subtitle, onclose, children }: Props = $props();
</script>

<!-- svelte-ignore a11y_click_events_have_key_events -->
<!-- svelte-ignore a11y_no_static_element_interactions -->
<div class="gf-logic-overlay" onclick={onclose}></div>
<div class="gf-logic-panel">
  <div class="gf-logic-panel__header">
    <h3 class="gf-logic-panel__title">{title}</h3>
    <button type="button" class="gf-logic-panel__close" onclick={onclose}>
      <X size={14} />
    </button>
  </div>
  {#if subtitle}
    <div class="gf-logic-panel__subtitle">{subtitle}</div>
  {/if}
  <div class="gf-logic-panel__body">
    {@render children()}
  </div>
</div>
