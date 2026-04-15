<script lang="ts">
  import type { Snippet } from 'svelte';
  interface Props {
    children: Snippet;
    onclose?: () => void;
  }
  let { children, onclose }: Props = $props();
</script>

<div
  class="gf-embed-popup__backdrop"
  role="button"
  tabindex="-1"
  onclick={onclose}
  onkeydown={(e) => e.key === 'Escape' && onclose?.()}
>
  <div
    class="gf-embed-popup"
    role="dialog"
    aria-modal="true"
    tabindex="-1"
    onclick={(e) => e.stopPropagation()}
    onkeydown={(e) => e.stopPropagation()}
  >
    <button type="button" class="gf-embed-popup__close" onclick={onclose}>&times;</button>
    {@render children()}
  </div>
</div>

<style>
  .gf-embed-popup__backdrop {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 999999;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
  }
  .gf-embed-popup {
    background: Canvas;
    color: CanvasText;
    border-radius: 12px;
    max-width: 680px;
    width: 90%;
    max-height: 90vh;
    overflow-y: auto;
    padding: 32px;
    position: relative;
  }
  .gf-embed-popup__close {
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
