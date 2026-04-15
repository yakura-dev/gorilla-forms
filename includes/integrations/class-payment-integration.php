<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Abstract base for payment integrations (Stripe, PayPal, etc.)
 * Extends the standard integration with payment-specific methods.
 */
abstract class GorillaForms_Payment_Integration extends GorillaForms_Integration {
    public $type = 'payment';

    /**
     * Process a payment.
     *
     * @param array<string, mixed> $entry        Entry data.
     * @param array<string, mixed> $feed         Feed config.
     * @param array<string, mixed> $form         Form data.
     * @param array<string, mixed> $payment_data Payment data.
     * @return array<string, mixed>|WP_Error Transaction data or error.
     */
    abstract public function process_payment(array $entry, array $feed, array $form, array $payment_data);

    /**
     * Process a refund.
     *
     * @param string $transaction_id Original transaction ID.
     * @param float  $amount         Refund amount.
     * @param string $reason         Refund reason.
     * @return array<string, mixed>|WP_Error Refund data or error.
     */
    abstract public function process_refund(string $transaction_id, float $amount = 0, string $reason = '');

    /**
     * Handle an incoming webhook from the payment provider.
     *
     * @param WP_REST_Request $request The webhook request.
     * @return WP_REST_Response|WP_Error
     */
    public function handle_webhook($request) {
        return new WP_REST_Response(['received' => true], 200);
    }

    /**
     * Get a transaction by ID.
     *
     * @param string $transaction_id
     * @return array<string, mixed>|null
     */
    public function get_transaction(string $transaction_id) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_transactions WHERE transaction_id = %s", $transaction_id),
            ARRAY_A
        );
    }

    /**
     * Store a transaction record.
     *
     * @param array<string, mixed> $data Transaction data.
     * @return int|false Insert ID or false.
     */
    protected function store_transaction(array $data) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->insert(gorilla_forms_table('transactions'), [
            'form_id'         => (int) ($data['form_id'] ?? 0),
            'entry_id'        => (int) ($data['entry_id'] ?? 0),
            'integration'     => $this->id,
            'transaction_id'  => sanitize_text_field($data['transaction_id'] ?? ''),
            'type'            => sanitize_key($data['type'] ?? 'payment'),
            'status'          => sanitize_key($data['status'] ?? 'pending'),
            'amount'          => (float) ($data['amount'] ?? 0),
            'currency'        => strtoupper(sanitize_text_field($data['currency'] ?? 'USD')),
            'customer_id'     => sanitize_text_field($data['customer_id'] ?? ''),
            'subscription_id' => sanitize_text_field($data['subscription_id'] ?? ''),
            'metadata'        => wp_json_encode($data['metadata'] ?? []),
            'created_at'      => current_time('mysql', true),
        ], ['%d', '%d', '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%s', '%s']);

        return $result ? (int) $wpdb->insert_id : false;
    }

    /**
     * The process() method for payment integrations delegates to process_payment().
     *
     * @param array<string, mixed> $entry Entry data.
     * @param array<string, mixed> $feed  Feed config.
     * @param array<string, mixed> $form  Form data.
     * @return array<string, mixed>|WP_Error
     */
    public function process(array $entry, array $feed, array $form) {
        $config       = $feed['config'] ?? [];
        $context      = $feed['context']['payment_data'] ?? [];
        $payment_data = [
            'amount'   => (float) ($config['amount'] ?? 0),
            'currency' => $config['currency'] ?? 'USD',
            'token'    => is_array($context) ? sanitize_text_field((string) ($context['token'] ?? '')) : '',
        ];
        return $this->process_payment($entry, $feed, $form, $payment_data);
    }
}
