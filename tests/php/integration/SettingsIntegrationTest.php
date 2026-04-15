<?php
/**
 * Integration tests for settings persistence:
 * spam provider, integration settings preservation, and SMTP config.
 */
class SettingsIntegrationTest extends Plugin_Integration_TestCase {

    public function set_up(): void {
        parent::set_up();
        // Clear any cached settings between tests.
        delete_option( 'gorilla_forms_settings' );
    }

    // ── SPAM PROVIDER PERSISTENCE ─────────────────────────────────

    public function test_spam_provider_persists_turnstile() {
        gorilla_forms_update_settings( [
            'spam_provider'      => 'turnstile',
            'turnstile_site_key' => 'cf_site_key_123',
            'turnstile_secret_key' => 'cf_secret_456',
        ] );

        // Read back from DB (not cache).
        $saved = get_option( 'gorilla_forms_settings' );

        $this->assertEquals( 'turnstile', $saved['spam_provider'] );
        $this->assertEquals( 'cf_site_key_123', $saved['turnstile_site_key'] );
        $this->assertEquals( 'cf_secret_456', $saved['turnstile_secret_key'] );
    }

    public function test_spam_provider_persists_recaptcha() {
        gorilla_forms_update_settings( [
            'spam_provider'      => 'recaptcha',
            'recaptcha_site_key' => 'rc_site_key',
            'recaptcha_secret_key' => 'rc_secret_key',
            'recaptcha_threshold'  => '0.7',
        ] );

        $saved = get_option( 'gorilla_forms_settings' );

        $this->assertEquals( 'recaptcha', $saved['spam_provider'] );
        $this->assertEquals( 'rc_site_key', $saved['recaptcha_site_key'] );
        $this->assertEquals( '0.7', $saved['recaptcha_threshold'] );
    }

    public function test_spam_provider_invalid_value_falls_back_to_none() {
        gorilla_forms_update_settings( [
            'spam_provider' => 'hcaptcha', // not a valid option
        ] );

        $saved = get_option( 'gorilla_forms_settings' );
        $this->assertEquals( 'none', $saved['spam_provider'] );
    }

    public function test_spam_provider_survives_full_update() {
        // Update with all relevant fields in a single call.
        gorilla_forms_update_settings( [
            'spam_provider'      => 'turnstile',
            'turnstile_site_key' => 'keep_me',
            'theme'              => 'dark',
        ] );

        $saved = get_option( 'gorilla_forms_settings' );
        $this->assertEquals( 'dark', $saved['theme'] );
        $this->assertEquals( 'turnstile', $saved['spam_provider'] );
        $this->assertEquals( 'keep_me', $saved['turnstile_site_key'] );
    }

    public function test_privacy_toggles_persist() {
        gorilla_forms_update_settings( [
            'allow_remote_spam_providers' => true,
            'enable_frontend_analytics'   => true,
        ] );

        $saved = get_option( 'gorilla_forms_settings' );
        $this->assertTrue( $saved['allow_remote_spam_providers'] );
        $this->assertTrue( $saved['enable_frontend_analytics'] );
    }

    public function test_update_without_spam_provider_resets_to_default() {
        // First: set spam provider.
        gorilla_forms_update_settings( [
            'spam_provider' => 'turnstile',
        ] );

        $saved = get_option( 'gorilla_forms_settings' );
        $this->assertEquals( 'turnstile', $saved['spam_provider'] );

        // Second: update without spam_provider — function fills defaults for missing keys.
        gorilla_forms_update_settings( [
            'theme' => 'dark',
        ] );

        $saved = get_option( 'gorilla_forms_settings' );
        $this->assertEquals( 'dark', $saved['theme'] );
        // Missing keys fall back to their default values.
        $this->assertEquals( 'none', $saved['spam_provider'] );
    }

    // ── INTEGRATION SETTINGS PRESERVATION ─────────────────────────

    public function test_integration_settings_preserved_across_save() {
        // Simulate an integration saving its own settings directly.
        update_option( 'gorilla_forms_settings', [
            'theme'        => 'light',
            'integrations' => [
                'stripe' => [ 'secret_key' => 'sk_test_abc', 'mode' => 'test' ],
            ],
        ] );

        // User updates theme without touching integrations.
        gorilla_forms_update_settings( [ 'theme' => 'dark' ] );

        $saved = get_option( 'gorilla_forms_settings' );
        $this->assertEquals( 'dark', $saved['theme'] );
        $this->assertArrayHasKey( 'integrations', $saved );
        $this->assertEquals( 'sk_test_abc', $saved['integrations']['stripe']['secret_key'] );
        $this->assertEquals( 'test', $saved['integrations']['stripe']['mode'] );
    }

