<script lang="ts">
  import { Monitor, Tablet, Smartphone } from '@lucide/svelte';

  type Viewport = 'desktop' | 'tablet' | 'mobile';

  interface Props {
    viewport: Viewport;
    onchange: (viewport: Viewport) => void;
  }

  let { viewport, onchange }: Props = $props();
</script>

<div class="gf-preview-controls">
  <button
    type="button"
    class="gf-preview-controls__btn {viewport === 'desktop' ? 'is-active' : ''}"
    onclick={() => onchange('desktop')}
    title="Desktop"
  >
    <Monitor size={16} />
  </button>
  <button
    type="button"
    class="gf-preview-controls__btn {viewport === 'tablet' ? 'is-active' : ''}"
    onclick={() => onchange('tablet')}
    title="Tablet"
  >
    <Tablet size={16} />
  </button>
  <button
    type="button"
    class="gf-preview-controls__btn {viewport === 'mobile' ? 'is-active' : ''}"
    onclick={() => onchange('mobile')}
    title="Mobile"
  >
    <Smartphone size={16} />
  </button>
</div>
