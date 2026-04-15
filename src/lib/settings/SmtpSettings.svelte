<script lang="ts">
  import { store } from '../store.svelte';
  import { wp } from '../api';
  import Button from '../components/Button.svelte';

  let testEmail = $state('');
  let testStatus = $state('');
  let isTesting = $state(false);

  const provider = $derived((store.settings.smtp_provider as string) ?? 'none');

  async function sendTestEmail() {
    if (!testEmail) return;
    isTesting = true;
    testStatus = '';
    try {
      const res = await fetch(`${wp.restUrl}settings/smtp/test`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': wp.nonce },
        body: JSON.stringify({ to: testEmail }),
      });
      const data = await res.json();
      testStatus = res.ok ? 'Test email sent successfully!' : data.message || 'Failed to send.';
    } catch {
      testStatus = 'Error sending test email.';
    } finally {
      isTesting = false;
    }
  }
</script>

<div class="gf-settings-card">
  <h2 class="gf-settings-card__title">Email Delivery (SMTP)</h2>
  <p class="gf-settings-card__desc">Configure an SMTP provider for reliable email delivery.</p>

  <div class="gf-settings-card__field">
    <label class="gf-settings-card__label" for="gf-smtp-provider">Provider</label>
    <select
      id="gf-smtp-provider"
      class="gf-settings-card__input gf-settings-card__input--narrow"
      value={provider}
      onchange={(e) => store.update('smtp_provider', (e.target as HTMLSelectElement).value)}
    >
      <option value="none">WordPress Default (wp_mail)</option>
      <option value="sendgrid">SendGrid</option>
      <option value="mailgun">Mailgun</option>
      <option value="postmark">Postmark</option>
      <option value="ses">Amazon SES</option>
      <option value="custom">Custom SMTP</option>
    </select>
  </div>

  {#if provider === 'sendgrid'}
    <div class="gf-settings-card__field">
      <label class="gf-settings-card__label" for="gf-smtp-sendgrid-key">API Key</label>
      <input
        id="gf-smtp-sendgrid-key"
        type="password"
        class="gf-settings-card__input"
        value={store.settings.smtp_sendgrid_api_key ?? ''}
        oninput={(e) => store.update('smtp_sendgrid_api_key', (e.target as HTMLInputElement).value)}
      />
    </div>
  {/if}

  {#if provider === 'mailgun'}
    <div class="gf-settings-card__field">
      <label class="gf-settings-card__label" for="gf-smtp-mailgun-username">SMTP Username</label>
      <input
        id="gf-smtp-mailgun-username"
        type="text"
        class="gf-settings-card__input"
        value={store.settings.smtp_mailgun_username ?? ''}
        oninput={(e) => store.update('smtp_mailgun_username', (e.target as HTMLInputElement).value)}
      />
    </div>
    <div class="gf-settings-card__field">
      <label class="gf-settings-card__label" for="gf-smtp-mailgun-password">SMTP Password</label>
      <input
        id="gf-smtp-mailgun-password"
        type="password"
        class="gf-settings-card__input"
        value={store.settings.smtp_mailgun_password ?? ''}
        oninput={(e) => store.update('smtp_mailgun_password', (e.target as HTMLInputElement).value)}
      />
    </div>
  {/if}

  {#if provider === 'postmark'}
    <div class="gf-settings-card__field">
      <label class="gf-settings-card__label" for="gf-smtp-postmark-token">Server API Token</label>
      <input
        id="gf-smtp-postmark-token"
        type="password"
        class="gf-settings-card__input"
        value={store.settings.smtp_postmark_token ?? ''}
        oninput={(e) => store.update('smtp_postmark_token', (e.target as HTMLInputElement).value)}
      />
    </div>
  {/if}

  {#if provider === 'ses'}
    <div class="gf-settings-card__field">
      <label class="gf-settings-card__label" for="gf-smtp-ses-host">SMTP Host</label>
      <input
        id="gf-smtp-ses-host"
        type="text"
        class="gf-settings-card__input"
        value={store.settings.smtp_ses_host ?? 'email-smtp.us-east-1.amazonaws.com'}
        oninput={(e) => store.update('smtp_ses_host', (e.target as HTMLInputElement).value)}
        placeholder="email-smtp.us-east-1.amazonaws.com"
      />
    </div>
    <div class="gf-settings-card__field">
      <label class="gf-settings-card__label" for="gf-smtp-ses-username">Username</label>
      <input
        id="gf-smtp-ses-username"
        type="text"
        class="gf-settings-card__input"
        value={store.settings.smtp_ses_username ?? ''}
        oninput={(e) => store.update('smtp_ses_username', (e.target as HTMLInputElement).value)}
      />
    </div>
    <div class="gf-settings-card__field">
      <label class="gf-settings-card__label" for="gf-smtp-ses-password">Password</label>
      <input
        id="gf-smtp-ses-password"
        type="password"
        class="gf-settings-card__input"
        value={store.settings.smtp_ses_password ?? ''}
        oninput={(e) => store.update('smtp_ses_password', (e.target as HTMLInputElement).value)}
      />
    </div>
  {/if}

  {#if provider === 'custom'}
    <div class="gf-settings-card__field">
      <label class="gf-settings-card__label" for="gf-smtp-custom-host">SMTP Host</label>
      <input
        id="gf-smtp-custom-host"
        type="text"
        class="gf-settings-card__input"
        value={store.settings.smtp_custom_host ?? ''}
        oninput={(e) => store.update('smtp_custom_host', (e.target as HTMLInputElement).value)}
        placeholder="smtp.example.com"
      />
    </div>
    <div class="gf-settings-card__field">
      <label class="gf-settings-card__label" for="gf-smtp-custom-port">Port</label>
      <input
        id="gf-smtp-custom-port"
        type="number"
        class="gf-settings-card__input gf-settings-card__input--xs"
        value={store.settings.smtp_custom_port ?? 587}
        oninput={(e) => store.update('smtp_custom_port', (e.target as HTMLInputElement).value)}
      />
    </div>
    <div class="gf-settings-card__field">
      <label class="gf-settings-card__label" for="gf-smtp-custom-username">Username</label>
      <input
        id="gf-smtp-custom-username"
        type="text"
        class="gf-settings-card__input"
        value={store.settings.smtp_custom_username ?? ''}
        oninput={(e) => store.update('smtp_custom_username', (e.target as HTMLInputElement).value)}
      />
    </div>
    <div class="gf-settings-card__field">
      <label class="gf-settings-card__label" for="gf-smtp-custom-password">Password</label>
      <input
        id="gf-smtp-custom-password"
        type="password"
        class="gf-settings-card__input"
        value={store.settings.smtp_custom_password ?? ''}
        oninput={(e) => store.update('smtp_custom_password', (e.target as HTMLInputElement).value)}
      />
    </div>
    <div class="gf-settings-card__field">
      <label class="gf-settings-card__label" for="gf-smtp-custom-encryption">Encryption</label>
      <select
        id="gf-smtp-custom-encryption"
        class="gf-settings-card__input gf-settings-card__input--sm"
        value={store.settings.smtp_custom_encryption ?? 'tls'}
        onchange={(e) =>
          store.update('smtp_custom_encryption', (e.target as HTMLSelectElement).value)}
      >
        <option value="tls">TLS</option>
        <option value="ssl">SSL</option>
        <option value="none">None</option>
      </select>
    </div>
  {/if}

  {#if provider !== 'none'}
    <div class="gf-settings-card__field gf-settings-card__field--separated">
      <label class="gf-settings-card__label" for="gf-smtp-test-email">Send Test Email</label>
      <div class="gf-settings-card__inline-group">
        <input
          id="gf-smtp-test-email"
          type="email"
          class="gf-settings-card__input gf-settings-card__input--narrow"
          placeholder="test@example.com"
          bind:value={testEmail}
        />
        <Button variant="primary" disabled={!testEmail || isTesting} onclick={sendTestEmail}>
          {isTesting ? 'Sending...' : 'Send Test'}
        </Button>
      </div>
      {#if testStatus}
        <p
          class="gf-settings-card__status {testStatus.includes('success')
            ? 'gf-settings-card__status--success'
            : 'gf-settings-card__status--error'}"
        >
          {testStatus}
        </p>
      {/if}
    </div>
  {/if}
</div>
