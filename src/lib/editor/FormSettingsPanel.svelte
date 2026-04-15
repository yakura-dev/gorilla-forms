<script lang="ts">
  import { editorStore } from '../stores/editor.svelte';
  import NotificationSettings from './NotificationSettings.svelte';
  import ConfirmationSettings from './ConfirmationSettings.svelte';
  import FeedSettings from './FeedSettings.svelte';

  let openSection = $state<string>('notifications');
</script>

<div class="gf-form-settings">
  <!-- Notifications -->
  <div class="gf-settings-accordion">
    <button
      type="button"
      class="gf-settings-accordion__header"
      onclick={() => (openSection = openSection === 'notifications' ? '' : 'notifications')}
    >
      <span>Notifications</span>
      <svg
        class="gf-settings-accordion__chevron {openSection === 'notifications' ? 'is-open' : ''}"
        width="14"
        height="14"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        ><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg
      >
    </button>
    {#if openSection === 'notifications'}
      <div class="gf-settings-accordion__body">
        <NotificationSettings />
      </div>
    {/if}
  </div>

  <!-- Confirmations -->
  <div class="gf-settings-accordion">
    <button
      type="button"
      class="gf-settings-accordion__header"
      onclick={() => (openSection = openSection === 'confirmations' ? '' : 'confirmations')}
    >
      <span>Confirmations</span>
      <svg
        class="gf-settings-accordion__chevron {openSection === 'confirmations' ? 'is-open' : ''}"
        width="14"
        height="14"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        ><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg
      >
    </button>
    {#if openSection === 'confirmations'}
      <div class="gf-settings-accordion__body">
        <ConfirmationSettings />
      </div>
    {/if}
  </div>

  <!-- Appearance -->
  <div class="gf-settings-accordion">
    <button
      type="button"
      class="gf-settings-accordion__header"
      onclick={() => (openSection = openSection === 'appearance' ? '' : 'appearance')}
    >
      <span>Appearance</span>
      <svg
        class="gf-settings-accordion__chevron {openSection === 'appearance' ? 'is-open' : ''}"
        width="14"
        height="14"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        ><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg
      >
    </button>
    {#if openSection === 'appearance'}
      <div class="gf-settings-accordion__body">
        <div class="gf-settings-field">
          <label class="gf-settings-label" for="gf-form-theme">Form Theme</label>
          <select
            id="gf-form-theme"
            class="gf-settings-input"
            value={editorStore.settings.theme ?? 'light'}
            onchange={(e) =>
              editorStore.updateSettings({ theme: (e.target as HTMLSelectElement).value })}
          >
            <option value="light">Light</option>
            <option value="dark">Dark</option>
            <option value="auto">Auto (follows system)</option>
          </select>
          <p class="gf-settings-help">Controls the color scheme of the public form.</p>
        </div>
      </div>
    {/if}
  </div>

  <!-- Integrations -->
  <div class="gf-settings-accordion">
    <button
      type="button"
      class="gf-settings-accordion__header"
      onclick={() => (openSection = openSection === 'integrations' ? '' : 'integrations')}
    >
      <span>Integrations</span>
      <svg
        class="gf-settings-accordion__chevron {openSection === 'integrations' ? 'is-open' : ''}"
        width="14"
        height="14"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        ><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg
      >
    </button>
    {#if openSection === 'integrations'}
      <div class="gf-settings-accordion__body">
        <FeedSettings />
      </div>
    {/if}
  </div>

  <!-- Form Restrictions -->
  <div class="gf-settings-accordion">
    <button
      type="button"
      class="gf-settings-accordion__header"
      onclick={() => (openSection = openSection === 'restrictions' ? '' : 'restrictions')}
    >
      <span>Restrictions</span>
      <svg
        class="gf-settings-accordion__chevron {openSection === 'restrictions' ? 'is-open' : ''}"
        width="14"
        height="14"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        ><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg
      >
    </button>
    {#if openSection === 'restrictions'}
      <div class="gf-settings-accordion__body">
        <div class="gf-settings-field">
          <label class="gf-settings-label" for="gf-submit-text">Submit Button Text</label>
          <input
            id="gf-submit-text"
            type="text"
            class="gf-settings-input"
            value={editorStore.schema.confirmations?.[0] ? 'Submit' : 'Submit'}
            placeholder="Submit"
          />
        </div>
        <label class="gf-settings-checkbox">
          <input type="checkbox" />
          <span>Require user to be logged in</span>
        </label>
        <label class="gf-settings-checkbox" style="margin-top:8px">
          <input type="checkbox" />
          <span>Limit number of entries</span>
        </label>
        <label class="gf-settings-checkbox" style="margin-top:8px">
          <input type="checkbox" />
          <span>Schedule form</span>
        </label>
      </div>
    {/if}
  </div>
</div>
