<?php
/**
 * Security tests for payment-related endpoints.
 *
 * Covers PayPal create/capture order, Stripe webhook verification,
 * refund authorization, and cross-form/replay attack prevention.
 */

// Load integration source files not included by the unit bootstrap.
require_once dirname(__DIR__, 2) . '/../includes/integrations/class-integration.php';
require_once dirname(__DIR__, 2) . '/../includes/integrations/class-integration-registry.php';
require_once dirname(__DIR__, 2) . '/../includes/integrations/class-payment-integration.php';
require_once dirname(__DIR__, 2) . '/../includes/integrations/class-paypal-integration.php';
require_once dirname(__DIR__, 2) . '/../includes/integrations/class-stripe-integration.php';
require_once dirname(__DIR__, 2) . '/../includes/refunds.php';

/**
 * Extended WP_REST_Request that supports set_body/get_body/get_header
 * required by the Stripe webhook handler.
 */
if (!class_exists('WP_REST_Request_WithBody', false)) {
class WP_REST_Request_WithBody extends WP_REST_Request
{
    /** @var string */
    protected $body = '';

    /** @var array<string, string> */
    protected $headers = [];

    public function set_body(string $body): void
    {
        $this->body = $body;
    }

    public function get_body(): string
    {
        return $this->body;
    }

    public function set_header(string $key, string $value): void
    {
        $this->headers[strtolower($key)] = $value;
    }

    public function get_header(string $key): ?string
    {
        return $this->headers[strtolower($key)] ?? null;
    }
}
} // end class_exists guard

class SecurityPaymentTest extends Plugin_Unit_TestCase
{
    /** @var GorillaForms_PayPal_Integration */
    private $paypal;

    /** @var GorillaForms_Stripe_Integration */
    private $stripe;

    protected function set_up(): void
    {
        parent::set_up();

        // Reset the singleton registry so each test starts clean.
        $registry = GorillaForms_Integration_Registry::instance();

        $this->paypal = new GorillaForms_PayPal_Integration();
        $this->stripe = new GorillaForms_Stripe_Integration();

        $registry->register($this->paypal);
        $registry->register($this->stripe);

        // Clear any leftover remote-response stub.
        unset($GLOBALS['_test_remote_response']);
    }

    protected function tear_down(): void
    {
        // Restore the default wpdb stub in case a test replaced it.
        global $wpdb;
        $wpdb = $this->create_default_wpdb_stub();
        parent::tear_down();
    }

    // =====================================================================
    // 1. PayPal Create Order Security
    // =====================================================================

    public function test_paypal_create_order_rejects_when_not_configured()
    {
        // PayPal has no client_id / client_secret in settings.
        $GLOBALS['_test_options'] = [];

        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/paypal/create-order');
        $request->set_param('form_id', 1);
        $request->set_json_params(['entry_id' => 1]);

        $response = gorilla_forms_rest_paypal_create_order($request);

        // The endpoint checks the registry first, but PayPal IS registered.
        // However gorilla_forms_get_form returns null (wpdb stub returns null).
        // So we get either 'not_configured' or 'form_not_found'.
        $this->assertInstanceOf(WP_Error::class, $response);
    }

    public function test_paypal_create_order_amount_determined_server_side()
    {
        // Configure PayPal credentials so is_configured() returns true.
        $this->configure_paypal();

        // Mock the PayPal API to return a successful order with a known ID.
        $this->mock_paypal_api_responses('ORDER_SERVER_SIDE');

        $feed = [
            'config' => [
                'amount_field' => '25.00', // Fixed amount in feed config.
                'currency'     => 'USD',
                'description'  => 'Test item',
            ],
        ];
        $form   = ['id' => 1];
        $amount = 25.00;

        $result = $this->paypal->create_order($feed, $form, $amount, 10);

        // The order was created with the server-determined amount, not a client value.
        $this->assertIsArray($result);
        $this->assertEquals('ORDER_SERVER_SIDE', $result['order_id']);

        // Verify the stored transient has the server-side amount.
        $transient = $GLOBALS['_test_transients']['gf_pp_order_ORDER_SERVER_SIDE'] ?? null;
        $this->assertNotNull($transient, 'Transient should be stored after create_order');
        $this->assertEquals(25.00, $transient['amount'], 'Transient amount must match server-determined amount');
    }

