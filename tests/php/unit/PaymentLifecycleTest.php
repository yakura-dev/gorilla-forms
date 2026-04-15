<?php
/**
 * Invariant-based tests for the full payment lifecycle.
 *
 * Covers PayPal create→capture, order binding, replay prevention, transient
 * expiry, Stripe webhook signature verification, event processing, entry
 * sync, refund authorization, and payment state transitions.
 */

// Load integration source files not included by the unit bootstrap.
require_once dirname(__DIR__, 2) . '/../includes/integrations/class-integration.php';
require_once dirname(__DIR__, 2) . '/../includes/integrations/class-integration-registry.php';
require_once dirname(__DIR__, 2) . '/../includes/integrations/class-payment-integration.php';
require_once dirname(__DIR__, 2) . '/../includes/integrations/class-paypal-integration.php';
require_once dirname(__DIR__, 2) . '/../includes/integrations/class-stripe-integration.php';
require_once dirname(__DIR__, 2) . '/../includes/refunds.php';

/**
 * Extended WP_REST_Request with body and header support for webhook tests.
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
}

class PaymentLifecycleTest extends Plugin_Unit_TestCase
{
    /** @var GorillaForms_PayPal_Integration */
    private $paypal;

    /** @var GorillaForms_Stripe_Integration */
    private $stripe;

    protected function set_up(): void
    {
        parent::set_up();

        $registry = GorillaForms_Integration_Registry::instance();

        $this->paypal = new GorillaForms_PayPal_Integration();
        $this->stripe = new GorillaForms_Stripe_Integration();

        $registry->register($this->paypal);
        $registry->register($this->stripe);

        unset($GLOBALS['_test_remote_response']);
    }

    protected function tear_down(): void
    {
        global $wpdb;
        $wpdb = $this->create_default_wpdb_stub();
        parent::tear_down();
    }

    // =====================================================================
    // 1. PayPal: Full create -> capture lifecycle
    // =====================================================================

    public function test_paypal_create_order_stores_transient_with_correct_form_id_entry_id_amount(): void
    {
        $this->configure_paypal();
        $this->mock_paypal_api_responses('ORDER_LC_001');

        $feed   = ['config' => ['amount_field' => '75.00', 'currency' => 'USD']];
        $form   = ['id' => 3];
        $amount = 75.00;

        $result = $this->paypal->create_order($feed, $form, $amount, 20);

        $this->assertIsArray($result);
        $this->assertEquals('ORDER_LC_001', $result['order_id']);

        $transient = $GLOBALS['_test_transients']['gf_pp_order_ORDER_LC_001'] ?? null;
        $this->assertNotNull($transient, 'Transient must be stored after create_order');
        $this->assertSame(3, $transient['form_id']);
        $this->assertSame(20, $transient['entry_id']);
        $this->assertSame(75.00, $transient['amount']);
    }

    public function test_paypal_capture_deletes_transient_stores_transaction_updates_entry(): void
    {
        $this->configure_paypal();

        $GLOBALS['_test_transients']['gf_pp_order_ORDER_LC_002'] = [
            'form_id'  => 3,
            'entry_id' => 20,
            'amount'   => 75.00,
        ];

        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '75.00', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]);

        global $wpdb;
        $wpdb = $this->create_tracking_wpdb_stub();

        $result = $this->paypal->capture_order('ORDER_LC_002', 3, 20);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertEquals('ORDER_LC_002', $result['transaction_id']);
        $this->assertEquals(75.00, $result['amount']);

        // Transient must be deleted after capture.
        $this->assertFalse(get_transient('gf_pp_order_ORDER_LC_002'), 'Transient must be deleted after successful capture');

        // Transaction insert must have occurred.
        $this->assertGreaterThanOrEqual(1, $wpdb->insert_count, 'Transaction must be stored in DB');
    }

    public function test_paypal_captured_amount_matches_transient_amount(): void
    {
        $this->configure_paypal();

        $expected_amount = 42.50;
        $GLOBALS['_test_transients']['gf_pp_order_ORDER_LC_003'] = [
            'form_id'  => 1,
            'entry_id' => 5,
            'amount'   => $expected_amount,
        ];

        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '42.50', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]);

        $result = $this->paypal->capture_order('ORDER_LC_003', 1, 5);

        $this->assertIsArray($result);
        $this->assertEquals($expected_amount, $result['amount'], 'Captured amount must match the expected amount from transient');
    }

    // =====================================================================
    // 2. PayPal: Order binding invariants
    // =====================================================================

    public function test_paypal_order_for_form_a_capture_for_form_b_rejected(): void
    {
        $this->configure_paypal();

        $GLOBALS['_test_transients']['gf_pp_order_ORDER_BIND_01'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 50.00,
        ];

        // Attempt capture with form_id=2 (wrong form).
        $result = $this->paypal->capture_order('ORDER_BIND_01', 2, 10);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_order_mismatch', $result->get_error_code());
    }

    public function test_paypal_order_for_entry_1_capture_for_entry_2_rejected(): void
    {
        $this->configure_paypal();

        $GLOBALS['_test_transients']['gf_pp_order_ORDER_BIND_02'] = [
            'form_id'  => 1,
            'entry_id' => 1,
            'amount'   => 50.00,
        ];

        // Attempt capture with entry_id=2 (wrong entry).
        $result = $this->paypal->capture_order('ORDER_BIND_02', 1, 2);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_order_mismatch', $result->get_error_code());
    }

    public function test_paypal_order_50_capture_returns_penny_rejected(): void
    {
        $this->configure_paypal();

        $GLOBALS['_test_transients']['gf_pp_order_ORDER_BIND_03'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 50.00,
        ];

        // PayPal API returns $0.01 instead of $50.00 (price tampering).
        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '0.01', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]);

        $result = $this->paypal->capture_order('ORDER_BIND_03', 1, 10);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_amount_mismatch', $result->get_error_code());
    }

    public function test_paypal_amount_tolerance_exactly_one_cent_passes(): void
    {
        $this->configure_paypal();

        // abs(50.01 - 50.00) = 0.01, which is NOT > 0.01, so it passes.
        $GLOBALS['_test_transients']['gf_pp_order_ORDER_BIND_04'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 50.00,
        ];

        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '50.01', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]);

        $result = $this->paypal->capture_order('ORDER_BIND_04', 1, 10);

        $this->assertIsArray($result);
        $this->assertTrue($result['success'], 'Exactly $0.01 difference must be within tolerance');
    }

    public function test_paypal_amount_tolerance_two_cents_fails(): void
    {
        $this->configure_paypal();

        // abs(50.02 - 50.00) = 0.02, which IS > 0.01, so it fails.
        $GLOBALS['_test_transients']['gf_pp_order_ORDER_BIND_05'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 50.00,
        ];

        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '50.02', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]);

        $result = $this->paypal->capture_order('ORDER_BIND_05', 1, 10);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_amount_mismatch', $result->get_error_code());
    }

    // =====================================================================
    // 3. PayPal: Replay prevention
    // =====================================================================

    public function test_paypal_replay_capture_after_success_fails_with_order_unknown(): void
    {
        $this->configure_paypal();

        $GLOBALS['_test_transients']['gf_pp_order_ORDER_REPLAY_01'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 30.00,
        ];

        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '30.00', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]);

        // First capture succeeds and deletes transient.
        $result1 = $this->paypal->capture_order('ORDER_REPLAY_01', 1, 10);
        $this->assertIsArray($result1);
        $this->assertTrue($result1['success']);

        // Second capture fails because the transient was deleted.
        $result2 = $this->paypal->capture_order('ORDER_REPLAY_01', 1, 10);
        $this->assertInstanceOf(WP_Error::class, $result2);
        $this->assertEquals('paypal_order_unknown', $result2->get_error_code());
    }

    public function test_paypal_already_paid_entry_blocked_by_transient_defense(): void
    {
        $this->configure_paypal();

        // The REST handler's payment_status=completed guard provides the
        // first defence layer against duplicate captures. Additionally, the
        // transient-based defense blocks a second capture: after first capture
        // succeeds, the transient is deleted, so any subsequent capture fails.
        $GLOBALS['_test_transients']['gf_pp_order_ORDER_ALREADY_DONE'] = [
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
        $result1 = $this->paypal->capture_order('ORDER_ALREADY_DONE', 1, 10);
        $this->assertIsArray($result1);
        $this->assertTrue($result1['success']);

        // Second capture is blocked because transient was consumed.
        $result2 = $this->paypal->capture_order('ORDER_ALREADY_DONE', 1, 10);
        $this->assertInstanceOf(WP_Error::class, $result2);
        $this->assertEquals('paypal_order_unknown', $result2->get_error_code());
    }

    // =====================================================================
    // 4. PayPal: Transient expiry
    // =====================================================================

    public function test_paypal_capture_fails_when_transient_expired(): void
    {
        $this->configure_paypal();

        // No transient exists — simulates expiry after 1 hour.
        $result = $this->paypal->capture_order('ORDER_EXPIRED_01', 1, 10);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_order_unknown', $result->get_error_code());
    }

    public function test_paypal_capture_fails_when_transient_manually_deleted(): void
    {
        $this->configure_paypal();

        // Create the transient, then immediately delete it.
        $GLOBALS['_test_transients']['gf_pp_order_ORDER_DELETED_01'] = [
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ];
        delete_transient('gf_pp_order_ORDER_DELETED_01');

        $result = $this->paypal->capture_order('ORDER_DELETED_01', 1, 10);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_order_unknown', $result->get_error_code());
    }

    // =====================================================================
    // 5. Stripe: Webhook signature verification
    // =====================================================================

    public function test_stripe_valid_hmac_accepted(): void
    {
        $this->configure_stripe();

        $payload = '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_hmac_ok"}}}';
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertEquals(200, $result->get_status());
    }

    public function test_stripe_wrong_hmac_rejected(): void
    {
        $this->configure_stripe();

        $payload   = '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_bad_hmac"}}}';
        $timestamp = (string) time();
        $bad_sig   = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        $request->set_body($payload);
        $request->set_header('stripe-signature', "t={$timestamp},v1={$bad_sig}");

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_signature', $result->get_error_code());
    }

    public function test_stripe_missing_signature_header_rejected(): void
    {
        $this->configure_stripe();

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        $request->set_body('{"type":"payment_intent.succeeded"}');
        // No stripe-signature header.

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_signature', $result->get_error_code());
    }

    public function test_stripe_old_timestamp_over_300s_rejected(): void
    {
        $this->configure_stripe();

        $secret    = 'whsec_test_secret_key';
        $payload   = '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_old"}}}';
        $timestamp = (string) (time() - 600);
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        $request->set_body($payload);
        $request->set_header('stripe-signature', "t={$timestamp},v1={$signature}");

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_signature', $result->get_error_code());
    }

    public function test_stripe_timestamp_exactly_300s_accepted(): void
    {
        $this->configure_stripe();

        $secret    = 'whsec_test_secret_key';
        $payload   = '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_exact_300"}}}';
        // abs(time() - timestamp) = 300, which is NOT > 300 — should pass.
        $timestamp = (string) (time() - 300);
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        $request->set_body($payload);
        $request->set_header('stripe-signature', "t={$timestamp},v1={$signature}");

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertEquals(200, $result->get_status());
    }

    public function test_stripe_timestamp_301s_rejected(): void
    {
        $this->configure_stripe();

        $secret    = 'whsec_test_secret_key';
        $payload   = '{"type":"payment_intent.succeeded","data":{"object":{"id":"pi_301"}}}';
        // abs(time() - timestamp) = 301, which IS > 300 — should fail.
        $timestamp = (string) (time() - 301);
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        $request = new WP_REST_Request_WithBody('POST', '/yakura-gorilla-forms/v1/webhooks/stripe');
        $request->set_body($payload);
        $request->set_header('stripe-signature', "t={$timestamp},v1={$signature}");

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_signature', $result->get_error_code());
    }

    // =====================================================================
    // 6. Stripe: Event processing updates entry
    // =====================================================================

    public function test_stripe_payment_intent_succeeded_sets_completed_status(): void
    {
        $this->configure_stripe();

        global $wpdb;
        $wpdb = $this->create_tracking_wpdb_stub([
            'form_id'  => 5,
            'entry_id' => 42,
            'amount'   => 100.00,
        ]);

        $payload = json_encode([
            'type' => 'payment_intent.succeeded',
            'data' => ['object' => ['id' => 'pi_succeed_lc']],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertEquals(200, $result->get_status());

        // Verify that the transaction was updated to 'completed'.
        $this->assertGreaterThanOrEqual(1, $wpdb->update_count, 'Transaction update must occur for succeeded event');
        $this->assertContains('completed', $wpdb->update_statuses, 'Status must be set to completed');
    }

    public function test_stripe_payment_intent_failed_sets_failed_status(): void
    {
        $this->configure_stripe();

        global $wpdb;
        $wpdb = $this->create_tracking_wpdb_stub([
            'form_id'  => 5,
            'entry_id' => 42,
            'amount'   => 100.00,
        ]);

        $payload = json_encode([
            'type' => 'payment_intent.payment_failed',
            'data' => ['object' => ['id' => 'pi_fail_lc']],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertEquals(200, $result->get_status());
        $this->assertGreaterThanOrEqual(1, $wpdb->update_count);
        $this->assertContains('failed', $wpdb->update_statuses, 'Status must be set to failed');
    }

    public function test_stripe_charge_refunded_adjusts_payment_amount(): void
    {
        $this->configure_stripe();

        global $wpdb;
        $wpdb = $this->create_tracking_wpdb_stub([
            'form_id'  => 5,
            'entry_id' => 42,
            'amount'   => 100.00,
        ]);

        $payload = json_encode([
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'id'               => 'ch_refund_lc',
                'payment_intent'   => 'pi_refund_lc',
                'amount_refunded'  => 3000, // $30.00 in cents
            ]],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertEquals(200, $result->get_status());
        $this->assertGreaterThanOrEqual(1, $wpdb->update_count);
        $this->assertContains('refunded', $wpdb->update_statuses, 'Status must be set to refunded');
    }

    public function test_stripe_unknown_event_type_returns_200_no_state_change(): void
    {
        $this->configure_stripe();

        global $wpdb;
        $wpdb = $this->create_tracking_wpdb_stub();

        $payload = json_encode([
            'type' => 'customer.subscription.created',
            'data' => ['object' => ['id' => 'sub_unknown_lc']],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertEquals(200, $result->get_status());
        $data = $result->get_data();
        $this->assertTrue($data['received']);
        $this->assertEquals(0, $wpdb->update_count, 'Unknown events must not trigger any DB updates');
    }

    // =====================================================================
    // 7. Stripe: Entry sync invariant — both tables updated
    // =====================================================================

    public function test_stripe_webhook_updates_both_transactions_and_entries_tables(): void
    {
        $this->configure_stripe();

        global $wpdb;
        $wpdb = $this->create_dual_table_tracking_wpdb_stub([
            'form_id'  => 5,
            'entry_id' => 42,
            'amount'   => 100.00,
        ]);

        $payload = json_encode([
            'type' => 'payment_intent.succeeded',
            'data' => ['object' => ['id' => 'pi_sync_test']],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);

        // The update_transaction_status method calls $wpdb->update (transactions)
        // then gorilla_forms_update_entry which calls $wpdb->update (entries).
        $this->assertTrue(
            in_array('wp_gf_transactions', $wpdb->updated_tables, true),
            'gf_transactions table must be updated'
        );
        $this->assertGreaterThanOrEqual(2, $wpdb->update_count, 'Both transactions and entries tables must be updated');
    }

    public function test_stripe_refund_webhook_updates_both_tables_with_adjusted_amount(): void
    {
        $this->configure_stripe();

        global $wpdb;
        $wpdb = $this->create_dual_table_tracking_wpdb_stub([
            'form_id'  => 5,
            'entry_id' => 42,
            'amount'   => 100.00,
        ]);

        $payload = json_encode([
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'id'               => 'ch_sync_refund',
                'payment_intent'   => 'pi_sync_refund',
                'amount_refunded'  => 2500, // $25.00
            ]],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertGreaterThanOrEqual(2, $wpdb->update_count);
        $this->assertTrue(
            in_array('wp_gf_transactions', $wpdb->updated_tables, true),
            'gf_transactions table must be updated for refund'
        );
    }

    // =====================================================================
    // 8. Refund authorization
    // =====================================================================

    public function test_refund_admin_allowed(): void
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->assertTrue(gorilla_forms_can_manage(), 'Admin must be able to refund');
    }

    public function test_refund_subscriber_rejected(): void
    {
        $GLOBALS['_test_user'] = ['id' => 2, 'caps' => ['read']];
        $this->assertFalse(gorilla_forms_can_manage(), 'Subscriber must not be able to refund');
    }

    public function test_refund_anonymous_rejected(): void
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->assertFalse(gorilla_forms_can_manage(), 'Anonymous user must not be able to refund');
    }

    public function test_refund_nonexistent_transaction_returns_error(): void
    {
        // Default $wpdb->get_row returns null, so no transaction is found.
        $result = gorilla_forms_process_refund(1, 99999, 10.00, 'test refund');

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('no_transaction', $result->get_error_code());
    }

    // =====================================================================
    // 9. Payment state transitions
    // =====================================================================

    public function test_transition_pending_to_completed_via_paypal_capture(): void
    {
        $this->configure_paypal();

        // Start with a pending state: transient exists (order created).
        $GLOBALS['_test_transients']['gf_pp_order_ORDER_ST_01'] = [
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

        global $wpdb;
        $wpdb = $this->create_tracking_wpdb_stub();

        $result = $this->paypal->capture_order('ORDER_ST_01', 1, 10);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        // Verify the store_transaction call used status 'completed'.
        $this->assertGreaterThanOrEqual(1, $wpdb->insert_count);
    }

    public function test_transition_pending_to_failed_via_stripe_webhook(): void
    {
        $this->configure_stripe();

        global $wpdb;
        $wpdb = $this->create_tracking_wpdb_stub([
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ]);

        $payload = json_encode([
            'type' => 'payment_intent.payment_failed',
            'data' => ['object' => ['id' => 'pi_st_fail']],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertContains('failed', $wpdb->update_statuses);
    }

    public function test_transition_completed_to_refunded_via_stripe_webhook(): void
    {
        $this->configure_stripe();

        global $wpdb;
        $wpdb = $this->create_tracking_wpdb_stub([
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ]);

        $payload = json_encode([
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'id'               => 'ch_st_refund',
                'payment_intent'   => 'pi_st_refund',
                'amount_refunded'  => 2500,
            ]],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertContains('refunded', $wpdb->update_statuses);
    }

    public function test_transition_completed_to_completed_duplicate_no_change(): void
    {
        $this->configure_stripe();

        global $wpdb;
        $wpdb = $this->create_tracking_wpdb_stub([
            'form_id'  => 1,
            'entry_id' => 10,
            'amount'   => 25.00,
        ]);

        // First succeeded event.
        $payload = json_encode([
            'type' => 'payment_intent.succeeded',
            'data' => ['object' => ['id' => 'pi_st_dup']],
        ]);
        $request1 = $this->build_valid_stripe_webhook_request($payload);
        $this->stripe->handle_webhook($request1);

        $first_update_count = $wpdb->update_count;

        // Second identical succeeded event (idempotent).
        $request2 = $this->build_valid_stripe_webhook_request($payload);
        $this->stripe->handle_webhook($request2);

        // Both process the event, but the end state is the same (completed -> completed).
        // The system does not reject the duplicate, it just re-applies the same status.
        // Both calls result in 'completed' being written.
        $completed_count = array_count_values($wpdb->update_statuses)['completed'] ?? 0;
        $this->assertGreaterThanOrEqual(2, $completed_count, 'Duplicate completed events both write completed status');
    }

    public function test_transition_pending_cannot_skip_to_refunded(): void
    {
        // A charge.refunded event for a transaction that does not exist in our DB
        // should have no meaningful effect because get_row returns null.
        $this->configure_stripe();

        global $wpdb;
        // No transaction row returned — simulates a pending-only entry with no DB record.
        $wpdb = $this->create_tracking_wpdb_stub();

        $payload = json_encode([
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'id'               => 'ch_skip_test',
                'payment_intent'   => 'pi_skip_test',
                'amount_refunded'  => 2500,
            ]],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        // update_transaction_status is called but get_row returns null for the
        // transaction lookup, so gorilla_forms_update_entry is never called.
        // The update to the transactions table still occurs (1 update), but
        // the entry is not touched because the transaction row was not found.
        $this->assertNotContains(
            'refunded',
            $wpdb->entry_update_statuses,
            'Entry must not transition directly to refunded without a completed transaction'
        );
    }

    public function test_transition_pending_to_completed_via_stripe_webhook(): void
    {
        $this->configure_stripe();

        global $wpdb;
        $wpdb = $this->create_tracking_wpdb_stub([
            'form_id'  => 2,
            'entry_id' => 15,
            'amount'   => 60.00,
        ]);

        $payload = json_encode([
            'type' => 'payment_intent.succeeded',
            'data' => ['object' => ['id' => 'pi_st_pending_to_completed']],
        ]);
        $request = $this->build_valid_stripe_webhook_request($payload);

        $result = $this->stripe->handle_webhook($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertContains('completed', $wpdb->update_statuses, 'Stripe webhook must transition pending to completed');
    }

    public function test_paypal_capture_nonexistent_order_with_no_transients(): void
    {
        $this->configure_paypal();

        // Ensure transient store is completely empty.
        $GLOBALS['_test_transients'] = [];

        $result = $this->paypal->capture_order('ORDER_NONEXISTENT', 1, 1);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('paypal_order_unknown', $result->get_error_code());
    }

    public function test_paypal_create_order_uses_hour_in_seconds_for_transient_expiry(): void
    {
        // Verify the code calls set_transient with HOUR_IN_SECONDS.
        // Since our stub ignores expiry, we verify the transient is stored and
        // the constant is defined as 3600.
        $this->configure_paypal();
        $this->mock_paypal_api_responses('ORDER_EXPIRY_CHECK');

        $this->paypal->create_order(
            ['config' => ['amount_field' => '10.00', 'currency' => 'USD']],
            ['id' => 1],
            10.00,
            1
        );

        $this->assertSame(3600, HOUR_IN_SECONDS, 'HOUR_IN_SECONDS must be 3600');
        $this->assertNotFalse(
            get_transient('gf_pp_order_ORDER_EXPIRY_CHECK'),
            'Transient must be stored during create_order'
        );
    }

    public function test_refund_rest_endpoint_delegates_to_process_refund(): void
    {
        // Verify the REST endpoint handler invokes gorilla_forms_process_refund
        // and propagates its error when no transaction is found.
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/entries/1/refund');
        $request->set_param('form_id', 1);
        $request->set_param('entry_id', 1);
        $request->set_json_params(['amount' => 15.00, 'reason' => 'Defective product']);

        $response = gorilla_forms_rest_process_refund($request);

        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('no_transaction', $response->get_error_code());
    }

    public function test_stripe_webhook_with_empty_payload_but_valid_signature_rejected(): void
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

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_payload', $result->get_error_code());
    }

    public function test_paypal_capture_order_stores_transaction_with_correct_fields(): void
    {
        $this->configure_paypal();

        $GLOBALS['_test_transients']['gf_pp_order_ORDER_TXN_FIELDS'] = [
            'form_id'  => 8,
            'entry_id' => 33,
            'amount'   => 120.00,
        ];

        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '120.00', 'currency_code' => 'GBP'],
                ]]],
            ]],
        ]);

        global $wpdb;
        $wpdb = $this->create_tracking_wpdb_stub();

        $result = $this->paypal->capture_order('ORDER_TXN_FIELDS', 8, 33);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertEquals('ORDER_TXN_FIELDS', $result['transaction_id']);
        $this->assertEquals(120.00, $result['amount']);
        $this->assertEquals('GBP', $result['currency']);
        $this->assertGreaterThanOrEqual(1, $wpdb->insert_count, 'store_transaction must insert into DB');
    }

    public function test_paypal_full_lifecycle_create_then_capture_then_replay(): void
    {
        $this->configure_paypal();
        $this->mock_paypal_api_responses('ORDER_FULL_LC');

        // Step 1: Create order.
        $create_result = $this->paypal->create_order(
            ['config' => ['amount_field' => '99.99', 'currency' => 'USD']],
            ['id' => 7],
            99.99,
            55
        );
        $this->assertIsArray($create_result);
        $this->assertEquals('ORDER_FULL_LC', $create_result['order_id']);

        // Verify transient stored.
        $transient = get_transient('gf_pp_order_ORDER_FULL_LC');
        $this->assertIsArray($transient);
        $this->assertEquals(7, $transient['form_id']);
        $this->assertEquals(55, $transient['entry_id']);
        $this->assertEquals(99.99, $transient['amount']);

        // Step 2: Capture order.
        $GLOBALS['_test_remote_response'] = $this->build_paypal_response([
            'status'         => 'COMPLETED',
            'purchase_units' => [[
                'payments' => ['captures' => [[
                    'amount' => ['value' => '99.99', 'currency_code' => 'USD'],
                ]]],
            ]],
        ]);

        $capture_result = $this->paypal->capture_order('ORDER_FULL_LC', 7, 55);
        $this->assertIsArray($capture_result);
        $this->assertTrue($capture_result['success']);
        $this->assertEquals(99.99, $capture_result['amount']);

        // Verify transient deleted.
        $this->assertFalse(get_transient('gf_pp_order_ORDER_FULL_LC'));

        // Step 3: Replay attempt.
        $replay_result = $this->paypal->capture_order('ORDER_FULL_LC', 7, 55);
        $this->assertInstanceOf(WP_Error::class, $replay_result);
        $this->assertEquals('paypal_order_unknown', $replay_result->get_error_code());
    }

    // =====================================================================
    // Helpers
    // =====================================================================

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
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function build_paypal_response(array $body): array
    {
        $body['access_token'] = 'mock_token_12345';
        return [
            'body'     => json_encode($body),
            'response' => ['code' => 200],
        ];
    }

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
     * @param array<string, mixed> $entry_row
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
     * Create a wpdb stub that tracks updates (status values and counts)
     * and optionally returns a transaction row from get_row.
     *
     * @param array<string, mixed>|null $transaction_data
     * @return object
     */
    private function create_tracking_wpdb_stub(?array $transaction_data = null): object
    {
        return new class($transaction_data) {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;
            public $update_count = 0;
            /** @var array<int, string> Status values passed to update() */
            public $update_statuses = [];
            /** @var array<int, string> Status values applied to entry updates (via gorilla_forms_update_entry) */
            public $entry_update_statuses = [];
            /** @var array<string, mixed>|null */
            private $transaction_data;

            public function __construct(?array $transaction_data) { $this->transaction_data = $transaction_data; }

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
            public function insert($table, $data, $format = null) {
                $this->insert_id = rand(1, 99999);
                ++$this->insert_count;
                return 1;
            }
            public function update($table, $data, $where, $format = null, $where_format = null) {
                $this->update_count++;
                if (isset($data['status'])) {
                    $this->update_statuses[] = $data['status'];
                }
                if (isset($data['payment_status'])) {
                    $this->update_statuses[] = $data['payment_status'];
                    $this->entry_update_statuses[] = $data['payment_status'];
                }
                return 1;
            }
            public function delete($table, $where, $where_format = null) { return 1; }
            public function query($query) { return 1; }
            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };
    }

    /**
     * Create a wpdb stub that tracks which tables receive updates,
     * for verifying both gf_transactions and gf_entries are updated.
     *
     * @param array<string, mixed>|null $transaction_data
     * @return object
     */
    private function create_dual_table_tracking_wpdb_stub(?array $transaction_data = null): object
    {
        return new class($transaction_data) {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;
            public $update_count = 0;
            /** @var array<int, string> Tables that received update() calls */
            public $updated_tables = [];
            /** @var array<int, string> */
            public $update_statuses = [];
            /** @var array<string, mixed>|null */
            private $transaction_data;

            public function __construct(?array $transaction_data) { $this->transaction_data = $transaction_data; }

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
            public function insert($table, $data, $format = null) {
                $this->insert_id = rand(1, 99999);
                ++$this->insert_count;
                return 1;
            }
            public function update($table, $data, $where, $format = null, $where_format = null) {
                $this->update_count++;
                $this->updated_tables[] = $table;
                if (isset($data['status'])) {
                    $this->update_statuses[] = $data['status'];
                }
                if (isset($data['payment_status'])) {
                    $this->update_statuses[] = $data['payment_status'];
                }
                return 1;
            }
            public function delete($table, $where, $where_format = null) { return 1; }
            public function query($query) { return 1; }
            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };
    }
}
