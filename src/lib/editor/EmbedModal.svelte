<script lang="ts">
  import { editorStore } from '../stores/editor.svelte';
  import { wp } from '../api';
  import SidePanel from './SidePanel.svelte';
  import { Copy, Search } from '@lucide/svelte';

  interface Props {
    onclose: () => void;
  }

  let { onclose }: Props = $props();

  const shortcode = $derived(`[yakura-gorilla-forms id="${editorStore.formId}"]`);
  let copied = $state(false);

  // Add to existing
  let contentType = $state<'page' | 'post'>('page');
  let pages = $state<Array<{ id: number; title: string }>>([]);
  let selectedPageId = $state('');
  let pickerOpen = $state(false);
  let pickerSearch = $state('');

  const filteredPages = $derived(
    pickerSearch
      ? pages.filter((p) => p.title.toLowerCase().includes(pickerSearch.toLowerCase()))
      : pages,
  );

  // Create new
  let newContentType = $state<'page' | 'post'>('page');
  let newPageName = $state('');
  let creating = $state(false);

  async function loadPages() {
    try {
      const endpoint = contentType === 'page' ? 'pages' : 'posts';
      const res = await fetch(
        `${wp.restUrl.replace('yakura-gorilla-forms/v1/', '')}wp/v2/${endpoint}?per_page=50&status=publish,draft&orderby=title&order=asc`,
        {
          headers: { 'X-WP-Nonce': wp.nonce },
        },
      );
      const data = await res.json();
      pages = data.map((p: { id: number; title: { rendered: string } }) => ({
        id: p.id,
        title: p.title.rendered || `(No title) #${p.id}`,
      }));
    } catch {
      pages = [];
    }
  }

  $effect(() => {
    if (contentType) loadPages();
  });

  async function insertIntoExisting() {
    if (!selectedPageId) return;
    const endpoint = contentType === 'page' ? 'pages' : 'posts';
    try {
      const res = await fetch(
        `${wp.restUrl.replace('yakura-gorilla-forms/v1/', '')}wp/v2/${endpoint}/${selectedPageId}`,
        {
          headers: { 'X-WP-Nonce': wp.nonce },
        },
      );
      const post = await res.json();
      const newContent = (post.content?.raw ?? '') + '\n\n' + shortcode;
      await fetch(
        `${wp.restUrl.replace('yakura-gorilla-forms/v1/', '')}wp/v2/${endpoint}/${selectedPageId}`,
        {
          method: 'PUT',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': wp.nonce },
          body: JSON.stringify({ content: newContent }),
        },
      );
      window.open(`${wp.adminUrl}post.php?post=${selectedPageId}&action=edit`, '_blank');
      onclose();
    } catch {
      alert('Failed to insert form.');
    }
  }

  async function createNew() {
    if (!newPageName.trim()) return;
    creating = true;
    const endpoint = newContentType === 'page' ? 'pages' : 'posts';
    try {
      const res = await fetch(
        `${wp.restUrl.replace('yakura-gorilla-forms/v1/', '')}wp/v2/${endpoint}`,
        {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': wp.nonce },
          body: JSON.stringify({ title: newPageName, content: shortcode, status: 'draft' }),
        },
      );
      const post = await res.json();
      window.open(`${wp.adminUrl}post.php?post=${post.id}&action=edit`, '_blank');
      onclose();
    } catch {
      alert('Failed to create page.');
    } finally {
      creating = false;
    }
  }

  function copyShortcode() {
    navigator.clipboard.writeText(shortcode);
    copied = true;
    setTimeout(() => (copied = false), 2000);
  }
</script>

<SidePanel title="Embed Form" {onclose}>
  <span class="gf-embed__badge">Form ID: {editorStore.formId}</span>

  <hr class="gf-embed__divider" />

  <!-- Add to Existing -->
  <h4 class="gf-embed__heading">Add to Existing Content</h4>
  <div class="gf-embed__radio-group">
    <label class="gf-embed__radio"
      ><input
        type="radio"
        name="ct"
        value="page"
        checked={contentType === 'page'}
        onchange={() => (contentType = 'page')}
      /> Page</label
    >
    <label class="gf-embed__radio"
      ><input
        type="radio"
        name="ct"
        value="post"
        checked={contentType === 'post'}
        onchange={() => (contentType = 'post')}
      /> Post</label
    >
  </div>

  <div class="gf-embed-picker">
    <button
      type="button"
      class="gf-embed-picker__trigger"
      onclick={() => (pickerOpen = !pickerOpen)}
    >
      <span class="gf-embed-picker__text"
        >{selectedPageId
          ? pages.find((p) => String(p.id) === selectedPageId)?.title
          : `Select a ${contentType === 'page' ? 'Page' : 'Post'}`}</span
      >
      <svg
        class="gf-embed-picker__chevron {pickerOpen ? 'is-open' : ''}"
        width="12"
        height="12"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        ><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg
      >
    </button>
    {#if pickerOpen}
      <div class="gf-embed-picker__dropdown">
        <div class="gf-embed-picker__search-wrap">
          <input
            type="text"
            class="gf-embed-picker__search"
            placeholder="Search all {contentType === 'page' ? 'pages' : 'posts'}"
            bind:value={pickerSearch}
          />
          <Search class="gf-embed-picker__search-icon" size={14} />
        </div>
        <ul class="gf-embed-picker__list">
          {#each filteredPages as page (page.id)}
            <li>
              <button
                type="button"
                class="gf-embed-picker__item {String(page.id) === selectedPageId
                  ? 'is-selected'
                  : ''}"
                onclick={() => {
                  selectedPageId = String(page.id);
                  pickerOpen = false;
                }}
              >
                {page.title}
              </button>
            </li>
          {:else}
            <li class="gf-embed-picker__empty">No results found</li>
          {/each}
        </ul>
      </div>
    {/if}
  </div>

  <button
    type="button"
    class="gf-embed__btn"
    disabled={!selectedPageId}
    onclick={insertIntoExisting}>Insert Form</button
  >

  <hr class="gf-embed__divider" />

  <!-- Create New -->
  <h4 class="gf-embed__heading">Create New</h4>
  <div class="gf-embed__radio-group">
    <label class="gf-embed__radio"
      ><input
        type="radio"
        name="nt"
        value="page"
        checked={newContentType === 'page'}
        onchange={() => (newContentType = 'page')}
      /> Page</label
    >
    <label class="gf-embed__radio"
      ><input
        type="radio"
        name="nt"
        value="post"
        checked={newContentType === 'post'}
        onchange={() => (newContentType = 'post')}
      /> Post</label
    >
  </div>
  <input
    type="text"
    class="gf-embed__input"
    placeholder="Enter Page Name"
    bind:value={newPageName}
  />
  <button
    type="button"
    class="gf-embed__btn"
    disabled={!newPageName.trim() || creating}
    onclick={createNew}>{creating ? 'Creating...' : 'Create'}</button
  >

  <hr class="gf-embed__divider" />

  <!-- Shortcode -->
  <h4 class="gf-embed__heading">Not Using the Block Editor?</h4>
  <p class="gf-embed__hint">Copy and paste the shortcode within your page builder.</p>
  <button type="button" class="gf-embed__copy-btn" onclick={copyShortcode}>
    <Copy size={14} />
    {copied ? 'Copied!' : 'Copy Shortcode'}
  </button>
</SidePanel>
