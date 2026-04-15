<script lang="ts">
  import { store } from './store.svelte';
  import {
    wp,
    fetchForms,
    exportFormJson,
    importFormJson,
    fetchTemplates,
    createForm,
    type FormTemplate,
  } from './api';
  import { router } from './router.svelte';
  import { onMount } from 'svelte';
  import type { Form } from './types';
  import SmtpSettings from './settings/SmtpSettings.svelte';
  import Button from './components/Button.svelte';
  import Toggle from './components/Toggle.svelte';

  interface Props {
    activeTab: 'general' | 'import-export' | 'templates' | 'integrations';
  }
  let { activeTab }: Props = $props();

  // Import/Export state
  let forms = $state<Form[]>([]);
  let exportFormId = $state('');
  let importFile = $state<File | null>(null);
  let importMessage = $state('');
  let exportMessage = $state('');

  // Templates state
  let templates = $state<FormTemplate[]>([]);
  let loadingTemplates = $state(false);

  onMount(() => {
    store.load();
  });

  async function loadForms() {
    const result = await fetchForms({ per_page: 100 });
    forms = result.items;
  }

  async function handleExportJson() {
    if (!exportFormId) return;
    try {
      const data = await exportFormJson(Number(exportFormId));
      const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `form-${exportFormId}-export.json`;
      a.click();
      URL.revokeObjectURL(url);
      exportMessage = 'Form exported successfully.';
      setTimeout(() => (exportMessage = ''), 3000);
    } catch {
      exportMessage = 'Failed to export form.';
    }
  }

  async function handleImportJson() {
    if (!importFile) return;
    try {
      const text = await importFile.text();
      const data = JSON.parse(text);
      const form = await importFormJson(data);
      importMessage = `Form "${form.title}" imported successfully.`;
      importFile = null;
      setTimeout(() => (importMessage = ''), 3000);
    } catch {
      importMessage = 'Failed to import form. Check the file format.';
    }
  }

  async function loadTemplates() {
    loadingTemplates = true;
    try {
      templates = await fetchTemplates();
    } catch {
      templates = [];
    } finally {
      loadingTemplates = false;
    }
  }

  async function createFromTemplate(template: FormTemplate) {
    try {
      const form = await createForm({
        title: template.name,
        schema: template.schema,
      } as unknown as Partial<Form>);
      router.navigate(`#/forms/${form.id}/edit`);
    } catch {
      // silent
    }
  }

  $effect(() => {
    if (activeTab === 'import-export') loadForms();
    if (activeTab === 'templates') loadTemplates();
  });
</script>

