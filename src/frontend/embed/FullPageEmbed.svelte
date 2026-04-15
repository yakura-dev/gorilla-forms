<script lang="ts">
  import type { Snippet } from 'svelte';
  interface Props {
    children: Snippet;
  }
  let { children }: Props = $props();
</script>

<div class="gf-embed-fullpage">
  {@render children()}
</div>

<style>
  .gf-embed-fullpage {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 999999;
    background: Canvas;
    color: CanvasText;
    overflow-y: auto;
    display: flex;
    align-items: center;
    justify-content: center;
  }
</style>
