<script lang="ts">
  import { editorStore } from '../stores/editor.svelte';
  import { Settings, Bell, CheckCircle, Shield, Palette, Rss, ArrowLeft } from '@lucide/svelte';
  import NotificationSettings from './NotificationSettings.svelte';
  import ConfirmationSettings from './ConfirmationSettings.svelte';
  import FeedSettings from './FeedSettings.svelte';
  import Button from '../components/Button.svelte';
  import Toggle from '../components/Toggle.svelte';

  interface Props {
    onclose: () => void;
  }

  let { onclose }: Props = $props();

  let activeTab = $state<string>('general');
  let saveMessage = $state<string | null>(null);
  let isSaving = $state(false);

  // ── Local draft state (only committed on Save) ──
  let draftTitle = $state(editorStore.formTitle);
  let draftSettings = $state<Record<string, unknown>>({ ...editorStore.settings });

  // Track if draft differs from store
  const isDirty = $derived(
    draftTitle !== editorStore.formTitle ||
      JSON.stringify(draftSettings) !== JSON.stringify(editorStore.settings),
  );

  function updateDraft(changes: Record<string, unknown>) {
    draftSettings = { ...draftSettings, ...changes };
  }

  async function handleSave() {
    isSaving = true;
    saveMessage = null;

    // Commit draft to store
    editorStore.formTitle = draftTitle;
    editorStore.settings = { ...draftSettings };

    // Persist to server
    await editorStore.save();

    isSaving = false;
    saveMessage = 'Settings saved.';
    setTimeout(() => (saveMessage = null), 3000);
  }

  const tabs = [
    { id: 'general', label: 'Form Settings', icon: Settings },
    { id: 'confirmations', label: 'Confirmations', icon: CheckCircle },
    { id: 'notifications', label: 'Notifications', icon: Bell },
    { id: 'restrictions', label: 'Restrictions', icon: Shield },
    { id: 'appearance', label: 'Appearance', icon: Palette },
    { id: 'feeds', label: 'Feeds', icon: Rss },
  ];
</script>

