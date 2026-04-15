<script lang="ts">
  import { onMount } from 'svelte';
  import { SvelteSet } from 'svelte/reactivity';
  import { formsStore } from './stores/forms.svelte';
  import { router } from './router.svelte';
  import { createForm, wp } from './api';
  import type { Form } from './types';
  import StatusBadge from './components/StatusBadge.svelte';
  import Button from './components/Button.svelte';

  let searchInput = $state('');
  const selectedIds = new SvelteSet<number>();
  let bulkAction = $state('');

  onMount(() => {
    formsStore.load();
  });

  function handleSearch() {
    formsStore.setSearch(searchInput);
  }

  function handleSearchKeydown(e: KeyboardEvent) {
    if (e.key === 'Enter') {
      handleSearch();
    }
  }

  async function handleAddNew() {
    try {
      const form = await createForm({ title: 'Untitled Form' });
      router.navigate(`#/forms/${form.id}/edit`);
    } catch (err: unknown) {
      formsStore.error = err instanceof Error ? err.message : 'Failed to create form';
    }
  }

  async function handleDuplicate(form: Form) {
    await formsStore.duplicateForm(form.id);
  }

  async function handleDelete(form: Form) {
    if (!confirm(`Are you sure you want to delete "${form.title}"?`)) return;
    await formsStore.deleteForm(form.id);
  }

  function handlePreview(form: Form) {
    window.open(
      `${wp.adminUrl}admin-ajax.php?action=gorilla_forms_preview&id=${form.id}`,
      '_blank',
    );
  }

  function toggleSelectAll(e: Event) {
    const checked = (e.target as HTMLInputElement).checked;
    selectedIds.clear();
    if (checked) {
      formsStore.forms.forEach((f) => selectedIds.add(f.id));
    }
  }

  function toggleSelect(id: number) {
    if (selectedIds.has(id)) {
      selectedIds.delete(id);
    } else {
      selectedIds.add(id);
    }
  }

  $effect(() => {
    // Clear selection when forms list changes
    if (formsStore.forms) {
      selectedIds.clear();
    }
  });
</script>

