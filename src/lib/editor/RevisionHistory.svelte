<script lang="ts">
  import { onMount } from 'svelte';
  import { editorStore } from '../stores/editor.svelte';
  import { fetchRevisions, restoreRevision } from '../api';
  import type { FormRevision } from '../types';
  import { RotateCcw, Clock, Layers } from '@lucide/svelte';

  interface Props {
    onclose: () => void;
  }

  let { onclose }: Props = $props();

  let revisions = $state<FormRevision[]>([]);
  let isLoading = $state(true);
  let error = $state<string | null>(null);
  let restoringId = $state<number | null>(null);

  onMount(async () => {
    if (!editorStore.formId) return;
    try {
      revisions = await fetchRevisions(editorStore.formId);
    } catch (err: unknown) {
      error = err instanceof Error ? err.message : 'Failed to load revisions';
    } finally {
      isLoading = false;
    }
  });

  async function handleRestore(revisionId: number) {
    if (!editorStore.formId || restoringId) return;
    if (!confirm('Restore this revision? Your current changes will be replaced.')) return;
    restoringId = revisionId;
    try {
      const form = await restoreRevision(editorStore.formId, revisionId);
      editorStore.schema = form.schema;
      editorStore.settings = form.settings;
      onclose();
    } catch (err: unknown) {
      error = err instanceof Error ? err.message : 'Failed to restore revision';
    } finally {
      restoringId = null;
    }
  }

  function formatDate(dateStr: string): string {
    const d = new Date(dateStr + 'Z');
    return d.toLocaleDateString(undefined, {
      month: 'short',
      day: 'numeric',
      year: 'numeric',
    });
  }

  function formatTime(dateStr: string): string {
    const d = new Date(dateStr + 'Z');
    return d.toLocaleTimeString(undefined, {
      hour: '2-digit',
      minute: '2-digit',
    });
  }

  function getTimeAgo(dateStr: string): string {
    const now = Date.now();
    const then = new Date(dateStr + 'Z').getTime();
    const diffMs = now - then;
    const diffMin = Math.floor(diffMs / 60000);

    if (diffMin < 1) return 'Just now';
    if (diffMin < 60) return `${diffMin}m ago`;
    const diffHr = Math.floor(diffMin / 60);
    if (diffHr < 24) return `${diffHr}h ago`;
    const diffDay = Math.floor(diffHr / 24);
    if (diffDay < 7) return `${diffDay}d ago`;
    return formatDate(dateStr);
  }
</script>

<div class="gf-revisions">
  {#if isLoading}
    <div class="gf-revisions__empty">
      <span class="spinner is-active"></span>
      <p>Loading revisions...</p>
    </div>
  {:else if error}
    <div class="gf-revisions__empty">
      <p class="gf-revisions__error-text">{error}</p>
    </div>
  {:else if revisions.length === 0}
    <div class="gf-revisions__empty">
      <div class="gf-revisions__empty-icon">
        <Clock size={28} />
      </div>
      <p class="gf-revisions__empty-title">No revisions yet</p>
      <p class="gf-revisions__empty-hint">Revisions are created each time you save the form.</p>
    </div>
  {:else}
    <div class="gf-revisions__list">
      {#each revisions as rev, index (rev.id)}
        <div class="gf-revisions__card {index === 0 ? 'is-current' : ''}">
          <!-- Left accent -->
          <div class="gf-revisions__card-accent"></div>

          <div class="gf-revisions__card-body">
            <div class="gf-revisions__card-top">
              <div class="gf-revisions__card-title">
                <span class="gf-revisions__version">v{rev.version}</span>
                {#if index === 0}
                  <span class="gf-revisions__badge">Current</span>
                {/if}
              </div>
              <span class="gf-revisions__time-ago">{getTimeAgo(rev.created_at)}</span>
            </div>

            <div class="gf-revisions__card-meta">
              <span>
                <Clock size={11} />
                {formatDate(rev.created_at)}, {formatTime(rev.created_at)}
              </span>
              <span>
                <Layers size={11} />
                {rev.schema.fields.length} field{rev.schema.fields.length === 1 ? '' : 's'}
              </span>
            </div>

            {#if index !== 0}
              <div class="gf-revisions__card-actions">
                <button
                  type="button"
                  class="gf-revisions__restore-btn"
                  onclick={() => handleRestore(rev.id)}
                  disabled={restoringId === rev.id}
                >
                  <RotateCcw size={12} />
                  {restoringId === rev.id ? 'Restoring...' : 'Restore'}
                </button>
              </div>
            {/if}
          </div>
        </div>
      {/each}
    </div>
  {/if}
</div>
