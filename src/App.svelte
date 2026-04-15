<script lang="ts">
  import { router } from './lib/router.svelte';
  import { createForm } from './lib/api';
  import FormsListPage from './lib/FormsListPage.svelte';
  import FormEditorPage from './lib/FormEditorPage.svelte';
  import EntriesListPage from './lib/EntriesListPage.svelte';
  import SettingsPage from './lib/SettingsPage.svelte';
  import AnalyticsDashboardPage from './lib/AnalyticsDashboardPage.svelte';
  import Button from './lib/components/Button.svelte';

  // Handle "Add New" route — create blank form and redirect to editor
  $effect(() => {
    if (router.page === 'new') {
      createForm({ title: 'Untitled Form' })
        .then((form) => {
          router.navigate(`#/forms/${form.id}/edit`);
        })
        .catch(() => {
          router.navigate('#/forms');
        });
    }
  });

  let settingsTab = $state<'general' | 'import-export' | 'templates' | 'integrations'>('general');

  const showSubnav = $derived(
    router.page === 'entries' || router.page === 'entry-detail' || router.page === 'analytics',
  );

  async function handleAddNew() {
    try {
      const form = await createForm({ title: 'Untitled Form' });
      router.navigate(`#/forms/${form.id}/edit`);
    } catch {
      // silent
    }
  }
</script>

<div class="ygf">
  {#if router.page === 'form-edit' || router.page === 'form-settings'}
    <FormEditorPage openSettings={router.page === 'form-settings'} />
  {:else if router.page === 'new'}
    <div
      class="gf-body"
      style="display:flex;align-items:center;justify-content:center;min-height:60vh"
    >
      <div style="text-align:center;color:#8c8f94;font-size:14px">
        <span class="spinner is-active" style="float:none;margin:0 8px 0 0"></span>
        Creating form...
      </div>
    </div>
  {:else}
    <!-- Brand header -->
    <div
      class="gf-header {showSubnav || router.page === 'settings' || router.page === 'forms'
        ? 'gf-header--no-shadow'
        : ''}"
    >
      <div class="gf-header__inner">
        <div class="gf-header__brand">
          <span class="gf-header__wordmark">GORILLA FORMS</span>
        </div>
      </div>
    </div>

    {#if router.page === 'forms'}
      <div class="gf-subnav">
        <div class="gf-subnav__inner">
          <h2 class="gf-subnav__heading">Forms</h2>
          <Button variant="primary" size="sm" onclick={handleAddNew}>Add New</Button>
        </div>
      </div>
    {/if}

    <!-- Sub-navigation (below header, like GF's Edit / Settings / Entries tabs) -->
    {#if showSubnav}
      <div class="gf-subnav">
        <div class="gf-subnav__inner">
          <a href="#/forms" class="gf-subnav__link">Forms</a>
          <a
            href="#/entries"
            class="gf-subnav__link {router.page === 'entries' || router.page === 'entry-detail'
              ? 'is-active'
              : ''}">Entries</a
          >
          <a
            href={router.params.formId ? `#/analytics/${router.params.formId}` : '#/analytics'}
            class="gf-subnav__link {router.page === 'analytics' ? 'is-active' : ''}">Analytics</a
          >
        </div>
      </div>
    {/if}

    {#if router.page === 'settings'}
      <div class="gf-subnav">
        <div class="gf-subnav__inner">
          <button
            type="button"
            class="gf-subnav__link {settingsTab === 'general' ? 'is-active' : ''}"
            onclick={() => (settingsTab = 'general')}>General</button
          >
          <button
            type="button"
            class="gf-subnav__link {settingsTab === 'import-export' ? 'is-active' : ''}"
            onclick={() => (settingsTab = 'import-export')}>Import / Export</button
          >
          <button
            type="button"
            class="gf-subnav__link {settingsTab === 'templates' ? 'is-active' : ''}"
            onclick={() => (settingsTab = 'templates')}>Templates</button
          >
          <button
            type="button"
            class="gf-subnav__link {settingsTab === 'integrations' ? 'is-active' : ''}"
            onclick={() => (settingsTab = 'integrations')}>Integrations</button
          >
        </div>
      </div>
    {/if}

    <div class="gf-body">
      <div class="gf-body__inner">
        {#if router.page === 'forms'}
          <FormsListPage />
        {:else if router.page === 'entries'}
          <EntriesListPage />
        {:else if router.page === 'entry-detail'}
          <div class="gf-page">
            <div class="gf-title-bar">
              <h1 class="gf-title-bar__heading">Entry #{router.params.entryId}</h1>
              <div class="gf-title-bar__actions">
                <a href={'#/entries/' + router.params.formId} class="gf-back-link"
                  >Back to Entries</a
                >
              </div>
            </div>
            <p style="color:#50575e;font-size:14px">
              Entry detail view will be enhanced in Phase 2.
            </p>
          </div>
        {:else if router.page === 'analytics'}
          <AnalyticsDashboardPage />
        {:else if router.page === 'settings'}
          <SettingsPage activeTab={settingsTab} />
        {/if}
      </div>
    </div>
  {/if}
</div>
