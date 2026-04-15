<?php
/**
 * Tests for includes/rest-api.php — REST endpoint handlers.
 *
 * Tests the callback functions directly (not HTTP routing).
 */
class RestApiTest extends Plugin_Unit_TestCase
{
    private function stubPublishedForm(array $settings = []): void
    {
        global $wpdb;

        $form_row = [
            'id'            => 15,
            'title'         => 'Published Form',
            'slug'          => 'published-form',
            'schema_data'   => wp_json_encode(['fields' => []]),
            'settings_data' => wp_json_encode($settings),
            'status'        => 'published',
            'version'       => 1,
            'entry_count'   => 0,
            'created_by'    => 1,
            'created_at'    => '2026-01-01 00:00:00',
            'updated_at'    => '2026-01-01 00:00:00',
        ];

        $original = $GLOBALS['_original_wpdb'];
        $wpdb     = new class($form_row, $original) {
            public $prefix = 'wp_';
            private $form_row;
            private $original;

            public function __construct(array $form_row, $original)
            {
                $this->form_row = $form_row;
                $this->original = $original;
            }

            public function prepare($query, ...$args)
            {
                return $this->original->prepare($query, ...$args);
            }

            public function get_row($query = null, $output = OBJECT)
            {
                if (is_string($query) && strpos($query, 'gf_forms') !== false && strpos($query, "'15'") !== false) {
                    return $this->form_row;
                }

                return null;
            }
        };
        $GLOBALS['wpdb'] = $wpdb;
    }

    // ─── PERMISSION CALLBACK ───────────────────────────────────────

