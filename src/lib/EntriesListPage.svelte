<script lang="ts">
  import { onMount } from 'svelte';
  import { SvelteSet } from 'svelte/reactivity';
  import { entriesStore } from './stores/entries.svelte';
  import { formsStore } from './stores/forms.svelte';
  import { router } from './router.svelte';
  import { wp, type Entry } from './api';
  import Button from './components/Button.svelte';

  const formId = $derived(Number(router.params.formId) || 0);

  const selectedIds = new SvelteSet<number>();
  let bulkAction = $state('');

  onMount(() => {
    if (formId) {
      entriesStore.load(formId);
    } else {
      formsStore.load();
    }
  });

  function formatDate(dateStr: string): string {
    if (!dateStr) return '';
    const date = new Date(dateStr + 'Z');
    return date.toLocaleDateString(undefined, {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  }

  function getFieldColumns(): string[] {
    if (!entriesStore.form?.schema?.fields) return [];
    return entriesStore.form.schema.fields
      .filter((f) => !['section', 'page_break', 'html', 'spacer', 'hidden'].includes(f.type))
      .slice(0, 4)
      .map((f) => f.id);
  }

  function getFieldLabel(fieldId: string): string {
    const field = entriesStore.form?.schema?.fields?.find((f) => f.id === fieldId);
    return field?.label ?? fieldId;
  }

  function displayValue(value: unknown): string {
    if (value === null || value === undefined || value === '') return '—';
    if (Array.isArray(value)) return value.join(', ');
    if (typeof value === 'object')
      return Object.values(value as Record<string, unknown>)
        .filter(Boolean)
        .join(' ');
    return String(value);
  }

  async function handleDelete(entry: Entry) {
    if (!confirm('Are you sure you want to delete this entry?')) return;
    await entriesStore.deleteEntry(entry.id);
  }

  function toggleSelectAll(e: Event) {
    const checked = (e.target as HTMLInputElement).checked;
    selectedIds.clear();
    if (checked) {
      entriesStore.entries.forEach((entry) => selectedIds.add(entry.id));
    }
  }

  function toggleSelect(id: number) {
    if (selectedIds.has(id)) {
      selectedIds.delete(id);
    } else {
      selectedIds.add(id);
    }
  }

  const fieldColumns = $derived(getFieldColumns());
  const allSelected = $derived(
    entriesStore.entries.length > 0 && selectedIds.size === entriesStore.entries.length,
  );

  $effect(() => {
    if (entriesStore.entries) {
      selectedIds.clear();
    }
  });
</script>

<div class="gf-page">
  {#if !formId}
    <!-- No form selected — show form picker -->
    <div class="gf-title-bar">
      <h1 class="gf-title-bar__heading">Entries</h1>
    </div>
    <p class="gf-entries-pick-hint">Select a form to view its entries.</p>
    {#if formsStore.forms.length === 0 && !formsStore.isLoading}
      <div class="gf-empty"><p>No forms found. Create a form first.</p></div>
    {:else}
      <table class="gf-table widefat striped">
        <thead
          ><tr
            ><th>Form</th><th class="gf-col-entries">Entries</th><th class="gf-col-actions-sm"
              >Actions</th
            ></tr
          ></thead
        >
        <tbody>
          {#each formsStore.forms as form (form.id)}
            <tr>
              <td
                ><a href={'#/entries/' + form.id} class="gf-form-link"
                  ><strong>{form.title}</strong></a
                ></td
              >
              <td class="gf-col-entries">{form.entry_count}</td>
              <td><a href={'#/entries/' + form.id} class="gf-link-btn">View Entries</a></td>
            </tr>
          {/each}
        </tbody>
      </table>
    {/if}
  {:else}
    <div class="gf-title-bar">
      <h1 class="gf-title-bar__heading">
        {#if entriesStore.form}
          Entries: {entriesStore.form.title}
        {:else}
          Entries
        {/if}
      </h1>
      <div class="gf-title-bar__actions">
        <Button
          variant="ghost"
          size="sm"
          onclick={() => window.open(`${wp.restUrl}forms/${formId}/entries/export`, '_blank')}
        >
          Export CSV
        </Button>
        <Button variant="ghost" size="sm" onclick={() => router.navigate('#/forms')}>
          Back to Forms
        </Button>
      </div>
    </div>

    {#if entriesStore.error}
      <div class="gf-notice gf-notice--error"><p>{entriesStore.error}</p></div>
    {/if}

    <!-- Status tabs -->
    <div class="gf-subheader">
      <ul class="gf-status-links">
        <li>
          <button
            type="button"
            class="gf-status-link {entriesStore.status === '' ? 'is-current' : ''}"
            onclick={() => entriesStore.setStatus('')}>All ({entriesStore.total})</button
          >
        </li>
        <li class="gf-sep">|</li>
        <li>
          <button
            type="button"
            class="gf-status-link {entriesStore.status === 'active' ? 'is-current' : ''}"
            onclick={() => entriesStore.setStatus('active')}>Active</button
          >
        </li>
        <li class="gf-sep">|</li>
        <li>
          <button
            type="button"
            class="gf-status-link {entriesStore.status === 'spam' ? 'is-current' : ''}"
            onclick={() => entriesStore.setStatus('spam')}>Spam</button
          >
        </li>
        <li class="gf-sep">|</li>
        <li>
          <button
            type="button"
            class="gf-status-link {entriesStore.status === 'trash' ? 'is-current' : ''}"
            onclick={() => entriesStore.setStatus('trash')}>Trash</button
          >
        </li>
      </ul>
    </div>

    <!-- Bulk actions -->
    <div class="gf-tablenav gf-tablenav--top">
      <div class="gf-tablenav__actions">
        <select class="gf-bulk-select" bind:value={bulkAction}>
          <option value="">Bulk actions</option>
          <option value="mark_read">Mark as Read</option>
          <option value="mark_spam">Mark as Spam</option>
          <option value="delete">Move to Trash</option>
        </select>
        <Button variant="secondary" size="sm" disabled={!bulkAction || selectedIds.size === 0}>
          Apply
        </Button>
      </div>
      <span class="gf-tablenav__count"
        >{entriesStore.total} {entriesStore.total === 1 ? 'item' : 'items'}</span
      >
    </div>

    {#if entriesStore.isLoading}
      <div class="gf-loading"><span class="spinner is-active"></span> Loading entries...</div>
    {:else if entriesStore.entries.length === 0}
      <div class="gf-empty"><p>No entries found.</p></div>
    {:else}
      <table class="gf-table widefat striped">
        <thead>
          <tr>
            <th class="gf-col-cb check-column">
              <input type="checkbox" checked={allSelected} onchange={toggleSelectAll} />
            </th>
            <th class="gf-col-star"></th>
            {#each fieldColumns as col (col)}
              <th>{getFieldLabel(col)}</th>
            {/each}
            <th class="gf-col-date">Date</th>
          </tr>
        </thead>
        <tbody>
          {#each entriesStore.entries as entry (entry.id)}
            <tr class={selectedIds.has(entry.id) ? 'is-selected' : ''}>
              <th class="check-column">
                <input
                  type="checkbox"
                  checked={selectedIds.has(entry.id)}
                  onchange={() => toggleSelect(entry.id)}
                />
              </th>
              <td class="gf-col-star">
                <button
                  type="button"
                  class="gf-star-btn {entry.is_starred ? 'is-starred' : ''}"
                  onclick={() => entriesStore.starEntry(entry.id, !entry.is_starred)}
                  title={entry.is_starred ? 'Unstar' : 'Star'}
                >
                  {entry.is_starred ? '\u2605' : '\u2606'}
                </button>
              </td>
              {#each fieldColumns as col (col)}
                <td>
                  {#if col === fieldColumns[0]}
                    <a href={'#/entries/' + formId + '/' + entry.id} class="gf-form-link">
                      <strong>{displayValue(entry.fields[col])}</strong>
                    </a>
                    <div class="gf-row-actions">
                      <span><a href={'#/entries/' + formId + '/' + entry.id}>View</a></span>
                      <span class="gf-row-actions__sep">|</span>
                      <span
                        ><button
                          type="button"
                          class="gf-link-btn gf-link-btn--trash"
                          onclick={() => handleDelete(entry)}>Delete</button
                        ></span
                      >
                    </div>
                  {:else}
                    {displayValue(entry.fields[col])}
                  {/if}
                </td>
              {/each}
              <td>{formatDate(entry.created_at)}</td>
            </tr>
          {/each}
        </tbody>
        <tfoot>
          <tr>
            <th class="gf-col-cb check-column">
              <input type="checkbox" checked={allSelected} onchange={toggleSelectAll} />
            </th>
            <th class="gf-col-star"></th>
            {#each fieldColumns as col (col)}
              <th>{getFieldLabel(col)}</th>
            {/each}
            <th class="gf-col-date">Date</th>
          </tr>
        </tfoot>
      </table>

      {#if entriesStore.totalPages > 1}
        <div class="gf-tablenav gf-tablenav--bottom">
          <div class="gf-pagination">
            <button
              type="button"
              class="gf-page-btn"
              disabled={entriesStore.page <= 1}
              onclick={() => entriesStore.setPage(entriesStore.page - 1)}>&lsaquo;</button
            >
            <span class="gf-page-info">{entriesStore.page} of {entriesStore.totalPages}</span>
            <button
              type="button"
              class="gf-page-btn"
              disabled={entriesStore.page >= entriesStore.totalPages}
              onclick={() => entriesStore.setPage(entriesStore.page + 1)}>&rsaquo;</button
            >
          </div>
        </div>
      {/if}
    {/if}
  {/if}
</div>
