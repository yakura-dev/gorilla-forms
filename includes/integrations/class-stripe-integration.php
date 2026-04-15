<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_Stripe_Integration extends GorillaForms_Payment_Integration {
    public $id          = 'stripe';
    public $name        = 'Stripe';
    public $icon        = 'CreditCard';
    public $description = 'Accept payments via Stripe (cards, Apple Pay, Google Pay).';

    /** @return array<int, array<string, mixed>> */
    public function settings_fields(): array {
        return [
            ['name' => 'publishable_key', 'label' => 'Publishable Key', 'type' => 'text'],
            ['name' => 'secret_key', 'label' => 'Secret Key', 'type' => 'password'],
            ['name' => 'webhook_secret', 'label' => 'Webhook Signing Secret', 'type' => 'password'],
            ['name' => 'mode', 'label' => 'Mode', 'type' => 'select', 'options' => ['test', 'live'], 'default' => 'test'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function feed_fields(): array {
        return [
            ['name' => 'payment_type', 'label' => 'Payment Type', 'type' => 'select', 'options' => ['one_time', 'subscription'], 'default' => 'one_time'],
            ['name' => 'amount_field', 'label' => 'Amount Field', 'type' => 'text', 'description' => 'Field ID containing the payment amount, or a fixed amount.'],
            ['name' => 'currency', 'label' => 'Currency', 'type' => 'text', 'default' => 'USD'],
            ['name' => 'description', 'label' => 'Payment Description', 'type' => 'text'],
            ['name' => 'receipt_email_field', 'label' => 'Receipt Email Field', 'type' => 'text', 'description' => 'Field ID containing the customer email.'],
        ];
    }

    public function is_configured(): bool {
        return !empty($this->get_setting('secret_key')) && !empty($this->get_setting('publishable_key'));
    }

    /**
     * @param array<string, mixed> $entry        Entry data.
     * @param array<string, mixed> $feed         Feed config.
     * @param array<string, mixed> $form         Form data.
     * @param array<string, mixed> $payment_data Payment data.
     * @return array<string, mixed>|WP_Error
     */
    public function process_payment(array $entry, array $feed, array $form, array $payment_data) {
        $secret_key = $this->get_setting('secret_key');
        if (empty($secret_key)) {
            return new WP_Error('stripe_not_configured', 'Stripe is not configured.');
        }

        $config = $feed['config'] ?? [];
        $token  = $payment_data['token'] ?? '';
        if (empty($token)) {
            return new WP_Error('missing_token', 'Payment token is required.');
        }

        // Determine amount
        $amount_field = $config['amount_field'] ?? '';
        $amount       = 0;
        if (is_numeric($amount_field)) {
            $amount = (float) $amount_field;
        } elseif (isset($entry['fields'][$amount_field])) {
            $amount = (float) $entry['fields'][$amount_field];
        } elseif ($payment_data['amount'] ?? 0) {
            $amount = (float) $payment_data['amount'];
        }

        $currency     = strtolower($config['currency'] ?? 'usd');
        $amount_cents = (int) round($amount * 100); // Stripe uses cents

        if ($amount_cents <= 0) {
            return new WP_Error('invalid_amount', 'Payment amount must be greater than zero.');
        }

        // Create PaymentIntent via Stripe API
        $response = wp_remote_post('https://api.stripe.com/v1/payment_intents', [
            'headers' => [
                'Authorization' => 'Bearer ' . $secret_key,
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ],
            'body'    => http_build_query([
                'amount'                             => $amount_cents,
                'currency'                           => $currency,
                'payment_method'                     => $token,
                'confirm'                            => 'true',
                'description'                        => $config['description'] ?? "Form submission #{$entry['id']}",
                'metadata[form_id]'                  => $form['id'] ?? '',
                'metadata[entry_id]'                 => $entry['id'] ?? '',
                'automatic_payment_methods[enabled]' => 'true',
                'automatic_payment_methods[allow_redirects]' => 'never',
            ]),
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        /** @var array<string, mixed> $body */
        $body        = json_decode(wp_remote_retrieve_body($response), true);
        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code >= 400 || !empty($body['error'])) {
            /** @var array<string, mixed> $error_arr */
            $error_arr = is_array($body['error'] ?? null) ? $body['error'] : [];
            $error_msg = (string) ($error_arr['message'] ?? 'Payment failed.');
            return new WP_Error('stripe_error', $error_msg);
        }

        $pi_status          = $body['status'] ?? '';
        $transaction_status = ($pi_status === 'succeeded') ? 'completed' : 'pending';

        // Store transaction
        $this->store_transaction([
            'form_id'        => $form['id'] ?? 0,
            'entry_id'       => $entry['id'] ?? 0,
            'transaction_id' => $body['id'] ?? '',
            'type'           => ($config['payment_type'] ?? 'one_time') === 'subscription' ? 'subscription' : 'payment',
            'status'         => $transaction_status,
            'amount'         => $amount,
            'currency'       => strtoupper($currency),
            'customer_id'    => $body['customer'] ?? '',
            'metadata'       => $body,
        ]);

        // Update entry payment fields
        if (function_exists('gorilla_forms_update_entry')) {
            gorilla_forms_update_entry($form['id'] ?? 0, $entry['id'] ?? 0, [
                'payment_status'   => $transaction_status,
                'payment_amount'   => $amount,
                'payment_currency' => strtoupper($currency),
                'transaction_id'   => $body['id'] ?? '',
            ]);
        }

        return [
            'success'        => true,
            'transaction_id' => $body['id'] ?? '',
            'status'         => $transaction_status,
            'amount'         => $amount,
            'currency'       => strtoupper($currency),
        ];
    }

    /**
     * @return array<string, mixed>|WP_Error
     */
    public function process_refund(string $transaction_id, float $amount = 0, string $reason = '') {
        $secret_key = $this->get_setting('secret_key');
        $params     = ['payment_intent' => $transaction_id];
        if ($amount > 0) {
            $params['amount'] = (int) round($amount * 100);
        }
        if ($reason) {
            $params['reason']           = 'requested_by_customer';
            $params['metadata[reason]'] = $reason;
        }

        $response = wp_remote_post('https://api.stripe.com/v1/refunds', [
            'headers' => [
                'Authorization' => 'Bearer ' . $secret_key,
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ],
            'body'    => http_build_query($params),
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        /** @var array<string, mixed> $body */
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!empty($body['error'])) {
            /** @var array<string, mixed> $refund_error */
            $refund_error = is_array($body['error']) ? $body['error'] : [];
            return new WP_Error('stripe_refund_error', (string) ($refund_error['message'] ?? 'Refund failed.'));
        }

        return [
            'refund_id' => $body['id'] ?? '',
            'status'    => $body['status'] ?? '',
            'amount'    => ($body['amount'] ?? 0) / 100,
        ];
    }

    /**
     * @param WP_REST_Request $request Webhook request.
     * @return WP_REST_Response|WP_Error
     */
    public function handle_webhook($request) {
        $secret     = $this->get_setting('webhook_secret');
        $payload    = $request->get_body();
        $sig_header = $request->get_header('stripe-signature');

        if (empty($sig_header) || empty($secret)) {
            return new WP_Error('invalid_signature', 'Invalid webhook signature.', ['status' => 400]);
        }

        // Parse Stripe signature header (t=timestamp,v1=signature)
        $sig_parts = [];
        foreach (explode(',', $sig_header) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) === 2) {
                $sig_parts[$kv[0]] = $kv[1];
            }
        }

        $timestamp = $sig_parts['t'] ?? '';
        $signature = $sig_parts['v1'] ?? '';

        if (empty($timestamp) || empty($signature)) {
            return new WP_Error('invalid_signature', 'Malformed signature header.', ['status' => 400]);
        }

        // Reject webhooks older than 5 minutes to prevent replay attacks
        if (abs(time() - (int) $timestamp) > 300) {
            return new WP_Error('invalid_signature', 'Webhook timestamp too old.', ['status' => 400]);
        }

        // Verify HMAC-SHA256 signature
        $signed_payload = $timestamp . '.' . $payload;
        $expected       = hash_hmac('sha256', $signed_payload, $secret);

        if (!hash_equals($expected, $signature)) {
            return new WP_Error('invalid_signature', 'Webhook signature verification failed.', ['status' => 400]);
        }

        /** @var array<string, mixed>|null $event */
        $event = json_decode($payload, true);
        if (!$event || empty($event['type'])) {
            return new WP_Error('invalid_payload', 'Invalid webhook payload.', ['status' => 400]);
        }

        $event_type = $event['type'];
        $object     = $event['data']['object'] ?? [];

        switch ($event_type) {
            case 'payment_intent.succeeded':
                $this->update_transaction_status($object['id'] ?? '', 'completed');
                break;
            case 'payment_intent.payment_failed':
                $this->update_transaction_status($object['id'] ?? '', 'failed');
                break;
            case 'charge.refunded':
                $pi = $object['payment_intent'] ?? '';
                if ($pi) {
                    $refund_amount = isset($object['amount_refunded'])
                        ? (float) $object['amount_refunded'] / 100
                        : 0.0;
                    $this->update_transaction_status($pi, 'refunded', $refund_amount);
                }
                break;
        }

        return new WP_REST_Response(['received' => true], 200);
    }

    /**
     * Update the transaction status and sync payment fields back to the entry record.
     *
     * @param string $transaction_id Stripe PaymentIntent ID.
     * @param string $status         New status (completed|failed|refunded).
     * @param float  $refund_amount  Refund amount in major currency units (e.g. dollars). Only used for refunds.
     */
    private function update_transaction_status(string $transaction_id, string $status, float $refund_amount = 0.0): void {
        global $wpdb;

        $table = gorilla_forms_table('transactions');

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(
            $table,
            ['status' => $status],
            ['transaction_id' => $transaction_id],
            ['%s'],
            ['%s']
        );

        // Look up the transaction row so we can update the corresponding entry record.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is an internal plugin table name from gorilla_forms_table().
        $transaction = $wpdb->get_row(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT form_id, entry_id, amount FROM {$table} WHERE transaction_id = %s LIMIT 1",
                $transaction_id
            ),
            ARRAY_A
        );

        if (empty($transaction['entry_id']) || ! function_exists('gorilla_forms_update_entry')) {
            return;
        }

        $form_id  = (int) $transaction['form_id'];
        $entry_id = (int) $transaction['entry_id'];

        /** @var array<string, mixed> $entry_data */
        $entry_data = ['payment_status' => $status];

        // For refunds, also update the payment amount when refund data is available.
        if ($status === 'refunded' && $refund_amount > 0) {
            $original_amount              = (float) $transaction['amount'];
            $entry_data['payment_amount'] = $original_amount - $refund_amount;
        }

        gorilla_forms_update_entry($form_id, $entry_id, $entry_data);
    }
}
