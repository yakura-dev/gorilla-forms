<script lang="ts">
  import { editorStore } from '../stores/editor.svelte';
  import PreviewControls from './PreviewControls.svelte';

  type Viewport = 'desktop' | 'tablet' | 'mobile';
  let viewport = $state<Viewport>('desktop');

  const viewportWidths: Record<Viewport, string> = {
    desktop: '100%',
    tablet: '768px',
    mobile: '375px',
  };

  // Debounced schema for preview updates
  let previewSchema = $state('');
  let debounceTimer: ReturnType<typeof setTimeout> | null = null;

  $effect(() => {
    const schemaJson = JSON.stringify(editorStore.schema);
    if (debounceTimer) clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => {
      previewSchema = schemaJson;
    }, 300);
    // Cleanup timer on effect re-run or component destroy
    return () => {
      if (debounceTimer) clearTimeout(debounceTimer);
    };
  });

  const wpData = (window as Window & { yakuraGorillaFormsData?: { pluginUrl?: string } })
    .yakuraGorillaFormsData;

  const srcdoc = $derived(() => {
    if (!previewSchema) return '';
    const schemaB64 = btoa(unescape(encodeURIComponent(previewSchema)));
    const settingsB64 = btoa(unescape(encodeURIComponent(JSON.stringify(editorStore.settings))));
    const pluginUrl = wpData?.pluginUrl ?? '';
    return `<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="stylesheet" href="${pluginUrl}assets/css/yakura-gorilla-forms-frontend.css">
  <style>body { margin: 16px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; font-size: 14px; }</style>
</head>
<body>
  <div data-gf-form data-gf-form-id="0" data-gf-schema="${schemaB64}" data-gf-settings="${settingsB64}" data-gf-nonce="" data-gf-rest-url=""></div>
  <script src="${pluginUrl}assets/js/yakura-gorilla-forms-frontend.js">${'<'}/script>
</body>
</html>`;
  });
</script>

<div class="gf-live-preview">
  <div class="gf-live-preview__controls">
    <PreviewControls {viewport} onchange={(v) => (viewport = v)} />
  </div>
  <div
    class="gf-live-preview__frame"
    style="max-width: {viewportWidths[viewport]}; margin: 0 auto; transition: max-width 0.3s ease;"
  >
    {#if srcdoc()}
      <iframe
        class="gf-live-preview__iframe"
        srcdoc={srcdoc()}
        title="Form Preview"
        sandbox="allow-scripts"
      ></iframe>
    {:else}
      <div class="gf-live-preview__empty">Add fields to see a preview</div>
    {/if}
  </div>
</div>

<style>
  .gf-live-preview {
    display: flex;
    flex-direction: column;
    height: 100%;
  }
  .gf-live-preview__controls {
    padding: 8px 12px;
    border-bottom: 1px solid #e5e7eb;
    display: flex;
    justify-content: center;
  }
  .gf-live-preview__frame {
    flex: 1;
    overflow: auto;
    padding: 0;
  }
  .gf-live-preview__iframe {
    width: 100%;
    height: 100%;
    min-height: 400px;
    border: none;
    background: #fff;
  }
  .gf-live-preview__empty {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 200px;
    color: #9ca3af;
    font-size: 14px;
  }
</style>
