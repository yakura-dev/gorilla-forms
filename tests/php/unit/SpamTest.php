<?php
/**
 * Tests for includes/spam.php
 */
class SpamTest extends Plugin_Unit_TestCase
{
    protected function set_up()
    {
        parent::set_up();
        $GLOBALS['_test_remote_response'] = null;
    }

    // ─── HONEYPOT ──────────────────────────────────────────────────

    public function test_honeypot_detects_filled_field()
    {
        $this->assertTrue(gorilla_forms_check_spam(['_ff_hp' => 'bot-text'], []));
    }

    public function test_honeypot_passes_empty_field()
    {
        $this->assertFalse(gorilla_forms_check_spam(['_ff_hp' => ''], []));
    }

    // ─── SPEED CHECK ───────────────────────────────────────────────

    public function test_speed_check_detects_fast_submission()
    {
        // Timestamp 1ms ago (way too fast)
        $ts = (microtime(true) * 1000) - 1;
        $this->assertTrue(gorilla_forms_check_spam(['_ff_t' => $ts], []));
    }

    public function test_speed_check_passes_normal_speed()
    {
        // Timestamp 5 seconds ago
        $ts = (microtime(true) * 1000) - 5000;
        $this->assertFalse(gorilla_forms_check_spam(['_ff_t' => $ts], []));
    }

    // ─── TURNSTILE VERIFICATION ────────────────────────────────────

    public function test_turnstile_passes_when_no_secret_configured()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'spam_provider'                => 'turnstile',
            'allow_remote_spam_providers' => true,
            'turnstile_site_key'          => 'site-key',
            'turnstile_secret_key'        => '',
        ];
        $this->assertTrue(gorilla_forms_verify_turnstile('some-token'));
    }

    public function test_turnstile_fails_on_api_error()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'spam_provider'                => 'turnstile',
            'allow_remote_spam_providers' => true,
            'turnstile_site_key'          => 'site-key',
            'turnstile_secret_key'        => 'secret',
        ];
        // Mock a failed response
        $GLOBALS['_test_remote_response'] = new WP_Error('http_error', 'Connection failed');
        $this->assertFalse(gorilla_forms_verify_turnstile('bad-token'));
    }

    public function test_turnstile_succeeds_on_valid_response()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'spam_provider'                => 'turnstile',
            'allow_remote_spam_providers' => true,
            'turnstile_site_key'          => 'site-key',
            'turnstile_secret_key'        => 'secret',
        ];
        $GLOBALS['_test_remote_response'] = [
            'body' => json_encode(['success' => true]),
            'response' => ['code' => 200],
        ];
        $this->assertTrue(gorilla_forms_verify_turnstile('valid-token'));
    }

    public function test_turnstile_fails_on_invalid_response()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'spam_provider'                => 'turnstile',
            'allow_remote_spam_providers' => true,
            'turnstile_site_key'          => 'site-key',
            'turnstile_secret_key'        => 'secret',
        ];
        $GLOBALS['_test_remote_response'] = [
            'body' => json_encode(['success' => false]),
            'response' => ['code' => 200],
        ];
        $this->assertFalse(gorilla_forms_verify_turnstile('bad-token'));
    }

    // ─── RECAPTCHA VERIFICATION ────────────────────────────────────

    public function test_recaptcha_passes_when_no_secret()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'spam_provider'                => 'recaptcha',
            'allow_remote_spam_providers' => true,
            'recaptcha_site_key'          => 'site-key',
            'recaptcha_secret_key'        => '',
        ];
        $this->assertTrue(gorilla_forms_verify_recaptcha('token'));
    }

    public function test_recaptcha_succeeds_above_threshold()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'spam_provider'                => 'recaptcha',
            'allow_remote_spam_providers' => true,
            'recaptcha_site_key'          => 'site-key',
            'recaptcha_secret_key'        => 'secret',
            'recaptcha_threshold'         => '0.5',
        ];
        $GLOBALS['_test_remote_response'] = [
            'body' => json_encode(['success' => true, 'score' => 0.9]),
            'response' => ['code' => 200],
        ];
        $this->assertTrue(gorilla_forms_verify_recaptcha('good-token'));
    }

    public function test_recaptcha_fails_below_threshold()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'spam_provider'                => 'recaptcha',
            'allow_remote_spam_providers' => true,
            'recaptcha_site_key'          => 'site-key',
            'recaptcha_secret_key'        => 'secret',
            'recaptcha_threshold'         => '0.5',
        ];
        $GLOBALS['_test_remote_response'] = [
            'body' => json_encode(['success' => true, 'score' => 0.2]),
            'response' => ['code' => 200],
        ];
        $this->assertFalse(gorilla_forms_verify_recaptcha('bad-token'));
    }

    // ─── VERIFY SPAM TOKEN (DISPATCHER) ────────────────────────────

    public function test_verify_spam_token_passes_for_none_provider()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = ['spam_provider' => 'none'];
        $this->assertTrue(gorilla_forms_verify_spam_token([]));
    }

    public function test_verify_spam_token_fails_missing_turnstile_token()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'spam_provider'                => 'turnstile',
            'allow_remote_spam_providers' => true,
            'turnstile_site_key'          => 'site-key',
            'turnstile_secret_key'        => 'secret',
        ];
        $result = gorilla_forms_verify_spam_token([]);
        $this->assertInstanceOf(WP_Error::class, $result);
    }

    public function test_verify_spam_token_fails_missing_recaptcha_token()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'spam_provider'                => 'recaptcha',
            'allow_remote_spam_providers' => true,
            'recaptcha_site_key'          => 'site-key',
            'recaptcha_secret_key'        => 'secret',
        ];
        $result = gorilla_forms_verify_spam_token([]);
        $this->assertInstanceOf(WP_Error::class, $result);
    }

    public function test_verify_spam_token_skips_remote_provider_until_opted_in()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'spam_provider'         => 'turnstile',
            'turnstile_site_key'    => 'site-key',
            'turnstile_secret_key'  => 'secret',
        ];

        $this->assertTrue(gorilla_forms_verify_spam_token([]));
    }
}
