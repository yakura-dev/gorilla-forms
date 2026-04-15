<script lang="ts">
  import { onMount } from 'svelte';
  import { editorStore } from '../stores/editor.svelte';
  import { wp } from '../api';
  import Button from '../components/Button.svelte';

  interface Feed {
    id: number;
    integration: string;
    feed_name: string;
    config: Record<string, unknown>;
    is_active: boolean;
  }

  interface Integration {
    id: string;
    name: string;
    icon: string;
    type: string;
    isConfigured: boolean;
    feedFields: Array<{
      name: string;
      label: string;
      type: string;
      options?: string[];
      default?: unknown;
      required?: boolean;
      description?: string;
    }>;
  }

  let feeds = $state<Feed[]>([]);
  let integrations = $state<Integration[]>([]);
  let isLoading = $state(true);
  let _editingFeed = $state<Feed | null>(null);
  let showAddModal = $state(false);
  let selectedIntegration = $state('');
  let newFeedName = $state('');
  let feedConfig = $state<Record<string, unknown>>({});

  onMount(async () => {
    await loadData();
  });

  async function loadData() {
    isLoading = true;
    try {
      const [feedsRes, intRes] = await Promise.all([
        fetch(`${wp.restUrl}forms/${editorStore.formId}/feeds`, {
          headers: { 'X-WP-Nonce': wp.nonce },
        }).then((r) => r.json()),
        fetch(`${wp.restUrl}integrations`, { headers: { 'X-WP-Nonce': wp.nonce } }).then((r) =>
          r.json(),
        ),
      ]);
      feeds = feedsRes;
      integrations = intRes;
    } catch {
      /* silent */
    } finally {
      isLoading = false;
    }
  }

  async function createFeed() {
    if (!selectedIntegration || !newFeedName) return;
    await fetch(`${wp.restUrl}forms/${editorStore.formId}/feeds`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': wp.nonce },
      body: JSON.stringify({
        integration: selectedIntegration,
        feed_name: newFeedName,
        config: feedConfig,
      }),
    });
    showAddModal = false;
    newFeedName = '';
    feedConfig = {};
    await loadData();
  }

  async function deleteFeed(id: number) {
    await fetch(`${wp.restUrl}feeds/${id}`, {
      method: 'DELETE',
      headers: { 'X-WP-Nonce': wp.nonce },
    });
    await loadData();
  }

  async function toggleFeed(feed: Feed) {
    await fetch(`${wp.restUrl}feeds/${feed.id}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': wp.nonce },
      body: JSON.stringify({ is_active: feed.is_active ? 0 : 1 }),
    });
    await loadData();
  }

  function getIntegrationName(id: string): string {
    return integrations.find((i) => i.id === id)?.name ?? id;
  }

  const selectedIntFields = $derived(
    integrations.find((i) => i.id === selectedIntegration)?.feedFields ?? [],
  );
</script>

{#if isLoading}
  <p class="gf-feed__hint">Loading feeds...</p>
{:else}
  <div class="gf-feed-list">
    {#if feeds.length === 0}
      <p class="gf-feed__hint">No integrations configured yet.</p>
    {:else}
      {#each feeds as feed (feed.id)}
        <div class="gf-feed-item gf-feed__row">
          <div>
            <strong class="gf-feed__name">{feed.feed_name}</strong>
            <span class="gf-feed__integration">{getIntegrationName(feed.integration)}</span>
          </div>
          <div class="gf-feed__actions">
            <button
              type="button"
              class="gf-settings-toggle {feed.is_active ? 'is-on' : ''}"
              onclick={() => toggleFeed(feed)}
              aria-label="Toggle feed active"
            >
              <span class="gf-settings-toggle__knob"></span>
            </button>
            <button
              type="button"
              class="gf-link-btn gf-link-btn--trash"
              onclick={() => deleteFeed(feed.id)}>Delete</button
            >
          </div>
        </div>
      {/each}
    {/if}

    <Button variant="secondary" onclick={() => (showAddModal = true)}>+ Add Integration</Button>
  </div>

  {#if showAddModal}
    <div class="gf-feed__modal">
      <h4 class="gf-feed__modal-title">Add Integration Feed</h4>

      <div class="gf-settings-field">
        <label class="gf-settings-label" for="gf-feed-integration">Integration</label>
        <select id="gf-feed-integration" class="gf-settings-input" bind:value={selectedIntegration}>
          <option value="">Select...</option>
          {#each integrations as int (int.id)}
            <option value={int.id}>{int.name}</option>
          {/each}
        </select>
      </div>

      <div class="gf-settings-field">
        <label class="gf-settings-label" for="gf-feed-name">Feed Name</label>
        <input
          id="gf-feed-name"
          type="text"
          class="gf-settings-input"
          bind:value={newFeedName}
          placeholder="e.g., Send to Slack"
        />
      </div>

      {#each selectedIntFields as field (field.name)}
        <div class="gf-settings-field">
          <label class="gf-settings-label" for="gf-feed-field-{field.name}">{field.label}</label>
          {#if field.type === 'select' && field.options}
            <select
              id="gf-feed-field-{field.name}"
              class="gf-settings-input"
              value={feedConfig[field.name] ?? field.default ?? ''}
              onchange={(e) =>
                (feedConfig = {
                  ...feedConfig,
                  [field.name]: (e.target as HTMLSelectElement).value,
                })}
            >
              {#each field.options as opt (opt)}
                <option value={opt}>{opt}</option>
              {/each}
            </select>
          {:else if field.type === 'textarea'}
            <textarea
              id="gf-feed-field-{field.name}"
              class="gf-settings-textarea"
              value={(feedConfig[field.name] as string) ?? ''}
              oninput={(e) =>
                (feedConfig = {
                  ...feedConfig,
                  [field.name]: (e.target as HTMLTextAreaElement).value,
                })}
              rows="3"
            ></textarea>
          {:else}
            <input
              id="gf-feed-field-{field.name}"
              type={field.type === 'password' ? 'password' : 'text'}
              class="gf-settings-input"
              value={feedConfig[field.name] ?? field.default ?? ''}
              oninput={(e) =>
                (feedConfig = {
                  ...feedConfig,
                  [field.name]: (e.target as HTMLInputElement).value,
                })}
            />
          {/if}
          {#if field.description}<p class="gf-settings-hint">{field.description}</p>{/if}
        </div>
      {/each}

      <div class="gf-feed__modal-actions">
        <Button
          variant="primary"
          disabled={!selectedIntegration || !newFeedName}
          onclick={createFeed}>Create Feed</Button
        >
        <Button variant="ghost" size="sm" onclick={() => (showAddModal = false)}>Cancel</Button>
      </div>
    </div>
  {/if}
{/if}
