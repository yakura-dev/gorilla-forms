<script lang="ts">
  import { editorStore } from '../stores/editor.svelte';
  import { wp } from '../api';
  import EmbedModal from './EmbedModal.svelte';
  import Button from '../components/Button.svelte';
  import {
    Undo2,
    Redo2,
    Save,
    Eye,
    Code2,
    Settings,
    History,
    ChevronDown,
    FileText,
    List,
    PenLine,
  } from '@lucide/svelte';

  let showEmbed = $state(false);
  let showTitleMenu = $state(false);
  let isRenaming = $state(false);
  let titleInputEl = $state<HTMLInputElement | null>(null);
  const isPublished = $derived(editorStore.formStatus === 'published');

  function handlePreview() {
    editorStore.save().then(() => {
      window.open(
        `${wp.adminUrl}admin-ajax.php?action=gorilla_forms_preview&id=${editorStore.formId}`,
        '_blank',
      );
    });
  }

  async function handlePublish() {
    editorStore.formStatus = 'published';
    await editorStore.save();
  }

  async function handleSaveDraft() {
    await editorStore.save();
  }

  function startRename() {
    showTitleMenu = false;
    isRenaming = true;
    // Focus the input after it renders
    setTimeout(() => titleInputEl?.focus(), 0);
  }

  function finishRename() {
    isRenaming = false;
  }

  function handleTitleKeydown(e: KeyboardEvent) {
    if (e.key === 'Enter') {
      finishRename();
    }
  }
</script>

<!-- Close dropdown when clicking outside -->
{#if showTitleMenu}
  <!-- svelte-ignore a11y_click_events_have_key_events -->
  <!-- svelte-ignore a11y_no_static_element_interactions -->
  <div class="gf-toolbar__menu-backdrop" onclick={() => (showTitleMenu = false)}></div>
{/if}

<div class="gf-toolbar">
  <div class="gf-toolbar__left">
    <div class="gf-toolbar__title-wrap">
      {#if isRenaming}
        <input
          bind:this={titleInputEl}
          type="text"
          class="gf-toolbar__title-input"
          value={editorStore.formTitle}
          oninput={(e) => (editorStore.formTitle = (e.target as HTMLInputElement).value)}
          onblur={finishRename}
          onkeydown={handleTitleKeydown}
          placeholder="Form title..."
        />
      {:else}
        <button
          type="button"
          class="gf-toolbar__title-btn"
          onclick={() => (showTitleMenu = !showTitleMenu)}
        >
          <span class="gf-toolbar__title-text">{editorStore.formTitle || 'Untitled Form'}</span>
          <ChevronDown size={14} />
        </button>
      {/if}

      {#if showTitleMenu}
        <div class="gf-toolbar__title-menu">
          <button type="button" class="gf-toolbar__menu-item" onclick={startRename}>
            <PenLine size={14} />
            Rename
          </button>
          <a href="#/forms" class="gf-toolbar__menu-item">
            <FileText size={14} />
            All Forms
          </a>
          <a href={'#/entries/' + editorStore.formId} class="gf-toolbar__menu-item">
            <List size={14} />
            Entries
          </a>
        </div>
      {/if}
    </div>
  </div>

  <div class="gf-toolbar__right">
    <!-- Embed -->
    <Button variant="ghost" onclick={() => (showEmbed = !showEmbed)} title="Embed form">
      <Code2 size={14} />
      Embed
    </Button>

    {#if showEmbed}
      <EmbedModal onclose={() => (showEmbed = false)} />
    {/if}

    <Button variant="ghost" title="Preview form" onclick={handlePreview}>
      <Eye size={14} />
      Preview
    </Button>

    <div class="gf-toolbar__divider"></div>

    <div class="gf-toolbar__history">
      <button
        type="button"
        class="gf-toolbar__icon-btn"
        disabled={!editorStore.canUndo}
        onclick={() => editorStore.undo()}
        title="Undo (Ctrl+Z)"
      >
        <Undo2 size={16} />
      </button>
      <button
        type="button"
        class="gf-toolbar__icon-btn"
        disabled={!editorStore.canRedo}
        onclick={() => editorStore.redo()}
        title="Redo (Ctrl+Shift+Z)"
      >
        <Redo2 size={16} />
      </button>
      <button
        type="button"
        class="gf-toolbar__icon-btn"
        onclick={() => (editorStore.showRevisions = true)}
        title="Revision History"
      >
        <History size={16} />
      </button>
    </div>

    {#if editorStore.saveMessage}
      <span class="gf-toolbar__save-msg">{editorStore.saveMessage}</span>
    {/if}

    <!-- Status badge -->
    {#if isPublished}
      <span class="gf-toolbar__status gf-toolbar__status--published">Published</span>
    {:else}
      <span class="gf-toolbar__status gf-toolbar__status--draft">Draft</span>
    {/if}

    {#if isPublished}
      <Button variant="primary" disabled={editorStore.isSaving} onclick={handleSaveDraft}>
        <Save size={14} />
        {editorStore.isSaving ? 'Saving...' : 'Update'}
      </Button>
    {:else}
      <Button variant="secondary" disabled={editorStore.isSaving} onclick={handleSaveDraft}>
        Save Draft
      </Button>
      <Button variant="primary" disabled={editorStore.isSaving} onclick={handlePublish}>
        {editorStore.isSaving ? 'Publishing...' : 'Publish'}
      </Button>
    {/if}

    <button
      type="button"
      class="gf-toolbar__gear-btn"
      onclick={() => (editorStore.rightPanelTab = 'form-settings')}
      title="Form Settings"
    >
      <Settings size={18} />
    </button>
  </div>
</div>