{#if store.isLoading}
  <div class="ps-loading">
    <svg class="ps-spinner" viewBox="0 0 24 24" fill="none">
      <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
      <path fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
    </svg>
    <span>Loading settings...</span>
  </div>
{:else}
  <div class="gf-page">
    <div class="gf-title-bar">
      <h1 class="gf-title-bar__heading">Settings</h1>
    </div>

    {#if activeTab === 'general'}
      {#if store.error}
        <div class="gf-notice gf-notice--error" role="alert"><p>{store.error}</p></div>
      {/if}

      {#if store.successMessage}
        <div class="gf-notice gf-notice--success" role="status" aria-live="polite">
          <p>{store.successMessage}</p>
        </div>
      {/if}

      <!-- Email / Notifications -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">Email Notifications</h2>
        <p class="gf-settings-card__desc">Configure how form notification emails are sent.</p>

        <div class="gf-settings-card__field">
          <label for="site-title" class="gf-settings-card__label">Site Title</label>
          <input
            id="site-title"
            type="text"
            value={store.settings.site_title}
            oninput={(e) => store.update('site_title', (e.target as HTMLInputElement).value)}
            class="gf-settings-card__input"
            placeholder="Your site name"
          />
          <p class="gf-settings-card__help">
            Used as the default site-level label for emails and frontend settings.
          </p>
        </div>
      </div>

      <SmtpSettings />

      <!-- Anti-Spam -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">Anti-Spam</h2>
        <p class="gf-settings-card__desc">Protect your forms from spam submissions.</p>

        <Toggle
          id="enable-feature"
          label="Honeypot Protection"
          description="Adds a hidden field to catch bots. No impact on real users."
          checked={!!store.settings.enable_feature}
          onchange={(v) => store.update('enable_feature', v)}
        />
      </div>

      <!-- Spam Provider -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">CAPTCHA / Bot Protection</h2>
        <p class="gf-settings-card__desc">
          Add an additional layer of spam protection using Cloudflare Turnstile or Google reCAPTCHA
          v3.
        </p>

        <div class="gf-settings-card__field">
          <label for="gf-spam-provider" class="gf-settings-card__label">Provider</label>
          <select
            id="gf-spam-provider"
            class="gf-settings-card__input gf-settings-card__input--narrow"
            value={store.settings.spam_provider ?? 'none'}
            onchange={(e) =>
              store.update(
                'spam_provider',
                (e.target as HTMLSelectElement).value as 'none' | 'turnstile' | 'recaptcha',
              )}
          >
            <option value="none">None (honeypot only)</option>
            <option value="turnstile">Cloudflare Turnstile</option>
            <option value="recaptcha">Google reCAPTCHA v3</option>
          </select>
        </div>

        <Toggle
          label="Enable Remote CAPTCHA Verification"
          description="Accepts Turnstile or reCAPTCHA tokens from frontend code you load yourself. The plugin does not inject third-party scripts."
          checked={!!store.settings.allow_remote_spam_providers}
          onchange={(v) => store.update('allow_remote_spam_providers', v)}
        />

        {#if store.settings.spam_provider !== 'none' && !store.settings.allow_remote_spam_providers}
          <p class="gf-settings-card__help">
            Provider keys can be saved in advance, but token verification stays disabled until this
            toggle is enabled.
          </p>
        {/if}

        {#if store.settings.spam_provider === 'turnstile'}
          <div class="gf-settings-card__field">
            <label for="gf-turnstile-site-key" class="gf-settings-card__label"
              >Turnstile Site Key</label
            >
            <input
              id="gf-turnstile-site-key"
              type="text"
              class="gf-settings-card__input"
              value={store.settings.turnstile_site_key ?? ''}
              oninput={(e) =>
                store.update('turnstile_site_key', (e.target as HTMLInputElement).value)}
              placeholder="0x..."
            />
          </div>
          <div class="gf-settings-card__field">
            <label for="gf-turnstile-secret-key" class="gf-settings-card__label"
              >Turnstile Secret Key</label
            >
            <input
              id="gf-turnstile-secret-key"
              type="password"
              class="gf-settings-card__input"
              value={store.settings.turnstile_secret_key ?? ''}
              oninput={(e) =>
                store.update('turnstile_secret_key', (e.target as HTMLInputElement).value)}
              placeholder="0x..."
            />
          </div>
        {/if}

        {#if store.settings.spam_provider === 'recaptcha'}
          <div class="gf-settings-card__field">
            <label for="gf-recaptcha-site-key" class="gf-settings-card__label"
              >reCAPTCHA Site Key</label
            >
            <input
              id="gf-recaptcha-site-key"
              type="text"
              class="gf-settings-card__input"
              value={store.settings.recaptcha_site_key ?? ''}
              oninput={(e) =>
                store.update('recaptcha_site_key', (e.target as HTMLInputElement).value)}
              placeholder="6L..."
            />
          </div>
          <div class="gf-settings-card__field">
            <label for="gf-recaptcha-secret-key" class="gf-settings-card__label"
              >reCAPTCHA Secret Key</label
            >
            <input
              id="gf-recaptcha-secret-key"
              type="password"
              class="gf-settings-card__input"
              value={store.settings.recaptcha_secret_key ?? ''}
              oninput={(e) =>
                store.update('recaptcha_secret_key', (e.target as HTMLInputElement).value)}
              placeholder="6L..."
            />
          </div>
          <div class="gf-settings-card__field">
            <label for="gf-recaptcha-threshold" class="gf-settings-card__label"
              >Score Threshold</label
            >
            <input
              id="gf-recaptcha-threshold"
              type="number"
              class="gf-settings-card__input gf-settings-card__input--xs"
              min="0"
              max="1"
              step="0.1"
              value={store.settings.recaptcha_threshold ?? 0.5}
              oninput={(e) =>
                store.update('recaptcha_threshold', Number((e.target as HTMLInputElement).value))}
            />
            <p class="gf-settings-card__help">
              Submissions scoring below this threshold are marked as spam (0.0 = allow all, 1.0 =
              block all).
            </p>
          </div>
        {/if}
      </div>

      <!-- Data & Privacy -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">Data &amp; Privacy</h2>
        <p class="gf-settings-card__desc">Control how form data is stored and managed.</p>

        <Toggle
          label="Field Analytics"
          description="Stores first-party form interaction analytics in your own WordPress database. Disabled by default."
          checked={!!store.settings.enable_frontend_analytics}
          onchange={(v) => store.update('enable_frontend_analytics', v)}
        />

        <div class="gf-settings-card__field">
          <label for="theme-select" class="gf-settings-card__label">Theme</label>
          <select
            id="theme-select"
            value={store.settings.theme}
            onchange={(e) =>
              store.update(
                'theme',
                (e.target as HTMLSelectElement).value as 'light' | 'dark' | 'auto',
              )}
            class="gf-settings-card__input gf-settings-card__input--narrow"
          >
            <option value="light">Light</option>
            <option value="dark">Dark</option>
            <option value="auto">Auto</option>
          </select>
          <p class="gf-settings-card__help">
            Controls the default frontend theme class used by rendered forms.
          </p>
        </div>
      </div>

      <!-- Save -->
      <div class="gf-settings-card__footer">
        <Button
          variant="primary"
          disabled={!store.isDirty || store.isSaving}
          onclick={() => store.save()}
        >
          {store.isSaving ? 'Saving...' : 'Save Changes'}
        </Button>
        {#if store.isDirty}
          <span class="gf-msg gf-msg--warning">You have unsaved changes.</span>
        {/if}
      </div>
    {:else if activeTab === 'import-export'}
      <!-- Export -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">Export Form</h2>
        <p class="gf-settings-card__desc">
          Export a form as a JSON file. Includes all fields, settings, notifications, and
          confirmations.
        </p>

        <div class="gf-settings-card__field">
          <label for="gf-export-form" class="gf-settings-card__label">Select Form</label>
          <select
            id="gf-export-form"
            class="gf-settings-card__input gf-settings-card__input--wide"
            bind:value={exportFormId}
          >
            <option value="">Choose a form...</option>
            {#each forms as form (form.id)}
              <option value={String(form.id)}>{form.title}</option>
            {/each}
          </select>
        </div>

        <div class="gf-settings-card__actions">
          <Button variant="primary" disabled={!exportFormId} onclick={handleExportJson}
            >Export JSON</Button
          >
          {#if exportFormId}
            <a
              href="{wp.restUrl}forms/{exportFormId}/entries/export"
              target="_blank"
              class="gf-btn gf-btn--ghost gf-btn--sm">Export Entries CSV</a
            >
          {/if}
        </div>

        {#if exportMessage}
          <p class="gf-msg gf-msg--success">{exportMessage}</p>
        {/if}
      </div>

      <!-- Import -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">Import Form</h2>
        <p class="gf-settings-card__desc">Import a form from a previously exported JSON file.</p>

        <div class="gf-settings-card__field">
          <label for="gf-import-file" class="gf-settings-card__label">Upload JSON File</label>
          <input
            id="gf-import-file"
            type="file"
            accept=".json"
            onchange={(e) => {
              const f = (e.target as HTMLInputElement).files;
              importFile = f ? f[0] : null;
            }}
            class="gf-file-input"
          />
        </div>

        <Button variant="primary" disabled={!importFile} onclick={handleImportJson}
          >Import Form</Button
        >

        {#if importMessage}
          <p
            class="gf-msg {importMessage.includes('Failed') ? 'gf-msg--error' : 'gf-msg--success'}"
          >
            {importMessage}
          </p>
        {/if}
      </div>
    {:else if activeTab === 'templates'}
      <p class="gf-page__intro">Start with a pre-built template or create a blank form.</p>

      {#if loadingTemplates}
        <div class="ps-loading">
          <svg class="ps-spinner" viewBox="0 0 24 24" fill="none"
            ><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path
              fill="currentColor"
              d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"
            ></path></svg
          > Loading templates...
        </div>
      {:else}
        <div class="gf-templates-grid">
          {#each templates as template (template.id)}
            <div class="gf-template-card">
              <div class="gf-template-card__body">
                <h3 class="gf-template-card__name">{template.name}</h3>
                <p class="gf-template-card__desc">{template.description}</p>
              </div>
              <div class="gf-template-card__footer">
                <button
                  type="button"
                  class="gf-template-card__btn"
                  onclick={() => createFromTemplate(template)}>Use Template</button
                >
              </div>
            </div>
          {/each}
        </div>
      {/if}
    {:else if activeTab === 'integrations'}
      <!-- Connected Services -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">Connected Services</h2>
        <p class="gf-settings-card__desc">
          Manage API keys and credentials for third-party integrations. Once connected, you can
          configure individual feeds on a per-form basis from the form editor.
        </p>
      </div>

      <!-- Mailchimp -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">Mailchimp</h2>
        <p class="gf-settings-card__desc">Send form entries to Mailchimp lists and audiences.</p>
        <div class="gf-settings-card__field">
          <label for="gf-mailchimp-api-key" class="gf-settings-card__label">API Key</label>
          <input
            id="gf-mailchimp-api-key"
            type="password"
            class="gf-settings-card__input"
            value={store.settings.mailchimp_api_key ?? ''}
            oninput={(e) => store.update('mailchimp_api_key', (e.target as HTMLInputElement).value)}
            placeholder="Enter your Mailchimp API key"
          />
          <p class="gf-settings-card__help">
            Found in your Mailchimp account under Account &gt; Extras &gt; API keys.
          </p>
        </div>
        <div class="gf-settings-card__footer">
          <Button
            variant="primary"
            disabled={!store.isDirty || store.isSaving}
            onclick={() => store.save()}
          >
            {store.isSaving ? 'Saving...' : 'Save'}
          </Button>
        </div>
      </div>

      <!-- Slack -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">Slack</h2>
        <p class="gf-settings-card__desc">Post form submission notifications to Slack channels.</p>
        <div class="gf-settings-card__field">
          <label for="gf-slack-webhook-url" class="gf-settings-card__label">Webhook URL</label>
          <input
            id="gf-slack-webhook-url"
            type="text"
            class="gf-settings-card__input"
            value={store.settings.slack_webhook_url ?? ''}
            oninput={(e) => store.update('slack_webhook_url', (e.target as HTMLInputElement).value)}
            placeholder="https://hooks.slack.com/services/..."
          />
          <p class="gf-settings-card__help">
            Create an Incoming Webhook in your Slack workspace settings.
          </p>
        </div>
        <div class="gf-settings-card__footer">
          <Button
            variant="primary"
            disabled={!store.isDirty || store.isSaving}
            onclick={() => store.save()}
          >
            {store.isSaving ? 'Saving...' : 'Save'}
          </Button>
        </div>
      </div>

      <!-- Stripe -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">Stripe</h2>
        <p class="gf-settings-card__desc">Accept payments through your forms with Stripe.</p>
        <div class="gf-settings-card__field">
          <label for="gf-stripe-publishable-key" class="gf-settings-card__label"
            >Publishable Key</label
          >
          <input
            id="gf-stripe-publishable-key"
            type="text"
            class="gf-settings-card__input"
            value={store.settings.stripe_publishable_key ?? ''}
            oninput={(e) =>
              store.update('stripe_publishable_key', (e.target as HTMLInputElement).value)}
            placeholder="pk_..."
          />
        </div>
        <div class="gf-settings-card__field">
          <label for="gf-stripe-secret-key" class="gf-settings-card__label">Secret Key</label>
          <input
            id="gf-stripe-secret-key"
            type="password"
            class="gf-settings-card__input"
            value={store.settings.stripe_secret_key ?? ''}
            oninput={(e) => store.update('stripe_secret_key', (e.target as HTMLInputElement).value)}
            placeholder="sk_..."
          />
          <p class="gf-settings-card__help">
            Find your API keys in the Stripe Dashboard under Developers &gt; API keys.
          </p>
        </div>
        <div class="gf-settings-card__footer">
          <Button
            variant="primary"
            disabled={!store.isDirty || store.isSaving}
            onclick={() => store.save()}
          >
            {store.isSaving ? 'Saving...' : 'Save'}
          </Button>
        </div>
      </div>

      <!-- PayPal -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">PayPal</h2>
        <p class="gf-settings-card__desc">Accept payments through your forms with PayPal.</p>
        <div class="gf-settings-card__field">
          <label for="gf-paypal-client-id" class="gf-settings-card__label">Client ID</label>
          <input
            id="gf-paypal-client-id"
            type="text"
            class="gf-settings-card__input"
            value={store.settings.paypal_client_id ?? ''}
            oninput={(e) => store.update('paypal_client_id', (e.target as HTMLInputElement).value)}
            placeholder="Enter your PayPal Client ID"
          />
        </div>
        <div class="gf-settings-card__field">
          <label for="gf-paypal-secret" class="gf-settings-card__label">Secret</label>
          <input
            id="gf-paypal-secret"
            type="password"
            class="gf-settings-card__input"
            value={store.settings.paypal_secret ?? ''}
            oninput={(e) => store.update('paypal_secret', (e.target as HTMLInputElement).value)}
            placeholder="Enter your PayPal Secret"
          />
          <p class="gf-settings-card__help">
            Found in your PayPal Developer Dashboard under Apps &amp; Credentials.
          </p>
        </div>
        <div class="gf-settings-card__footer">
          <Button
            variant="primary"
            disabled={!store.isDirty || store.isSaving}
            onclick={() => store.save()}
          >
            {store.isSaving ? 'Saving...' : 'Save'}
          </Button>
        </div>
      </div>

      <!-- Google Sheets -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">Google Sheets</h2>
        <p class="gf-settings-card__desc">Send form entries to a Google Sheets spreadsheet.</p>
        <div class="gf-settings-card__field">
          <label for="gf-google-sheets-api-key" class="gf-settings-card__label">API Key</label>
          <input
            id="gf-google-sheets-api-key"
            type="password"
            class="gf-settings-card__input"
            value={store.settings.google_sheets_api_key ?? ''}
            oninput={(e) =>
              store.update('google_sheets_api_key', (e.target as HTMLInputElement).value)}
            placeholder="Enter your Google Sheets API key"
          />
          <p class="gf-settings-card__help">
            Create credentials in the Google Cloud Console for the Google Sheets API.
          </p>
        </div>
        <div class="gf-settings-card__footer">
          <Button
            variant="primary"
            disabled={!store.isDirty || store.isSaving}
            onclick={() => store.save()}
          >
            {store.isSaving ? 'Saving...' : 'Save'}
          </Button>
        </div>
      </div>

      <!-- HubSpot -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">HubSpot</h2>
        <p class="gf-settings-card__desc">Send form entries to HubSpot as contacts or deals.</p>
        <div class="gf-settings-card__field">
          <label for="gf-hubspot-api-key" class="gf-settings-card__label">API Key</label>
          <input
            id="gf-hubspot-api-key"
            type="password"
            class="gf-settings-card__input"
            value={store.settings.hubspot_api_key ?? ''}
            oninput={(e) => store.update('hubspot_api_key', (e.target as HTMLInputElement).value)}
            placeholder="Enter your HubSpot API key"
          />
          <p class="gf-settings-card__help">
            Found in your HubSpot account under Settings &gt; Integrations &gt; API key.
          </p>
        </div>
        <div class="gf-settings-card__footer">
          <Button
            variant="primary"
            disabled={!store.isDirty || store.isSaving}
            onclick={() => store.save()}
          >
            {store.isSaving ? 'Saving...' : 'Save'}
          </Button>
        </div>
      </div>

      <!-- Twilio -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">Twilio</h2>
        <p class="gf-settings-card__desc">Send SMS notifications when forms are submitted.</p>
        <div class="gf-settings-card__field">
          <label for="gf-twilio-account-sid" class="gf-settings-card__label">Account SID</label>
          <input
            id="gf-twilio-account-sid"
            type="text"
            class="gf-settings-card__input"
            value={store.settings.twilio_account_sid ?? ''}
            oninput={(e) =>
              store.update('twilio_account_sid', (e.target as HTMLInputElement).value)}
            placeholder="ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"
          />
        </div>
        <div class="gf-settings-card__field">
          <label for="gf-twilio-auth-token" class="gf-settings-card__label">Auth Token</label>
          <input
            id="gf-twilio-auth-token"
            type="password"
            class="gf-settings-card__input"
            value={store.settings.twilio_auth_token ?? ''}
            oninput={(e) => store.update('twilio_auth_token', (e.target as HTMLInputElement).value)}
            placeholder="Enter your Twilio Auth Token"
          />
        </div>
        <div class="gf-settings-card__field">
          <label for="gf-twilio-from-number" class="gf-settings-card__label">From Number</label>
          <input
            id="gf-twilio-from-number"
            type="text"
            class="gf-settings-card__input"
            value={store.settings.twilio_from_number ?? ''}
            oninput={(e) =>
              store.update('twilio_from_number', (e.target as HTMLInputElement).value)}
            placeholder="+1234567890"
          />
          <p class="gf-settings-card__help">
            The Twilio phone number that SMS messages will be sent from.
          </p>
        </div>
        <div class="gf-settings-card__footer">
          <Button
            variant="primary"
            disabled={!store.isDirty || store.isSaving}
            onclick={() => store.save()}
          >
            {store.isSaving ? 'Saving...' : 'Save'}
          </Button>
        </div>
      </div>

      <!-- Webhook -->
      <div class="gf-settings-card">
        <h2 class="gf-settings-card__title">Webhook</h2>
        <p class="gf-settings-card__desc">
          Send form data to any external URL via webhook. Webhook URLs are configured per feed in
          the form editor — no global credentials are needed.
        </p>
      </div>
    {/if}
  </div>
{/if}
