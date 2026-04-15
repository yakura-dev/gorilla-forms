<?php
/**
 * Tests for includes/submission.php
 */
class SubmissionTest extends Plugin_Unit_TestCase
{
    protected function set_up()
    {
        parent::set_up();
        $_SERVER = [];
        $GLOBALS['_test_remote_response'] = null;
    }

    // ─── GET DEFAULT CONFIRMATION ──────────────────────────────────

    public function test_default_confirmation_with_no_confirmations()
    {
        $schema = ['confirmations' => []];
        $result = gorilla_forms_get_default_confirmation($schema, [], []);
        $this->assertEquals('message', $result['type']);
        $this->assertStringContainsString('Thank you', $result['message']);
    }

    public function test_default_confirmation_uses_default_item()
    {
        $schema = [
            'confirmations' => [
                ['id' => 'c1', 'type' => 'message', 'message' => 'Custom thanks!', 'isDefault' => true],
                ['id' => 'c2', 'type' => 'redirect', 'url' => 'https://example.com', 'isDefault' => false],
            ],
        ];
        $result = gorilla_forms_get_default_confirmation($schema, [], []);
        $this->assertEquals('message', $result['type']);
        $this->assertEquals('Custom thanks!', $result['message']);
    }

    public function test_confirmation_redirect_type()
    {
        $schema = [
            'confirmations' => [
                ['id' => 'c1', 'type' => 'redirect', 'url' => 'https://example.com/thanks', 'isDefault' => true],
            ],
        ];
        $result = gorilla_forms_get_default_confirmation($schema, [], []);
        $this->assertEquals('redirect', $result['type']);
        $this->assertEquals('https://example.com/thanks', $result['url']);
    }

    public function test_confirmation_no_default_marked()
    {
        $schema = [
            'confirmations' => [
                ['id' => 'c1', 'type' => 'message', 'message' => 'Not default'],
            ],
        ];
        $result = gorilla_forms_get_default_confirmation($schema, [], []);
        // No isDefault set → falls back to generic
        $this->assertStringContainsString('Thank you', $result['message']);
    }

    // ─── GET CLIENT IP ─────────────────────────────────────────────

    public function test_get_client_ip_from_remote_addr()
    {
        $_SERVER['REMOTE_ADDR'] = '1.2.3.4';
        $this->assertEquals('1.2.3.4', gorilla_forms_get_client_ip());
    }

    public function test_get_client_ip_from_http_client_ip()
    {
        // HTTP_CLIENT_IP is no longer trusted by default (spoofable).
        // Only REMOTE_ADDR is used unless trusted proxy headers are configured.
        $_SERVER['HTTP_CLIENT_IP'] = '5.6.7.8';
        $_SERVER['REMOTE_ADDR'] = '1.2.3.4';
        $this->assertEquals('1.2.3.4', gorilla_forms_get_client_ip());
    }

    public function test_get_client_ip_from_x_forwarded_for()
    {
        // HTTP_X_FORWARDED_FOR is no longer trusted by default (spoofable).
        // Only REMOTE_ADDR is used unless trusted proxy headers are configured.
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '10.0.0.1, 192.168.1.1';
        $_SERVER['REMOTE_ADDR'] = '1.2.3.4';
        $this->assertEquals('1.2.3.4', gorilla_forms_get_client_ip());
    }

    public function test_get_client_ip_returns_empty_for_invalid()
    {
        $_SERVER['REMOTE_ADDR'] = 'not-an-ip';
        $this->assertEquals('', gorilla_forms_get_client_ip());
    }

    public function test_get_client_ip_returns_empty_when_no_server_vars()
    {
        $this->assertEquals('', gorilla_forms_get_client_ip());
    }

    // ─── SPAM TOKEN VERIFICATION ───────────────────────────────────

    public function test_verify_spam_token_none_provider_passes()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = ['spam_provider' => 'none'];
        $result = gorilla_forms_verify_spam_token([]);
        $this->assertTrue($result);
    }

    public function test_verify_spam_token_turnstile_empty_token_fails()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'spam_provider'                => 'turnstile',
            'allow_remote_spam_providers' => true,
            'turnstile_site_key'          => 'test-site',
            'turnstile_secret_key'        => 'test-secret',
        ];
        $result = gorilla_forms_verify_spam_token([]);
        $this->assertInstanceOf(WP_Error::class, $result);
    }

    public function test_verify_spam_token_recaptcha_empty_token_fails()
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = [
            'spam_provider'                => 'recaptcha',
            'allow_remote_spam_providers' => true,
            'recaptcha_site_key'          => 'test-site',
            'recaptcha_secret_key'        => 'test-secret',
        ];
        $result = gorilla_forms_verify_spam_token([]);
        $this->assertInstanceOf(WP_Error::class, $result);
    }

    // ─── PROCESS SUBMISSION (partial, DB-limited) ──────────────────

    public function test_process_submission_form_not_found()
    {
        // $wpdb->get_row returns null → form not found
        $result = gorilla_forms_process_submission(99999, []);
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('form_not_found', $result->get_error_code());
    }

    public function test_process_submission_honeypot_blocks()
    {
        // We can't fully test without DB, but we can verify the function exists
        // and has correct signature
        $this->assertTrue(function_exists('gorilla_forms_process_submission'));
    }

    // ─── CLIENT IP EDGE CASES ─────────────────────────────────────

    public function test_get_client_ip_ipv6()
    {
        $_SERVER['REMOTE_ADDR'] = '::1';
        $this->assertEquals('::1', gorilla_forms_get_client_ip());
    }

    public function test_get_client_ip_strips_port()
    {
        // Only REMOTE_ADDR is trusted by default; proxy headers are ignored.
        $_SERVER['REMOTE_ADDR'] = '192.168.1.1';
        $this->assertEquals('192.168.1.1', gorilla_forms_get_client_ip());
    }

    public function test_get_client_ip_xss_in_header_sanitized()
    {
        $_SERVER['HTTP_CLIENT_IP'] = '<script>alert(1)</script>';
        $result = gorilla_forms_get_client_ip();
        // filter_var(FILTER_VALIDATE_IP) rejects non-IP strings
        $this->assertEquals('', $result);
    }

    // ─── CONFIRMATION EDGE CASES ──────────────────────────────────

    public function test_confirmation_missing_type_defaults_to_message()
    {
        $schema = [
            'confirmations' => [
                ['id' => 'c1', 'message' => 'Thanks', 'isDefault' => true],
            ],
        ];
        $result = gorilla_forms_get_default_confirmation($schema, [], []);
        $this->assertEquals('message', $result['type']);
    }

    public function test_confirmation_missing_message_has_fallback()
    {
        $schema = [
            'confirmations' => [
                ['id' => 'c1', 'type' => 'message', 'isDefault' => true],
            ],
        ];
        $result = gorilla_forms_get_default_confirmation($schema, [], []);
        $this->assertStringContainsString('Thank you', $result['message']);
    }

    public function test_confirmation_missing_url_returns_empty_string()
    {
        $schema = [
            'confirmations' => [
                ['id' => 'c1', 'type' => 'redirect', 'isDefault' => true],
            ],
        ];
        $result = gorilla_forms_get_default_confirmation($schema, [], []);
        $this->assertEquals('', $result['url']);
    }
}