    public function test_integration_settings_can_be_merged() {
        update_option( 'gorilla_forms_settings', [
            'integrations' => [
                'stripe'    => [ 'secret_key' => 'old_sk' ],
                'mailchimp' => [ 'api_key' => 'mc_key' ],
            ],
        ] );

        gorilla_forms_update_settings( [
            'integrations' => [
                'stripe' => [ 'secret_key' => 'new_sk' ],
            ],
        ] );

        $saved = get_option( 'gorilla_forms_settings' );
        $this->assertEquals( 'new_sk', $saved['integrations']['stripe']['secret_key'] );
        // Mailchimp settings should be preserved via merge.
        $this->assertEquals( 'mc_key', $saved['integrations']['mailchimp']['api_key'] );
    }

    public function test_integration_settings_added_fresh() {
        // No previous integrations key.
        delete_option( 'gorilla_forms_settings' );

        gorilla_forms_update_settings( [
            'integrations' => [
                'slack' => [ 'webhook_url' => 'https://hooks.slack.com/xxx' ],
            ],
        ] );

        $saved = get_option( 'gorilla_forms_settings' );
        $this->assertArrayHasKey( 'integrations', $saved );
        $this->assertEquals( 'https://hooks.slack.com/xxx', $saved['integrations']['slack']['webhook_url'] );
    }

    // ── SMTP CONFIG ───────────────────────────────────────────────

    public function test_smtp_sendgrid_config_persists() {
        gorilla_forms_update_settings( [
            'smtp_provider'         => 'sendgrid',
            'smtp_sendgrid_api_key' => 'SG.xxxx',
        ] );

        $saved = get_option( 'gorilla_forms_settings' );
        $this->assertEquals( 'sendgrid', $saved['smtp_provider'] );
        $this->assertEquals( 'SG.xxxx', $saved['smtp_sendgrid_api_key'] );
    }

    public function test_smtp_custom_config_persists() {
        gorilla_forms_update_settings( [
            'smtp_provider'          => 'custom',
            'smtp_custom_host'       => 'smtp.example.com',
            'smtp_custom_port'       => '465',
            'smtp_custom_username'   => 'user@example.com',
            'smtp_custom_password'   => 'secret',
            'smtp_custom_encryption' => 'ssl',
        ] );

        $saved = get_option( 'gorilla_forms_settings' );
        $this->assertEquals( 'custom', $saved['smtp_provider'] );
        $this->assertEquals( 'smtp.example.com', $saved['smtp_custom_host'] );
        $this->assertEquals( '465', $saved['smtp_custom_port'] );
        $this->assertEquals( 'user@example.com', $saved['smtp_custom_username'] );
        $this->assertEquals( 'secret', $saved['smtp_custom_password'] );
        $this->assertEquals( 'ssl', $saved['smtp_custom_encryption'] );
    }

    public function test_smtp_invalid_provider_falls_back() {
        gorilla_forms_update_settings( [
            'smtp_provider' => 'gmail', // not a valid provider
        ] );

        $saved = get_option( 'gorilla_forms_settings' );
        $this->assertEquals( 'none', $saved['smtp_provider'] );
    }

    public function test_smtp_invalid_encryption_falls_back_to_tls() {
        gorilla_forms_update_settings( [
            'smtp_custom_encryption' => 'starttls', // not valid
        ] );

        $saved = get_option( 'gorilla_forms_settings' );
        $this->assertEquals( 'tls', $saved['smtp_custom_encryption'] );
    }

    public function test_get_settings_merges_defaults_for_missing_keys() {
        update_option( 'gorilla_forms_settings', [
            'theme' => 'dark',
        ] );

        $settings = gorilla_forms_get_settings();

        $this->assertEquals( 'dark', $settings['theme'] );
        // Defaults should be filled in for keys not in the saved option.
        $this->assertEquals( 'none', $settings['spam_provider'] );
        $this->assertEquals( 'none', $settings['smtp_provider'] );
        $this->assertEquals( '', $settings['smtp_sendgrid_api_key'] );
    }

    public function test_all_smtp_providers_accepted() {
        $valid_providers = [ 'none', 'sendgrid', 'mailgun', 'postmark', 'ses', 'custom' ];

        foreach ( $valid_providers as $provider ) {
            gorilla_forms_update_settings( [ 'smtp_provider' => $provider ] );
            $saved = get_option( 'gorilla_forms_settings' );
            $this->assertEquals( $provider, $saved['smtp_provider'], "Provider '{$provider}' should be accepted" );
        }
    }
}