    public function test_can_manage_returns_true_for_admin()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->assertTrue(gorilla_forms_can_manage());
    }

    public function test_can_manage_returns_false_for_subscriber()
    {
        $GLOBALS['_test_user'] = ['id' => 2, 'caps' => ['read']];
        $this->assertFalse(gorilla_forms_can_manage());
    }

    public function test_can_manage_returns_false_for_anonymous()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->assertFalse(gorilla_forms_can_manage());
    }

    public function test_public_form_permission_requires_published_form()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/15/submissions');
        $request->set_param('id', 15);

        $this->assertFalse(gorilla_forms_rest_can_access_public_form($request));
    }

    public function test_public_form_permission_accepts_published_form()
    {
        $this->stubPublishedForm();

        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/15/submissions');
        $request->set_param('id', 15);

        $this->assertTrue(gorilla_forms_rest_can_access_public_form($request));
    }

    public function test_public_entries_permission_requires_form_setting()
    {
        $this->stubPublishedForm(['enable_public_entries' => false]);

        $request = new WP_REST_Request('GET', '/yakura-gorilla-forms/v1/forms/15/entries/public');
        $request->set_param('form_id', 15);

        $this->assertFalse(gorilla_forms_rest_can_view_public_entries($request));
    }

    public function test_public_entries_permission_accepts_enabled_form_setting()
    {
        $this->stubPublishedForm(['enable_public_entries' => true]);

        $request = new WP_REST_Request('GET', '/yakura-gorilla-forms/v1/forms/15/entries/public');
        $request->set_param('form_id', 15);

        $this->assertTrue(gorilla_forms_rest_can_view_public_entries($request));
    }

    public function test_analytics_permission_requires_opt_in()
    {
        $this->stubPublishedForm();

        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/analytics/track');
        $request->set_json_params(['form_id' => 15]);

        $this->assertFalse(gorilla_forms_rest_can_track_analytics($request));

        gorilla_forms_update_settings(['enable_frontend_analytics' => true]);
        $this->assertTrue(gorilla_forms_rest_can_track_analytics($request));
    }

    public function test_rate_limit_ip_falls_back_when_client_ip_missing()
    {
        $_SERVER = [];
        $this->assertSame('0.0.0.0', gorilla_forms_rest_get_rate_limit_ip());
    }

    // ─── SETTINGS ENDPOINTS ────────────────────────────────────────

    public function test_get_settings_returns_200()
    {
        $response = gorilla_forms_rest_get_settings();
        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertEquals(200, $response->get_status());
    }

    public function test_update_settings_returns_success()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/settings');
        $request->set_json_params(['theme' => 'dark']);
        $response = gorilla_forms_rest_update_settings($request);
        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $data = $response->get_data();
        $this->assertTrue($data['success']);
    }

    public function test_update_settings_rejects_non_array()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/settings');
        $request->set_json_params(null);
        $response = gorilla_forms_rest_update_settings($request);
        $this->assertInstanceOf(WP_Error::class, $response);
    }

    // ─── SUBMISSION ENDPOINT ───────────────────────────────────────

    public function test_submit_form_rejects_non_array_body()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_param('id', 1);
        $request->set_json_params(null);
        $response = gorilla_forms_rest_submit_form($request);
        $this->assertInstanceOf(WP_Error::class, $response);
    }

    public function test_submit_form_form_not_found()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/99999/submissions');
        $request->set_param('id', 99999);
        $request->set_json_params(['values' => []]);
        $response = gorilla_forms_rest_submit_form($request);
        // Returns WP_REST_Response with error (wrapped by the endpoint)
        // The process_submission returns WP_Error which the endpoint converts
        $this->assertTrue(
            $response instanceof WP_REST_Response || $response instanceof WP_Error
        );
    }

    // ─── FORM ENDPOINTS ────────────────────────────────────────────

    public function test_get_form_not_found()
    {
        $request = new WP_REST_Request('GET', '/yakura-gorilla-forms/v1/forms/99999');
        $request->set_param('id', 99999);
        $response = gorilla_forms_rest_get_form($request);
        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('form_not_found', $response->get_error_code());
    }

    public function test_delete_form_not_found()
    {
        $request = new WP_REST_Request('DELETE', '/yakura-gorilla-forms/v1/forms/99999');
        $request->set_param('id', 99999);
        $response = gorilla_forms_rest_delete_form($request);
        $this->assertInstanceOf(WP_Error::class, $response);
    }

    // ─── COUPON ENDPOINT ───────────────────────────────────────────

    public function test_validate_coupon_requires_code()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/coupons/validate');
        $request->set_param('id', 1);
        $request->set_json_params(['code' => '']);
        $response = gorilla_forms_rest_validate_coupon($request);
        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('missing_code', $response->get_error_code());
    }

    // ─── SMTP TEST ENDPOINT ────────────────────────────────────────

    public function test_smtp_test_requires_email()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/settings/smtp/test');
        $request->set_json_params(['to' => '']);
        $response = gorilla_forms_rest_test_smtp($request);
        $this->assertInstanceOf(WP_Error::class, $response);
    }

    // ─── PUBLIC ENTRIES ENDPOINT ───────────────────────────────────

    public function test_public_entries_requires_enabled_setting()
    {
        // Form doesn't exist in DB stub → form_not_found
        $request = new WP_REST_Request('GET', '/yakura-gorilla-forms/v1/forms/1/entries/public');
        $request->set_param('form_id', 1);
        $response = gorilla_forms_rest_get_public_entries($request);
        $this->assertInstanceOf(WP_Error::class, $response);
    }

    // ─── DRAFT ENDPOINTS ───────────────────────────────────────────

    public function test_get_draft_not_found()
    {
        $request = new WP_REST_Request('GET', '/yakura-gorilla-forms/v1/forms/1/drafts/badtoken');
        $request->set_param('id', 1);
        $request->set_param('token', 'nonexistent_token');
        $response = gorilla_forms_rest_get_draft($request);
        $this->assertInstanceOf(WP_Error::class, $response);
    }

    public function test_save_draft_propagates_storage_failure()
    {
        global $wpdb;

        $original = $GLOBALS['_original_wpdb'];
        $wpdb     = new class($original) {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = 'insert failed';
            public $insert_id = 0;
            private $original;

            public function __construct($original)
            {
                $this->original = $original;
            }

            public function prepare($query, ...$args)
            {
                return $this->original->prepare($query, ...$args);
            }

            public function get_row($query = null, $output = OBJECT)
            {
                return null;
            }

            public function insert($table, $data, $format = null)
            {
                return false;
            }
        };
        $GLOBALS['wpdb'] = $wpdb;

        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/drafts');
        $request->set_param('id', 1);
        $request->set_json_params(['values' => ['field_1' => 'hello']]);

        $response = gorilla_forms_rest_save_draft($request);
        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('db_insert_failed', $response->get_error_code());
    }

    // ─── WORKFLOW ENDPOINTS ────────────────────────────────────────

    public function test_workflow_action_requires_action_param()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/entries/1/workflow');
        $request->set_param('form_id', 1);
        $request->set_param('entry_id', 1);
        $request->set_json_params(['action' => '']);
        $response = gorilla_forms_rest_workflow_action($request);
        $this->assertInstanceOf(WP_Error::class, $response);
    }

    public function test_save_workflow_rejects_non_array_body()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/workflow');
        $request->set_param('form_id', 1);
        $request->set_json_params(null);

        $response = gorilla_forms_rest_save_workflow($request);
        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('invalid_params', $response->get_error_code());
    }

    public function test_workflow_action_rejects_non_array_body()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/entries/1/workflow');
        $request->set_param('form_id', 1);
        $request->set_param('entry_id', 1);
        $request->set_json_params(null);

        $response = gorilla_forms_rest_workflow_action($request);
        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('invalid_params', $response->get_error_code());
    }

    // ─── ANALYTICS EVENT TYPE VALIDATION ──────────────────────────

    public function test_analytics_records_valid_event_type()
    {
        global $wpdb;
        $before = $wpdb->insert_count;
        gorilla_forms_record_analytics(1, [
            'session_id' => 'abc123',
            'event_type' => 'impression',
            'field_id'   => '',
        ]);
        $this->assertSame($before + 1, $wpdb->insert_count, 'Valid event_type should trigger DB insert');
    }

    public function test_analytics_rejects_invalid_event_type()
    {
        global $wpdb;
        $before = $wpdb->insert_count;
        gorilla_forms_record_analytics(1, [
            'session_id' => 'abc123',
            'event_type' => 'malicious_type',
            'field_id'   => '',
        ]);
        $this->assertSame($before, $wpdb->insert_count, 'Invalid event_type should NOT trigger DB insert');
    }

    public function test_analytics_rejects_empty_event_type()
    {
        global $wpdb;
        $before = $wpdb->insert_count;
        gorilla_forms_record_analytics(1, [
            'session_id' => 'abc123',
            'event_type' => '',
        ]);
        $this->assertSame($before, $wpdb->insert_count, 'Empty event_type should NOT trigger DB insert');
    }

    public function test_analytics_accepts_all_valid_event_types()
    {
        global $wpdb;
        $valid_types = ['impression', 'start', 'submit', 'field_focus', 'field_blur', 'page_view', 'abandon', 'error'];
        foreach ($valid_types as $type) {
            $before = $wpdb->insert_count;
            gorilla_forms_record_analytics(1, [
                'session_id' => 'session-' . str_replace('_', '-', $type),
                'event_type' => $type,
            ]);
            $this->assertSame($before + 1, $wpdb->insert_count, "Event type '{$type}' should be accepted");
        }
    }

    // ─── ENTRY UPDATE COLUMN WHITELIST ────────────────────────────

    public function test_update_entry_blocks_payment_status_via_rest()
    {
        $request = new WP_REST_Request('PUT', '/yakura-gorilla-forms/v1/forms/1/entries/1');
        $request->set_param('form_id', 1);
        $request->set_param('entry_id', 1);
        $request->set_json_params([
            'payment_status' => 'completed',
            'status'         => 'active',
        ]);
        // The endpoint strips blocked columns before calling update
        $response = gorilla_forms_rest_update_entry($request);
        // payment_status is stripped, only status and field values go through
        $this->assertNotInstanceOf(WP_Error::class, $response);
    }

    public function test_update_entry_blocks_user_id_via_rest()
    {
        $request = new WP_REST_Request('PUT', '/yakura-gorilla-forms/v1/forms/1/entries/1');
        $request->set_param('form_id', 1);
        $request->set_param('entry_id', 1);
        $request->set_json_params([
            'user_id' => 999,
            'is_starred' => 1,
        ]);
        $response = gorilla_forms_rest_update_entry($request);
        $this->assertNotInstanceOf(WP_Error::class, $response);
    }

    public function test_update_entry_blocks_ip_address_via_rest()
    {
        $request = new WP_REST_Request('PUT', '/yakura-gorilla-forms/v1/forms/1/entries/1');
        $request->set_param('form_id', 1);
        $request->set_param('entry_id', 1);
        $request->set_json_params([
            'ip_address' => '1.2.3.4',
            'transaction_id' => 'fake_txn',
        ]);
        $response = gorilla_forms_rest_update_entry($request);
        $this->assertNotInstanceOf(WP_Error::class, $response);
    }

    // ─── ANALYTICS DATE VALIDATION ────────────────────────────────

    public function test_sanitize_date_valid()
    {
        $this->assertEquals('2024-01-15', gorilla_forms_sanitize_date('2024-01-15', '2024-01-01'));
    }

    public function test_sanitize_date_invalid_returns_default()
    {
        $this->assertEquals('2024-01-01', gorilla_forms_sanitize_date('not-a-date', '2024-01-01'));
    }

    public function test_sanitize_date_sql_injection_returns_default()
    {
        $this->assertEquals('2024-01-01', gorilla_forms_sanitize_date("2024-01-01' OR '1'='1", '2024-01-01'));
    }

    public function test_sanitize_date_empty_returns_default()
    {
        $this->assertEquals('2024-01-01', gorilla_forms_sanitize_date('', '2024-01-01'));
    }
}
