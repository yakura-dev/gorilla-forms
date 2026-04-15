<script lang="ts">
  import { onMount, untrack } from 'svelte';
  import { editorStore } from './stores/editor.svelte';
  import { router } from './router.svelte';
  import EditorToolbar from './editor/EditorToolbar.svelte';
  import FieldLibrary from './editor/FieldLibrary.svelte';
  import EditorCanvas from './editor/EditorCanvas.svelte';
  import FieldSettingsPanel from './editor/FieldSettingsPanel.svelte';
  import FormSettingsView from './editor/FormSettingsView.svelte';
  import SidePanel from './editor/SidePanel.svelte';
  import CommandPalette from './editor/CommandPalette.svelte';
  import RevisionHistory from './editor/RevisionHistory.svelte';

  interface Props {
    openSettings?: boolean;
  }

  let { openSettings = false }: Props = $props();

  // openSettings is intentionally used as an initial value — local state diverges from prop
  let showFormSettings = $state(untrack(() => openSettings));
  let showCommandPalette = $state(false);

  // Watch for toolbar triggering form settings
  $effect(() => {
    if (editorStore.rightPanelTab === 'form-settings') {
      showFormSettings = true;
      editorStore.rightPanelTab = 'fields';
    }
  });

  const formId = $derived(Number(router.params.id));

  onMount(() => {
    if (formId) {
      editorStore.load(formId);
    }

    function handleKeydown(e: KeyboardEvent) {
      if ((e.metaKey || e.ctrlKey) && e.key === 'z' && !e.shiftKey) {
        e.preventDefault();
        editorStore.undo();
      }
      if ((e.metaKey || e.ctrlKey) && e.key === 'z' && e.shiftKey) {
        e.preventDefault();
        editorStore.redo();
      }
      if ((e.metaKey || e.ctrlKey) && e.key === 's') {
        e.preventDefault();
        editorStore.save();
      }
      if (
        e.key === '/' &&
        !(
          e.target instanceof HTMLInputElement ||
          e.target instanceof HTMLTextAreaElement ||
          e.target instanceof HTMLSelectElement
        )
      ) {
        e.preventDefault();
        showCommandPalette = true;
      }
    }

    window.addEventListener('keydown', handleKeydown);
    return () => window.removeEventListener('keydown', handleKeydown);
  });
</script>

{#if editorStore.isLoading}
  <div class="gf-editor-loading">
    <span class="spinner is-active"></span>
    Loading form...
  </div>
{:else if editorStore.error && !editorStore.schema.fields}
  <div class="gf-editor-error">
    <p>{editorStore.error}</p>
    <a href="#/forms">Back to Forms</a>
  </div>
{:else}
  <EditorToolbar />

  {#if showFormSettings}
    <!-- Full-width form settings view -->
    <FormSettingsView onclose={() => (showFormSettings = false)} />
  {:else}
    <div class="gf-editor">
      <div class="gf-editor__canvas">
        <EditorCanvas />
      </div>
      <div class="gf-editor__sidebar">
        <!-- Search (always visible) -->
        <div class="gf-sidebar__search">
          <input type="search" class="gf-sidebar__search-input" placeholder="Search for a field" />
        </div>

        <!-- Tabs -->
        <div class="gf-sidebar__tabs">
          <button
            type="button"
            class="gf-sidebar__tab {editorStore.rightPanelTab === 'fields' ? 'is-active' : ''}"
            onclick={() => (editorStore.rightPanelTab = 'fields')}
          >
            Add Fields
          </button>
          <button
            type="button"
            class="gf-sidebar__tab {editorStore.rightPanelTab === 'settings' ? 'is-active' : ''}"
            onclick={() => (editorStore.rightPanelTab = 'settings')}
          >
            Field Settings
          </button>
        </div>

        <!-- Tab content -->
        {#if editorStore.rightPanelTab === 'fields'}
          <FieldLibrary />
        {:else if editorStore.rightPanelTab === 'settings'}
          {#if editorStore.selectedField}
            <FieldSettingsPanel />
          {:else}
            <div class="gf-sidebar__hint">Select a field to view its settings.</div>
          {/if}
        {/if}
      </div>

      <!-- Revision History side panel -->
      {#if editorStore.showRevisions}
        <SidePanel title="Revision History" onclose={() => (editorStore.showRevisions = false)}>
          <RevisionHistory onclose={() => (editorStore.showRevisions = false)} />
        </SidePanel>
      {/if}

      {#if showCommandPalette}
        <CommandPalette
          onselect={(type) => {
            editorStore.addField(type);
            showCommandPalette = false;
          }}
          onclose={() => (showCommandPalette = false)}
        />
      {/if}
    </div>
  {/if}
{/if}
