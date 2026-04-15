<?php
/**
 * Tests for settings.php — defaults, getters, update.
 */
class SettingsTest extends Plugin_Unit_TestCase
{
    /**
     * Test that defaults contain expected keys.
     */
    public function test_get_defaults_returns_expected_keys()
    {
        $defaults = gorilla_forms_get_defaults();

        $this->assertIsArray($defaults);
        $this->assertArrayHasKey('site_title', $defaults);
        $this->assertArrayHasKey('enable_feature', $defaults);
        $this->assertArrayHasKey('theme', $defaults);
    }

    /**
     * Test default values are correct types.
     */
    public function test_defaults_have_correct_types()
    {
        $defaults = gorilla_forms_get_defaults();

        $this->assertIsString($defaults['site_title']);
        $this->assertIsBool($defaults['enable_feature']);
        $this->assertIsString($defaults['theme']);
    }

    /**
     * Test get_settings returns defaults when no option saved.
     */
    public function test_get_settings_returns_defaults_when_empty()
    {
        $settings = gorilla_forms_get_settings();
        $defaults = gorilla_forms_get_defaults();

        $this->assertEquals($defaults, $settings);
    }

    /**
     * Test get_settings merges saved values with defaults.
     */
    public function test_get_settings_merges_saved_with_defaults()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'site_title' => 'Custom Title',
        ];

        $settings = gorilla_forms_get_settings();

        $this->assertEquals('Custom Title', $settings['site_title']);
        $this->assertFalse($settings['enable_feature']); // default
        $this->assertEquals('light', $settings['theme']); // default
    }

    /**
     * Test update_settings saves sanitized values.
     */
    public function test_update_settings_sanitizes_and_saves()
    {
        $result = gorilla_forms_update_settings([
            'site_title'     => '  My Title  ',
            'enable_feature' => true,
            'theme'          => 'dark',
        ]);

        $this->assertTrue($result);

        $saved = $GLOBALS['_test_options']['gorilla_forms_settings'];
        $this->assertEquals('My Title', $saved['site_title']);
        $this->assertTrue($saved['enable_feature']);
        $this->assertEquals('dark', $saved['theme']);
    }

    /**
     * Test update_settings rejects invalid theme value.
     */
    public function test_update_settings_rejects_invalid_theme()
    {
        gorilla_forms_update_settings([
            'theme' => 'neon',
        ]);

        $saved = $GLOBALS['_test_options']['gorilla_forms_settings'];
        $this->assertEquals('light', $saved['theme']); // falls back to default
    }

    /**
     * Test update_settings fills missing keys with defaults.
     */
    public function test_update_settings_fills_missing_keys()
    {
        gorilla_forms_update_settings([]);

        $saved = $GLOBALS['_test_options']['gorilla_forms_settings'];
        $defaults = gorilla_forms_get_defaults();

        $this->assertEquals($defaults['site_title'], $saved['site_title']);
        $this->assertEquals($defaults['enable_feature'], $saved['enable_feature']);
        $this->assertEquals($defaults['theme'], $saved['theme']);
    }

    /**
     * Test REST GET endpoint returns settings.
     */
    public function test_rest_get_settings_returns_response()
    {
        $response = gorilla_forms_rest_get_settings();

        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertEquals(200, $response->get_status());

        $data = $response->get_data();
        $this->assertArrayHasKey('site_title', $data);
    }

    /**
     * Test REST POST endpoint updates settings.
     */
    public function test_rest_update_settings_saves()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/settings');
        $request->set_json_params([
            'site_title' => 'REST Title',
            'theme'      => 'auto',
        ]);

        $response = gorilla_forms_rest_update_settings($request);

        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertEquals(200, $response->get_status());

        $data = $response->get_data();
        $this->assertTrue($data['success']);
        $this->assertEquals('REST Title', $data['settings']['site_title']);
        $this->assertEquals('auto', $data['settings']['theme']);
    }

    /**
     * Test REST POST rejects invalid body.
     */
    public function test_rest_update_settings_rejects_invalid_body()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/settings');
        // json_params defaults to [] which is a valid array, so set to null explicitly
        $request->set_json_params(null);

        $response = gorilla_forms_rest_update_settings($request);

        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('invalid_params', $response->get_error_code());
    }

    // ─── SPAM PROVIDER SETTINGS ────────────────────────────────────

    public function test_defaults_include_spam_provider()
    {
        $defaults = gorilla_forms_get_defaults();
        $this->assertArrayHasKey('spam_provider', $defaults);
        $this->assertEquals('none', $defaults['spam_provider']);
    }

    public function test_defaults_include_turnstile_keys()
    {
        $defaults = gorilla_forms_get_defaults();
        $this->assertArrayHasKey('turnstile_site_key', $defaults);
        $this->assertArrayHasKey('turnstile_secret_key', $defaults);
    }

    public function test_defaults_include_recaptcha_keys()
    {
        $defaults = gorilla_forms_get_defaults();
        $this->assertArrayHasKey('recaptcha_site_key', $defaults);
        $this->assertArrayHasKey('recaptcha_secret_key', $defaults);
        $this->assertArrayHasKey('recaptcha_threshold', $defaults);
    }

    public function test_defaults_include_privacy_toggles()
    {
        $defaults = gorilla_forms_get_defaults();
        $this->assertArrayHasKey('allow_remote_spam_providers', $defaults);
        $this->assertFalse($defaults['allow_remote_spam_providers']);
        $this->assertArrayHasKey('enable_frontend_analytics', $defaults);
        $this->assertFalse($defaults['enable_frontend_analytics']);
    }

    public function test_spam_provider_sanitizes_valid_values()
    {
        gorilla_forms_update_settings(['spam_provider' => 'turnstile']);
        $saved = $GLOBALS['_test_options']['gorilla_forms_settings'];
        $this->assertEquals('turnstile', $saved['spam_provider']);

        gorilla_forms_update_settings(['spam_provider' => 'recaptcha']);
        $saved = $GLOBALS['_test_options']['gorilla_forms_settings'];
        $this->assertEquals('recaptcha', $saved['spam_provider']);
    }

    public function test_spam_provider_rejects_invalid_value()
    {
        gorilla_forms_update_settings(['spam_provider' => 'hcaptcha']);
        $saved = $GLOBALS['_test_options']['gorilla_forms_settings'];
        $this->assertEquals('none', $saved['spam_provider']);
    }

    public function test_privacy_toggles_are_sanitized_as_booleans()
    {
        gorilla_forms_update_settings([
            'allow_remote_spam_providers' => 1,
            'enable_frontend_analytics'   => '1',
        ]);

        $saved = $GLOBALS['_test_options']['gorilla_forms_settings'];
        $this->assertTrue($saved['allow_remote_spam_providers']);
        $this->assertTrue($saved['enable_frontend_analytics']);
    }

    public function test_get_setting_cache_is_invalidated_after_update()
    {
        $this->assertFalse(gorilla_forms_get_setting('enable_frontend_analytics', false));

        gorilla_forms_update_settings([
            'enable_frontend_analytics' => true,
        ]);

        $this->assertTrue(gorilla_forms_get_setting('enable_frontend_analytics', false));
    }

    // ─── INTEGRATION SETTINGS PRESERVATION ─────────────────────────

    public function test_integration_settings_preserved_on_update()
    {
        // Pre-populate integration settings in the DB
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'theme' => 'light',
            'integrations' => [
                'stripe' => ['secret_key' => 'sk_test_123'],
            ],
        ];

        // Update unrelated settings — integrations should survive
        gorilla_forms_update_settings(['theme' => 'dark']);

        $saved = $GLOBALS['_test_options']['gorilla_forms_settings'];
        $this->assertEquals('dark', $saved['theme']);
        $this->assertArrayHasKey('integrations', $saved);
        $this->assertEquals('sk_test_123', $saved['integrations']['stripe']['secret_key']);
    }

    public function test_integration_settings_can_be_updated()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'integrations' => ['stripe' => ['secret_key' => 'old']],
        ];

        gorilla_forms_update_settings([
            'integrations' => ['stripe' => ['secret_key' => 'new']],
        ]);

        $saved = $GLOBALS['_test_options']['gorilla_forms_settings'];
        $this->assertEquals('new', $saved['integrations']['stripe']['secret_key']);
    }

    // ─── SMTP SETTINGS ────────────────────────────────────────────

    public function test_smtp_provider_sanitizes_valid_values()
    {
        $valid = ['none', 'sendgrid', 'mailgun', 'postmark', 'ses', 'custom'];
        foreach ($valid as $provider) {
            gorilla_forms_update_settings(['smtp_provider' => $provider]);
            $saved = $GLOBALS['_test_options']['gorilla_forms_settings'];
            $this->assertEquals($provider, $saved['smtp_provider'], "Provider '{$provider}' should be accepted");
        }
    }

    public function test_smtp_provider_rejects_invalid()
    {
        gorilla_forms_update_settings(['smtp_provider' => 'gmail']);
        $saved = $GLOBALS['_test_options']['gorilla_forms_settings'];
        $this->assertEquals('none', $saved['smtp_provider']);
    }

    public function test_smtp_encryption_sanitizes()
    {
        gorilla_forms_update_settings(['smtp_custom_encryption' => 'ssl']);
        $saved = $GLOBALS['_test_options']['gorilla_forms_settings'];
        $this->assertEquals('ssl', $saved['smtp_custom_encryption']);

        gorilla_forms_update_settings(['smtp_custom_encryption' => 'invalid']);
        $saved = $GLOBALS['_test_options']['gorilla_forms_settings'];
        $this->assertEquals('tls', $saved['smtp_custom_encryption']);
    }
}