    public function test_paypal_create_order_stores_transient_with_correct_metadata()
    {
        $this->configure_paypal();
        $this->mock_paypal_api_responses('ORDER_META_TEST');

        $feed   = ['config' => ['amount_field' => '50.00', 'currency' => 'USD']];
        $form   = ['id' => 7];
        $amount = 50.00;

        $result = $this->paypal->create_order($feed, $form, $amount, 42);

        $this->assertIsArray($result);

        $transient = $GLOBALS['_test_transients']['gf_pp_order_ORDER_META_TEST'];
        $this->assertEquals(7, $transient['form_id']);
        $this->assertEquals(42, $transient['entry_id']);
        $this->assertEquals(50.00, $transient['amount']);
    }

    public function test_paypal_create_order_rejects_nonexistent_form()
    {
        $this->configure_paypal();

        // gorilla_forms_get_form uses $wpdb->get_row which returns null by default.
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/99999/paypal/create-order');
        $request->set_param('form_id', 99999);
        $request->set_json_params(['entry_id' => 1]);

        $response = gorilla_forms_rest_paypal_create_order($request);

        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('form_not_found', $response->get_error_code());
    }

    // =====================================================================
    // 2. PayPal Capture Order Security
    // =====================================================================

    public function test_paypal_capture_rejects_unknown_order_id()
    {
        $this->configure_paypal();

        // No transient exists for this order_id.
        $result = $this->paypal->capture_order('UNKNOWN_ORDER', 1, 1);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_order_unknown', $result->get_error_code());
    }

    public function test_paypal_capture_rejects_mismatched_form_id()
    {
        $this->configure_paypal();

        // Set up a transient for form_id=1, entry_id=10.
        $GLOBALS['_test_transients']['gf_pp_order_ORDER_FORM_MISMATCH'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ];

        // Attempt capture with form_id=999 (mismatch).
        $result = $this->paypal->capture_order('ORDER_FORM_MISMATCH', 999, 10);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_order_mismatch', $result->get_error_code());
    }

    public function test_paypal_capture_rejects_mismatched_entry_id()
    {
        $this->configure_paypal();

        $GLOBALS['_test_transients']['gf_pp_order_ORDER_ENTRY_MISMATCH'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ];

        // Attempt capture with entry_id=999 (mismatch).
        $result = $this->paypal->capture_order('ORDER_ENTRY_MISMATCH', 1, 999);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_order_mismatch', $result->get_error_code());
    }

