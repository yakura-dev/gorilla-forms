<script lang="ts">
  import type { Snippet } from 'svelte';
  import { fly } from 'svelte/transition';
  interface Props {
    children: Snippet;
    onclose?: () => void;
  }
  let { children, onclose }: Props = $props();
</script>

<div
  class="gf-embed-slider__backdrop"
  role="button"
  tabindex="-1"
  onclick={onclose}
  onkeydown={(e) => e.key === 'Escape' && onclose?.()}
>
  <div
    class="gf-embed-slider"
    role="dialog"
    aria-modal="true"
    tabindex="-1"
    transition:fly={{ x: 400, duration: 300 }}
    onclick={(e) => e.stopPropagation()}
    onkeydown={(e) => e.stopPropagation()}
  >
    <button type="button" class="gf-embed-slider__close" onclick={onclose}>&times;</button>
    {@render children()}
  </div>
</div>

<style>
  .gf-embed-slider__backdrop {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 999999;
    background: rgba(0, 0, 0, 0.3);
  }
  .gf-embed-slider {
    position: fixed;
    top: 0;
    right: 0;
    bottom: 0;
    width: 480px;
    max-width: 90vw;
    background: Canvas;
    color: CanvasText;
    box-shadow: -4px 0 20px rgba(0, 0, 0, 0.1);
    overflow-y: auto;
    padding: 32px;
  }
  .gf-embed-slider__close {
    position: absolute;
    top: 12px;
    right: 12px;
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
    opacity: 0.5;
  }
</style>