<div class="gf-page">
  {#if formsStore.error}
    <div class="gf-notice gf-notice--error">
      <p>{formsStore.error}</p>
    </div>
  {/if}

  <!-- Status filter links + Search -->
  <div class="gf-subheader">
    <ul class="gf-status-links">
      <li>
        <button
          type="button"
          class="gf-status-link {formsStore.status === '' ? 'is-current' : ''}"
          onclick={() => formsStore.setStatus('')}
        >
          All <span class="gf-count">({formsStore.counts.all})</span>
        </button>
      </li>
      <li class="gf-sep">|</li>
      <li>
        <button
          type="button"
          class="gf-status-link {formsStore.status === 'published' ? 'is-current' : ''}"
          onclick={() => formsStore.setStatus('published')}
        >
          Active <span class="gf-count">({formsStore.counts.published})</span>
        </button>
      </li>
      <li class="gf-sep">|</li>
      <li>
        <button
          type="button"
          class="gf-status-link {formsStore.status === 'draft' ? 'is-current' : ''}"
          onclick={() => formsStore.setStatus('draft')}
        >
          Inactive <span class="gf-count">({formsStore.counts.draft})</span>
        </button>
      </li>
      <li class="gf-sep">|</li>
      <li>
        <button
          type="button"
          class="gf-status-link {formsStore.status === 'archived' ? 'is-current' : ''}"
          onclick={() => formsStore.setStatus('archived')}
        >
          Trash <span class="gf-count">({formsStore.counts.archived})</span>
        </button>
      </li>
    </ul>

    <div class="gf-search-box">
      <input
        type="search"
        class="gf-search-input"
        placeholder=""
        value={searchInput}
        oninput={(e) => (searchInput = (e.target as HTMLInputElement).value)}
        onkeydown={handleSearchKeydown}
      />
      <Button variant="secondary" size="sm" onclick={handleSearch}>Search Forms</Button>
    </div>
  </div>

  <!-- Bulk actions + item count -->
  <div class="gf-tablenav gf-tablenav--top">
    <div class="gf-tablenav__actions">
      <select class="gf-bulk-select" bind:value={bulkAction}>
        <option value="">Bulk actions</option>
        <option value="activate">Mark as Active</option>
        <option value="deactivate">Mark as Inactive</option>
        <option value="duplicate">Duplicate</option>
        <option value="delete">Move to Trash</option>
      </select>
      <Button variant="secondary" size="sm" disabled={!bulkAction || selectedIds.size === 0}>
        Apply
      </Button>
    </div>
    <span class="gf-tablenav__count"
      >{formsStore.total} {formsStore.total === 1 ? 'item' : 'items'}</span
    >
  </div>

  {#if formsStore.isLoading}
    <div class="gf-loading">
      <span class="spinner is-active"></span>
      Loading forms...
    </div>
  {:else if formsStore.forms.length === 0 && !formsStore.search}
    <div class="gf-empty">
      <p>You don't have any forms yet. Let's get started!</p>
      <Button variant="primary" onclick={handleAddNew}>Create Your First Form</Button>
    </div>
  {:else if formsStore.forms.length === 0}
    <div class="gf-empty">
      <p>No forms found matching your search.</p>
    </div>
  {:else}
    <!-- Forms table -->
    <table class="gf-table widefat striped">
      <thead>
        <tr>
          <td class="gf-col-cb check-column">
            <input
              type="checkbox"
              checked={selectedIds.size === formsStore.forms.length && formsStore.forms.length > 0}
              onchange={toggleSelectAll}
            />
          </td>
          <th class="gf-col-status">Status</th>
          <th class="gf-col-title">Title</th>
          <th class="gf-col-id">ID</th>
          <th class="gf-col-entries">Entries</th>
          <th class="gf-col-views">Views</th>
          <th class="gf-col-conversion">Conversion</th>
        </tr>
      </thead>
      <tbody>
        {#each formsStore.forms as form (form.id)}
          <tr class={selectedIds.has(form.id) ? 'is-selected' : ''}>
            <th class="check-column">
              <input
                type="checkbox"
                checked={selectedIds.has(form.id)}
                onchange={() => toggleSelect(form.id)}
              />
            </th>
            <td class="gf-col-status">
              <StatusBadge
                status={form.status === 'published'
                  ? 'published'
                  : form.status === 'archived'
                    ? 'archived'
                    : 'draft'}
              />
            </td>
            <td class="gf-col-title">
              <a href={'#/forms/' + form.id + '/edit'} class="gf-form-link">
                <strong>{form.title}</strong>
              </a>
              <div class="gf-row-actions">
                <span><a href={'#/forms/' + form.id + '/edit'}>Edit</a></span>
                <span class="gf-row-actions__sep">|</span>
                <span><a href={'#/forms/' + form.id + '/settings'}>Settings</a></span>
                <span class="gf-row-actions__sep">|</span>
                <span><a href={'#/entries/' + form.id}>Entries</a></span>
                <span class="gf-row-actions__sep">|</span>
                <span
                  ><button type="button" class="gf-link-btn" onclick={() => handlePreview(form)}
                    >Preview</button
                  ></span
                >
                <span class="gf-row-actions__sep">|</span>
                <span
                  ><button type="button" class="gf-link-btn" onclick={() => handleDuplicate(form)}
                    >Duplicate</button
                  ></span
                >
                <span class="gf-row-actions__sep">|</span>
                <span
                  ><button
                    type="button"
                    class="gf-link-btn gf-link-btn--trash"
                    onclick={() => handleDelete(form)}>Trash</button
                  ></span
                >
              </div>
            </td>
            <td class="gf-col-id">{form.id}</td>
            <td class="gf-col-entries">
              {#if form.entry_count > 0}
                <a href={'#/entries/' + form.id}>{form.entry_count}</a>
              {:else}
                0
              {/if}
            </td>
            <td class="gf-col-views">0</td>
            <td class="gf-col-conversion">0%</td>
          </tr>
        {/each}
      </tbody>
      <tfoot>
        <tr>
          <td class="gf-col-cb check-column">
            <input type="checkbox" />
          </td>
          <th class="gf-col-status">Status</th>
          <th class="gf-col-title">Title</th>
          <th class="gf-col-id">ID</th>
          <th class="gf-col-entries">Entries</th>
          <th class="gf-col-views">Views</th>
          <th class="gf-col-conversion">Conversion</th>
        </tr>
      </tfoot>
    </table>

    {#if formsStore.totalPages > 1}
      <div class="gf-tablenav gf-tablenav--bottom">
        <div class="gf-pagination">
          <button
            type="button"
            class="gf-page-btn"
            disabled={formsStore.page <= 1}
            onclick={() => formsStore.setPage(1)}
            title="First page">&laquo;</button
          >
          <button
            type="button"
            class="gf-page-btn"
            disabled={formsStore.page <= 1}
            onclick={() => formsStore.setPage(formsStore.page - 1)}
            title="Previous page">&lsaquo;</button
          >
          <span class="gf-page-info">{formsStore.page} of {formsStore.totalPages}</span>
          <button
            type="button"
            class="gf-page-btn"
            disabled={formsStore.page >= formsStore.totalPages}
            onclick={() => formsStore.setPage(formsStore.page + 1)}
            title="Next page">&rsaquo;</button
          >
          <button
            type="button"
            class="gf-page-btn"
            disabled={formsStore.page >= formsStore.totalPages}
            onclick={() => formsStore.setPage(formsStore.totalPages)}
            title="Last page">&raquo;</button
          >
        </div>
      </div>
    {/if}
  {/if}
</div>