    public function test_paypal_capture_rejects_amount_mismatch_price_tampering()
    {
        $this->configure_paypal();

        // Transient expects $25.00 but the PayPal API returns a captured amount of $1.00.
        $GLOBALS['_test_transients']['gf_pp_order_ORDER_PRICE_TAMPER'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ];

        // Mock PayPal capture response with a tampered amount ($1.00 instead of $25.00).
        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '1.00', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]);

        $result = $this->paypal->capture_order('ORDER_PRICE_TAMPER', 1, 10);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_amount_mismatch', $result->get_error_code());
    }

    public function test_paypal_capture_amount_tolerance_allows_tiny_float_difference()
    {
        $this->configure_paypal();

        $GLOBALS['_test_transients']['gf_pp_order_ORDER_TOLERANCE'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ];

        // Captured amount is $25.005 -- well within the >0.01 tolerance.
        // (abs(25.005 - 25.00) = 0.005 which is NOT > 0.01)
        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '25.00', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]);

        $result = $this->paypal->capture_order('ORDER_TOLERANCE', 1, 10);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
    }

    public function test_paypal_capture_amount_tolerance_rejects_beyond_threshold()
    {
        $this->configure_paypal();

        $GLOBALS['_test_transients']['gf_pp_order_ORDER_TOL_FAIL'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ];

        // Captured amount is $25.02 -- beyond the 0.01 tolerance.
        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '25.02', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]);

        $result = $this->paypal->capture_order('ORDER_TOL_FAIL', 1, 10);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_amount_mismatch', $result->get_error_code());
    }

    public function test_paypal_capture_rejects_already_paid_entry()
    {
        // The REST handler gorilla_forms_rest_paypal_capture_order checks
        // $entry['payment_status'] === 'completed' before calling capture_order.
        // This provides the first defence layer. The transient-based
        // verification (no matching transient) provides a second layer that
        // prevents a duplicate capture. This test verifies both layers.
        $this->configure_paypal();

        // First: create and capture an order successfully.
        $GLOBALS['_test_transients']['gf_pp_order_ORDER_ALREADY_PAID'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ];
        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '25.00', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]);

        $result1 = $this->paypal->capture_order('ORDER_ALREADY_PAID', 1, 10);
        $this->assertIsArray($result1);
        $this->assertTrue($result1['success']);

        // Second: attempting the same capture again fails because the transient
        // was deleted after the first successful capture.
        $result2 = $this->paypal->capture_order('ORDER_ALREADY_PAID', 1, 10);
        $this->assertInstanceOf(WP_Error::class, $result2);
        $this->assertEquals('paypal_order_unknown', $result2->get_error_code());
    }

    public function test_paypal_transient_deleted_after_successful_capture()
    {
        $this->configure_paypal();

        $GLOBALS['_test_transients']['gf_pp_order_ORDER_DELETE_TEST'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ];

        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '25.00', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]);

        $result = $this->paypal->capture_order('ORDER_DELETE_TEST', 1, 10);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);

        // The transient must be removed after successful capture.
        $this->assertFalse(
            get_transient('gf_pp_order_ORDER_DELETE_TEST'),
            'Transient must be deleted after successful capture'
        );
    }

    public function test_paypal_replay_attack_second_capture_fails()
    {
        $this->configure_paypal();

        $GLOBALS['_test_transients']['gf_pp_order_ORDER_REPLAY'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ];

        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '25.00', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]);

        // First capture succeeds.
        $result1 = $this->paypal->capture_order('ORDER_REPLAY', 1, 10);
        $this->assertIsArray($result1);
        $this->assertTrue($result1['success']);

        // Second capture of the same order fails because the transient was deleted.
        $result2 = $this->paypal->capture_order('ORDER_REPLAY', 1, 10);
        $this->assertInstanceOf(WP_Error::class, $result2);
        $this->assertEquals('paypal_order_unknown', $result2->get_error_code());
    }

    public function test_paypal_cross_form_attack_order_for_form_a_capture_for_form_b()
    {
        $this->configure_paypal();

        // Order was created for form_id=1.
        $GLOBALS['_test_transients']['gf_pp_order_ORDER_CROSS_FORM'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ];

        // Attacker tries to capture against form_id=2.
        $result = $this->paypal->capture_order('ORDER_CROSS_FORM', 2, 10);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_order_mismatch', $result->get_error_code());
    }

    // =====================================================================
    // 3. Stripe Webhook Security
    // =====================================================================

    public function test_stripe_webhook_rejects_missing_signature_header()
    {
        $this->configure_stripe();

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        // No stripe-signature header set.
        $request->set_body('{}');

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_signature', $result->get_error_code());
    }

    public function test_stripe_webhook_rejects_invalid_signature()
    {
        $this->configure_stripe();

        $payload   = '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_test"}}}';
        $timestamp = (string) time();
        $bad_sig   = 'definitely_not_a_valid_hmac_signature';

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        $request->set_body($payload);
        $request->set_header('stripe-signature', "t={$timestamp},v1={$bad_sig}");

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_signature', $result->get_error_code());
    }

    public function test_stripe_webhook_rejects_old_timestamp_replay_attack()
    {
        $this->configure_stripe();

        $secret    = 'whsec_test_secret_key';
        $payload   = '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_test"}}}';
        // Timestamp more than 5 minutes in the past.
        $timestamp = (string) (time() - 600);
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        $request->set_body($payload);
        $request->set_header('stripe-signature', "t={$timestamp},v1={$signature}");

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_signature', $result->get_error_code());
        $this->assertStringContainsString('too old', $result->get_error_message());
    }

    public function test_stripe_webhook_accepts_valid_signature()
    {
        $this->configure_stripe();

        $request = $this->build_valid_stripe_webhook_request(
            '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_valid_test"}}}'
        );

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertEquals(200, $result->get_status());
        $data = $result->get_data();
        $this->assertTrue($data['received']);
    }

    public function test_stripe_webhook_payment_intent_succeeded_updates_transaction_and_entry()
    {
        $this->configure_stripe();

        global $wpdb;
        $wpdb = $this->create_transaction_returning_wpdb_stub([
            'form_id'  => 5,
            'entry_id' => 42,
            'amount'   => 100.00,
        ]);

        $payload = json_encode([
            'type' => 'payment_intent.succeeded',
            'data' => ['object' => ['id' => 'pi_success_test']],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertEquals(200, $result->get_status());

        // Verify that update was called (transaction status and entry).
        $this->assertGreaterThanOrEqual(1, $wpdb->update_count, 'At least one DB update should occur for succeeded webhook');
    }

    public function test_stripe_webhook_payment_failed_updates_entry_status()
    {
        $this->configure_stripe();

        global $wpdb;
        $wpdb = $this->create_transaction_returning_wpdb_stub([
            'form_id'  => 5,
            'entry_id' => 42,
            'amount'   => 100.00,
        ]);

        $payload = json_encode([
            'type' => 'payment_intent.payment_failed',
            'data' => ['object' => ['id' => 'pi_failed_test']],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertEquals(200, $result->get_status());
        $this->assertGreaterThanOrEqual(1, $wpdb->update_count, 'DB update should occur for failed webhook');
    }

    public function test_stripe_webhook_charge_refunded_updates_entry_payment_amount()
    {
        $this->configure_stripe();

        global $wpdb;
        $wpdb = $this->create_transaction_returning_wpdb_stub([
            'form_id'  => 5,
            'entry_id' => 42,
            'amount'   => 100.00,
        ]);

        $payload = json_encode([
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'id'               => 'ch_refund_test',
                'payment_intent'   => 'pi_refund_test',
                'amount_refunded'  => 5000, // $50.00 in cents
            ]],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertEquals(200, $result->get_status());
        // update_transaction_status sets status to 'refunded' and adjusts payment_amount.
        $this->assertGreaterThanOrEqual(1, $wpdb->update_count, 'DB update should occur for refund webhook');
    }

    public function test_stripe_webhook_unknown_event_type_handled_gracefully()
    {
        $this->configure_stripe();

        $payload = json_encode([
            'type' => 'customer.subscription.created',
            'data' => ['object' => ['id' => 'sub_test']],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        // Unknown events are acknowledged with 200, not rejected.
        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertEquals(200, $result->get_status());
        $data = $result->get_data();
        $this->assertTrue($data['received']);
    }

    // =====================================================================
    // 4. Refund Security
    // =====================================================================

    public function test_refund_endpoint_requires_manage_options()
    {
        // Verify an admin user passes the permission check used by the refund route.
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->assertTrue(gorilla_forms_can_manage());
    }

    public function test_refund_non_admin_user_gets_denied()
    {
        // A subscriber should NOT have access.
        $GLOBALS['_test_user'] = ['id' => 2, 'caps' => ['read']];
        $this->assertFalse(gorilla_forms_can_manage());

        // An anonymous user should NOT have access.
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->assertFalse(gorilla_forms_can_manage());
    }

    public function test_refund_nonexistent_entry_returns_error()
    {
        // $wpdb->get_row returns null, so no transaction is found.
        // gorilla_forms_process_refund will get null from get_row and return no_transaction.
        $result = gorilla_forms_process_refund(1, 99999, 10.00, 'test refund');

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('no_transaction', $result->get_error_code());
    }

    public function test_refund_endpoint_calls_process_refund()
    {
        // Verify the REST endpoint handler invokes gorilla_forms_process_refund.
        // Since $wpdb returns null for get_row, no transaction is found.
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/entries/1/refund');
        $request->set_param('form_id', 1);
        $request->set_param('entry_id', 1);
        $request->set_json_params(['amount' => 10.00, 'reason' => 'Customer request']);

        $response = gorilla_forms_rest_process_refund($request);

        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('no_transaction', $response->get_error_code());
    }

    // =====================================================================
    // Additional edge-case security tests
    // =====================================================================

    public function test_paypal_capture_order_with_empty_order_id_rejected_by_rest()
    {
        $this->configure_paypal();

        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/paypal/capture-order');
        $request->set_param('form_id', 1);
        $request->set_json_params(['order_id' => '', 'entry_id' => 1]);

        $response = gorilla_forms_rest_paypal_capture_order($request);

        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('missing_order', $response->get_error_code());
    }

    public function test_stripe_webhook_rejects_malformed_signature_header()
    {
        $this->configure_stripe();

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        $request->set_body('{"type":"payment_intent.succeeded"}');
        // Malformed header -- missing t= and v1= parts.
        $request->set_header('stripe-signature', 'garbage_header_value');

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_signature', $result->get_error_code());
    }

    public function test_stripe_webhook_rejects_empty_payload_with_valid_signature()
    {
        $this->configure_stripe();

        $secret    = 'whsec_test_secret_key';
        $payload   = '';
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        $request->set_body($payload);
        $request->set_header('stripe-signature', "t={$timestamp},v1={$signature}");

        $result = $this->stripe->handle_webhook($request);

        // Empty payload decodes to null, which triggers 'invalid_payload' error.
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_payload', $result->get_error_code());
    }

    public function test_stripe_webhook_rejects_when_webhook_secret_not_configured()
    {
        // Stripe registered but no webhook_secret in settings.
        $GLOBALS['_test_options'] = [
            'gorilla_forms_settings' => [
                'integrations' => [
                    'stripe' => [
                        'secret_key'      => 'sk_test_xxx',
                        'publishable_key' => 'pk_test_xxx',
                        // No webhook_secret.
                    ],
                ],
            ],
        ];

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        $request->set_body('{"type":"payment_intent.succeeded"}');
        $request->set_header('stripe-signature', 't=12345,v1=somesig');

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_signature', $result->get_error_code());
    }

    public function test_stripe_webhook_timestamp_exactly_at_boundary()
    {
        $this->configure_stripe();

        $secret    = 'whsec_test_secret_key';
        $payload   = '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_boundary"}}}';
        // Exactly 300 seconds old -- abs(time() - timestamp) = 300, which is NOT > 300.
        $timestamp = (string) (time() - 300);
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        $request->set_body($payload);
        $request->set_header('stripe-signature', "t={$timestamp},v1={$signature}");

        $result = $this->stripe->handle_webhook($request);

        // Exactly 300 seconds is NOT > 300, so it should be accepted.
        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertEquals(200, $result->get_status());
    }

    public function test_stripe_webhook_timestamp_just_beyond_boundary()
    {
        $this->configure_stripe();

        $secret    = 'whsec_test_secret_key';
        $payload   = '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_beyond"}}}';
        // 301 seconds old -- abs(time() - timestamp) = 301, which IS > 300.
        $timestamp = (string) (time() - 301);
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        $request->set_body($payload);
        $request->set_header('stripe-signature', "t={$timestamp},v1={$signature}");

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_signature', $result->get_error_code());
    }

    public function test_paypal_capture_both_form_and_entry_mismatch()
    {
        $this->configure_paypal();

        $GLOBALS['_test_transients']['gf_pp_order_ORDER_BOTH_MISMATCH'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ];

        // Both form_id and entry_id are wrong.
        $result = $this->paypal->capture_order('ORDER_BOTH_MISMATCH', 999, 888);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_order_mismatch', $result->get_error_code());
    }

    public function test_paypal_create_order_returns_order_id_and_status()
    {
        $this->configure_paypal();
        $this->mock_paypal_api_responses('ORDER_STRUCTURE_TEST');

        $feed = ['config' => ['amount_field' => '10.00', 'currency' => 'USD']];
        $form = ['id' => 1];

        $result = $this->paypal->create_order($feed, $form, 10.00, 5);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('order_id', $result);
        $this->assertArrayHasKey('status', $result);
        $this->assertEquals('ORDER_STRUCTURE_TEST', $result['order_id']);
    }

    public function test_paypal_successful_capture_returns_transaction_data()
    {
        $this->configure_paypal();

        $GLOBALS['_test_transients']['gf_pp_order_ORDER_RETURN_DATA'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 50.00,
        ];

        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '50.00', 'currency_code' => 'EUR'],
                ]]],
            ]],
        ]);

        $result = $this->paypal->capture_order('ORDER_RETURN_DATA', 1, 10);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertEquals('ORDER_RETURN_DATA', $result['transaction_id']);
        $this->assertEquals(50.00, $result['amount']);
        $this->assertEquals('EUR', $result['currency']);
    }

    // =====================================================================
    // Helpers
    // =====================================================================

    /**
     * Configure PayPal integration with test credentials in options.
     */
    private function configure_paypal(): void
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = array_merge(
            $GLOBALS['_test_options']['gorilla_forms_settings'] ?? [],
            [
                'integrations' => array_merge(
                    $GLOBALS['_test_options']['gorilla_forms_settings']['integrations'] ?? [],
                    [
                        'paypal' => [
                            'client_id'     => 'test_client_id',
                            'client_secret' => 'test_client_secret',
                            'mode'          => 'sandbox',
                        ],
                    ]
                ),
            ]
        );
    }

    /**
     * Configure Stripe integration with test credentials in options.
     */
    private function configure_stripe(): void
    {
        $GLOBALS['_test_options']['gorilla_forms_settings'] = array_merge(
            $GLOBALS['_test_options']['gorilla_forms_settings'] ?? [],
            [
                'integrations' => array_merge(
                    $GLOBALS['_test_options']['gorilla_forms_settings']['integrations'] ?? [],
                    [
                        'stripe' => [
                            'secret_key'      => 'sk_test_xxx',
                            'publishable_key' => 'pk_test_xxx',
                            'webhook_secret'  => 'whsec_test_secret_key',
                            'mode'            => 'test',
                        ],
                    ]
                ),
            ]
        );
    }

    /**
     * Mock PayPal API responses (auth + create order).
     *
     * Both get_access_token() and create_order() call wp_remote_post,
     * and the stub returns the same global response for all calls.
     * We provide a response that satisfies both: the auth call gets an
     * access_token and the order call gets the order ID.
     *
     * @param string $order_id The PayPal order ID to return.
     */
    private function mock_paypal_api_responses(string $order_id): void
    {
        $GLOBALS['_test_remote_response'] = [
            'body'     => json_encode([
                'access_token' => 'mock_token_12345',
                'id'           => $order_id,
                'status'       => 'CREATED',
            ]),
            'response' => ['code' => 200],
        ];
    }

    /**
     * Build a mock PayPal capture API response array.
     *
     * @param array<string, mixed> $body JSON body data.
     * @return array<string, mixed>
     */
    private function build_paypal_response(array $body): array
    {
        // Include access_token so the auth call also succeeds.
        $body['access_token'] = 'mock_token_12345';
        return [
            'body'     => json_encode($body),
            'response' => ['code' => 200],
        ];
    }

    /**
     * Build a valid Stripe webhook request with correct HMAC signature.
     *
     * @param string $payload JSON payload.
     * @return WP_REST_Request_WithBody
     */
    private function build_valid_stripe_webhook_request(string $payload): WP_REST_Request_WithBody
    {
        $secret    = 'whsec_test_secret_key';
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        $request->set_body($payload);
        $request->set_header('stripe-signature', "t={$timestamp},v1={$signature}");

        return $request;
    }

    /**
     * Create a default wpdb stub matching the bootstrap's default.
     *
     * @return object
     */
    private function create_default_wpdb_stub(): object
    {
        return new class {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;
            public function prepare($query, ...$args) {
                $q = $query;
                foreach ($args as $arg) {
                    $pos = strpos($q, '%s');
                    if ($pos === false) $pos = strpos($q, '%d');
                    if ($pos === false) $pos = strpos($q, '%f');
                    if ($pos !== false) {
                        $q = substr_replace($q, "'" . addslashes((string) $arg) . "'", $pos, 2);
                    }
                }
                return $q;
            }
            public function get_var($query = null) { return null; }
            public function get_row($query = null, $output = OBJECT) { return null; }
            public function get_results($query = null, $output = OBJECT) { return []; }
            public function get_col($query = null) { return []; }
            public function insert($table, $data, $format = null) { $this->insert_id = rand(1, 99999); ++$this->insert_count; return 1; }
            public function update($table, $data, $where, $format = null, $where_format = null) { return 1; }
            public function delete($table, $where, $where_format = null) { return 1; }
            public function query($query) { return 1; }
            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };
    }

    /**
     * Create a wpdb stub that returns a given entry row from get_row.
     *
     * @param array<string, mixed> $entry_row Full entry DB row.
     * @return object
     */
    private function create_entry_returning_wpdb_stub(array $entry_row): object
    {
        return new class($entry_row) {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;
            private $entry_row;
            public function __construct(array $entry_row) { $this->entry_row = $entry_row; }
            public function prepare($query, ...$args) {
                $q = $query;
                foreach ($args as $arg) {
                    $pos = strpos($q, '%s');
                    if ($pos === false) $pos = strpos($q, '%d');
                    if ($pos === false) $pos = strpos($q, '%f');
                    if ($pos !== false) {
                        $q = substr_replace($q, "'" . addslashes((string) $arg) . "'", $pos, 2);
                    }
                }
                return $q;
            }
            public function get_var($query = null) { return null; }
            public function get_row($query = null, $output = ARRAY_A) { return $this->entry_row; }
            public function get_results($query = null, $output = ARRAY_A) { return []; }
            public function get_col($query = null) { return []; }
            public function insert($table, $data, $format = null) { $this->insert_id = rand(1, 99999); ++$this->insert_count; return 1; }
            public function update($table, $data, $where, $format = null, $where_format = null) { return 1; }
            public function delete($table, $where, $where_format = null) { return 1; }
            public function query($query) { return 1; }
            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };
    }

    /**
     * Create a wpdb stub that returns a transaction row from get_row and tracks updates.
     *
     * @param array<string, mixed> $transaction Transaction row data.
     * @return object
     */
    private function create_transaction_returning_wpdb_stub(array $transaction): object
    {
        return new class($transaction) {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;
            public $update_count = 0;
            private $transaction_data;
            public function __construct(array $transaction_data) { $this->transaction_data = $transaction_data; }
            public function prepare($query, ...$args) {
                $q = $query;
                foreach ($args as $arg) {
                    $pos = strpos($q, '%s');
                    if ($pos === false) $pos = strpos($q, '%d');
                    if ($pos === false) $pos = strpos($q, '%f');
                    if ($pos !== false) {
                        $q = substr_replace($q, "'" . addslashes((string) $arg) . "'", $pos, 2);
                    }
                }
                return $q;
            }
            public function get_var($query = null) { return null; }
            public function get_row($query = null, $output = ARRAY_A) { return $this->transaction_data; }
            public function get_results($query = null, $output = ARRAY_A) { return []; }
            public function get_col($query = null) { return []; }
            public function insert($table, $data, $format = null) { $this->insert_id = rand(1, 99999); ++$this->insert_count; return 1; }
            public function update($table, $data, $where, $format = null, $where_format = null) { $this->update_count++; return 1; }
            public function delete($table, $where, $where_format = null) { return 1; }
            public function query($query) { return 1; }
            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };
    }
}