{#snippet saveBar()}
  <div class="gf-settings-view__save-bar">
    <Button variant="primary" disabled={isSaving} onclick={handleSave}>
      {isSaving ? 'Saving...' : 'Save Settings'}
    </Button>
    {#if isDirty}
      <span class="gf-settings-view__unsaved-msg">You have unsaved changes.</span>
    {/if}
    {#if saveMessage}
      <span class="gf-settings-view__save-msg">{saveMessage}</span>
    {/if}
  </div>
{/snippet}

<div class="gf-settings-view">
  <!-- Left nav -->
  <nav class="gf-settings-view__nav">
    <button type="button" class="gf-settings-view__back" onclick={onclose}>
      <ArrowLeft size={14} />
      Back to Editor
    </button>

    <ul class="gf-settings-view__nav-list">
      {#each tabs as tab (tab.id)}
        <li>
          <button
            type="button"
            class="gf-settings-view__nav-item {activeTab === tab.id ? 'is-active' : ''}"
            onclick={() => (activeTab = tab.id)}
          >
            <tab.icon size={16} />
            {tab.label}
          </button>
        </li>
      {/each}
    </ul>
  </nav>

  <!-- Content area -->
  <div class="gf-settings-view__main">
    <!-- Content header bar -->
    <div class="gf-settings-view__header">
      <h2 class="gf-settings-view__header-title">
        {tabs.find((t) => t.id === activeTab)?.label}
      </h2>
    </div>

    <div class="gf-settings-view__content">
      <div class="gf-settings-view__panel">
        {#if activeTab === 'general'}
          <div class="gf-settings-view__section">
            <div class="gf-settings-view__field">
              <label class="gf-settings-view__label" for="gf-form-title">Form Title</label>
              <input
                id="gf-form-title"
                type="text"
                class="gf-settings-view__input"
                value={draftTitle}
                oninput={(e) => (draftTitle = (e.target as HTMLInputElement).value)}
              />
            </div>

            <div class="gf-settings-view__field">
              <label class="gf-settings-view__label" for="gf-form-description"
                >Form Description</label
              >
              <textarea
                id="gf-form-description"
                class="gf-settings-view__textarea"
                value={(draftSettings.description as string) ?? ''}
                oninput={(e) =>
                  updateDraft({ description: (e.target as HTMLTextAreaElement).value })}
                rows="3"
                placeholder="A brief description of this form (optional)"
              ></textarea>
            </div>

            <div class="gf-settings-view__field">
              <label class="gf-settings-view__label" for="gf-submit-button-text"
                >Submit Button Text</label
              >
              <input
                id="gf-submit-button-text"
                type="text"
                class="gf-settings-view__input"
                value={draftSettings.submitText ?? 'Submit'}
                oninput={(e) => updateDraft({ submitText: (e.target as HTMLInputElement).value })}
                placeholder="Submit"
              />
            </div>

            <div class="gf-settings-view__field">
              <label class="gf-settings-view__label" for="gf-form-layout">Form Layout</label>
              <select
                id="gf-form-layout"
                class="gf-settings-view__input"
                value={draftSettings.layout ?? 'standard'}
                onchange={(e) => updateDraft({ layout: (e.target as HTMLSelectElement).value })}
              >
                <option value="standard">Standard</option>
                <option value="conversational">Conversational</option>
                <option value="multi-step">Multi-step</option>
              </select>
              <p class="gf-settings-view__help">Controls how the form is presented to users.</p>
            </div>

            <div class="gf-settings-view__field">
              <label class="gf-settings-view__label" for="gf-label-placement">Label Placement</label
              >
              <select
                id="gf-label-placement"
                class="gf-settings-view__input"
                value={draftSettings.labelPlacement ?? 'top'}
                onchange={(e) =>
                  updateDraft({ labelPlacement: (e.target as HTMLSelectElement).value })}
              >
                <option value="top">Top aligned</option>
                <option value="left">Left aligned</option>
                <option value="hidden">Hidden</option>
              </select>
            </div>

            <div class="gf-settings-view__field">
              <label class="gf-settings-view__label" for="gf-description-placement"
                >Description Placement</label
              >
              <select
                id="gf-description-placement"
                class="gf-settings-view__input"
                value={draftSettings.descriptionPlacement ?? 'below'}
                onchange={(e) =>
                  updateDraft({ descriptionPlacement: (e.target as HTMLSelectElement).value })}
              >
                <option value="below">Below inputs</option>
                <option value="above">Above inputs</option>
              </select>
            </div>

            <div class="gf-settings-view__field">
              <label class="gf-settings-view__label" for="gf-css-class">CSS Class Name</label>
              <input
                id="gf-css-class"
                type="text"
                class="gf-settings-view__input"
                value={draftSettings.cssClass ?? ''}
                oninput={(e) => updateDraft({ cssClass: (e.target as HTMLInputElement).value })}
                placeholder="Optional custom CSS class"
              />
              <p class="gf-settings-view__help">
                Add custom CSS classes to the form wrapper element.
              </p>
            </div>

            {@render saveBar()}
          </div>
        {:else if activeTab === 'confirmations'}
          <div class="gf-settings-view__section">
            <ConfirmationSettings />
          </div>
        {:else if activeTab === 'notifications'}
          <div class="gf-settings-view__section">
            <NotificationSettings />
          </div>
        {:else if activeTab === 'restrictions'}
          <div class="gf-settings-view__section">
            <Toggle
              label="Require user to be logged in"
              description="Only logged-in WordPress users can submit this form."
              checked={!!draftSettings.requireLogin}
              onchange={(v) => updateDraft({ requireLogin: v })}
            />

            {#if draftSettings.requireLogin}
              <div class="gf-settings-view__field gf-settings-view__field--indent">
                <label class="gf-settings-view__label" for="gf-logged-out-message"
                  >Logged-out Message</label
                >
                <textarea
                  id="gf-logged-out-message"
                  class="gf-settings-view__textarea"
                  value={(draftSettings.requireLoginMessage as string) ??
                    'You must be logged in to submit this form.'}
                  oninput={(e) =>
                    updateDraft({ requireLoginMessage: (e.target as HTMLTextAreaElement).value })}
                  rows="2"
                ></textarea>
              </div>
            {/if}

            <Toggle
              label="Limit number of entries"
              description="Stop accepting submissions after a set number."
              checked={!!draftSettings.limitEntries}
              onchange={(v) => updateDraft({ limitEntries: v })}
            />

            {#if draftSettings.limitEntries}
              <div class="gf-settings-view__field gf-settings-view__field--indent">
                <label class="gf-settings-view__label" for="gf-max-entries">Maximum Entries</label>
                <input
                  id="gf-max-entries"
                  type="number"
                  class="gf-settings-view__input gf-settings-view__input--short"
                  value={draftSettings.maxEntries ?? 100}
                  oninput={(e) =>
                    updateDraft({ maxEntries: Number((e.target as HTMLInputElement).value) })}
                  min="1"
                />
              </div>
              <div class="gf-settings-view__field gf-settings-view__field--indent">
                <label class="gf-settings-view__label" for="gf-limit-reached-message"
                  >Limit Reached Message</label
                >
                <textarea
                  id="gf-limit-reached-message"
                  class="gf-settings-view__textarea"
                  value={(draftSettings.limitMessage as string) ??
                    'This form is no longer accepting submissions.'}
                  oninput={(e) =>
                    updateDraft({ limitMessage: (e.target as HTMLTextAreaElement).value })}
                  rows="2"
                ></textarea>
              </div>
            {/if}

            <Toggle
              label="Schedule form"
              description="Only accept submissions within a date range."
              checked={!!draftSettings.scheduleForm}
              onchange={(v) => updateDraft({ scheduleForm: v })}
            />

            {#if draftSettings.scheduleForm}
              <div class="gf-settings-view__row gf-settings-view__field--indent">
                <div class="gf-settings-view__field">
                  <label class="gf-settings-view__label" for="gf-start-date">Start Date</label>
                  <input
                    id="gf-start-date"
                    type="datetime-local"
                    class="gf-settings-view__input"
                    value={draftSettings.scheduleStart ?? ''}
                    oninput={(e) =>
                      updateDraft({ scheduleStart: (e.target as HTMLInputElement).value })}
                  />
                </div>
                <div class="gf-settings-view__field">
                  <label class="gf-settings-view__label" for="gf-end-date">End Date</label>
                  <input
                    id="gf-end-date"
                    type="datetime-local"
                    class="gf-settings-view__input"
                    value={draftSettings.scheduleEnd ?? ''}
                    oninput={(e) =>
                      updateDraft({ scheduleEnd: (e.target as HTMLInputElement).value })}
                  />
                </div>
              </div>
              <div class="gf-settings-view__field gf-settings-view__field--indent">
                <label class="gf-settings-view__label" for="gf-pending-message"
                  >Pending Message</label
                >
                <textarea
                  id="gf-pending-message"
                  class="gf-settings-view__textarea"
                  value={(draftSettings.schedulePendingMessage as string) ??
                    'This form is not yet available.'}
                  oninput={(e) =>
                    updateDraft({
                      schedulePendingMessage: (e.target as HTMLTextAreaElement).value,
                    })}
                  rows="2"
                ></textarea>
              </div>
              <div class="gf-settings-view__field gf-settings-view__field--indent">
                <label class="gf-settings-view__label" for="gf-expired-message"
                  >Expired Message</label
                >
                <textarea
                  id="gf-expired-message"
                  class="gf-settings-view__textarea"
                  value={(draftSettings.scheduleExpiredMessage as string) ??
                    'This form is no longer accepting submissions.'}
                  oninput={(e) =>
                    updateDraft({
                      scheduleExpiredMessage: (e.target as HTMLTextAreaElement).value,
                    })}
                  rows="2"
                ></textarea>
              </div>
            {/if}

            <Toggle
              label="Enable anti-spam honeypot"
              description="Adds a hidden field to catch bots. Enabled by default."
              checked={draftSettings.honeypot !== false}
              onchange={(v) => updateDraft({ honeypot: v })}
            />

            {@render saveBar()}
          </div>
        {:else if activeTab === 'appearance'}
          <div class="gf-settings-view__section">
            <div class="gf-settings-view__field">
              <label class="gf-settings-view__label" for="gf-form-theme">Form Theme</label>
              <select
                id="gf-form-theme"
                class="gf-settings-view__input"
                value={draftSettings.theme ?? 'light'}
                onchange={(e) => updateDraft({ theme: (e.target as HTMLSelectElement).value })}
              >
                <option value="light">Light</option>
                <option value="dark">Dark</option>
                <option value="auto">Auto (follows system)</option>
              </select>
              <p class="gf-settings-view__help">Controls the color scheme of the public form.</p>
            </div>

            <div class="gf-settings-view__field">
              <label class="gf-settings-view__label" for="gf-accent-color">Accent Color</label>
              <div class="gf-settings-view__color-row">
                <input
                  id="gf-accent-color"
                  type="color"
                  class="gf-settings-view__color-input"
                  value={draftSettings.accentColor ?? '#f15a29'}
                  oninput={(e) =>
                    updateDraft({ accentColor: (e.target as HTMLInputElement).value })}
                />
                <input
                  type="text"
                  class="gf-settings-view__input gf-settings-view__input--short"
                  value={draftSettings.accentColor ?? '#f15a29'}
                  oninput={(e) =>
                    updateDraft({ accentColor: (e.target as HTMLInputElement).value })}
                  placeholder="#f15a29"
                />
              </div>
              <p class="gf-settings-view__help">
                Used for buttons, focus rings, and active elements.
              </p>
            </div>

            <div class="gf-settings-view__field">
              <label class="gf-settings-view__label" for="gf-border-radius">Border Radius</label>
              <select
                id="gf-border-radius"
                class="gf-settings-view__input"
                value={draftSettings.borderRadius ?? 'default'}
                onchange={(e) =>
                  updateDraft({ borderRadius: (e.target as HTMLSelectElement).value })}
              >
                <option value="none">None (square)</option>
                <option value="small">Small (2px)</option>
                <option value="default">Default (4px)</option>
                <option value="medium">Medium (8px)</option>
                <option value="large">Large (12px)</option>
              </select>
            </div>

            <div class="gf-settings-view__field">
              <label class="gf-settings-view__label" for="gf-field-size">Field Size</label>
              <select
                id="gf-field-size"
                class="gf-settings-view__input"
                value={draftSettings.fieldSize ?? 'medium'}
                onchange={(e) => updateDraft({ fieldSize: (e.target as HTMLSelectElement).value })}
              >
                <option value="small">Small</option>
                <option value="medium">Medium</option>
                <option value="large">Large</option>
              </select>
              <p class="gf-settings-view__help">Controls the height and padding of form inputs.</p>
            </div>

            {@render saveBar()}
          </div>
        {:else if activeTab === 'feeds'}
          <div class="gf-settings-view__section">
            <FeedSettings />
          </div>
        {/if}
      </div>
    </div>
  </div>
</div>
