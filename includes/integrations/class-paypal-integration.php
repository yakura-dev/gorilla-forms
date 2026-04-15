<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_PayPal_Integration extends GorillaForms_Payment_Integration {
    public $id          = 'paypal';
    public $name        = 'PayPal';
    public $icon        = 'Wallet';
    public $description = 'Accept payments via PayPal Checkout.';

    /** @return array<int, array<string, mixed>> */
    public function settings_fields(): array {
        return [
            ['name' => 'client_id', 'label' => 'Client ID', 'type' => 'text'],
            ['name' => 'client_secret', 'label' => 'Client Secret', 'type' => 'password'],
            ['name' => 'mode', 'label' => 'Mode', 'type' => 'select', 'options' => ['sandbox', 'live'], 'default' => 'sandbox'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function feed_fields(): array {
        return [
            ['name' => 'amount_field', 'label' => 'Amount Field', 'type' => 'text'],
            ['name' => 'currency', 'label' => 'Currency', 'type' => 'text', 'default' => 'USD'],
            ['name' => 'description', 'label' => 'Item Description', 'type' => 'text'],
        ];
    }

    public function is_configured(): bool {
        return !empty($this->get_setting('client_id')) && !empty($this->get_setting('client_secret'));
    }

    private function get_api_base(): string {
        $mode = $this->get_setting('mode', 'sandbox');
        return $mode === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }

    private function get_access_token(): string|WP_Error {
        /** @var string $client_id */
        $client_id = $this->get_setting('client_id');
        /** @var string $secret */
        $secret = $this->get_setting('client_secret');

        $response = wp_remote_post($this->get_api_base() . '/v1/oauth2/token', [
            'headers' => [
                // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding credentials for HTTP Basic auth.
                'Authorization' => 'Basic ' . base64_encode($client_id . ':' . $secret),
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ],
            'body'    => 'grant_type=client_credentials',
        ]);

        if (is_wp_error($response)) {
            return $response;
        }
        /** @var array<string, mixed> $body */
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body) || empty($body['access_token'])) {
            return new WP_Error('paypal_auth_failed', 'Failed to authenticate with PayPal.');
        }
        return (string) $body['access_token'];
    }

    /**
     * @param array<string, mixed> $feed     Feed config.
     * @param array<string, mixed> $form     Form data.
     * @param float                $amount   Amount.
     * @param int                  $entry_id Entry ID (used for capture verification).
     * @return array<string, mixed>|WP_Error
     */
    public function create_order(array $feed, array $form, float $amount, int $entry_id = 0): array|WP_Error {
        $token = $this->get_access_token();
        if (is_wp_error($token)) {
            return $token;
        }

        $config   = $feed['config'] ?? [];
        $currency = strtoupper($config['currency'] ?? 'USD');

        $response = wp_remote_post($this->get_api_base() . '/v2/checkout/orders', [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
            'body'    => (string) wp_json_encode([
                'intent'         => 'CAPTURE',
                'purchase_units' => [[
                    'amount'      => [
                        'currency_code' => $currency,
                        'value'         => number_format($amount, 2, '.', ''),
                    ],
                    'description' => $config['description'] ?? 'Form submission',
                ],
                ],
            ]),
        ]);

        if (is_wp_error($response)) {
            return $response;
        }
        /** @var array<string, mixed> $body */
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body) || empty($body['id'])) {
            $msg = is_array($body) ? (string) ($body['message'] ?? 'Failed to create PayPal order.') : 'Failed to create PayPal order.';
            return new WP_Error('paypal_order_failed', $msg);
        }
        $paypal_order_id = (string) $body['id'];
        $form_id         = (int) ($form['id'] ?? 0);

        // Store a transient mapping order_id -> expected form_id, entry_id, and amount
        // so we can verify during capture that the order belongs to the correct context.
        set_transient('gf_pp_order_' . $paypal_order_id, [
            'form_id'  => $form_id,
            'entry_id' => $entry_id,
            'amount'   => $amount,
        ], HOUR_IN_SECONDS);

        return ['order_id' => $paypal_order_id, 'status' => (string) ($body['status'] ?? '')];
    }

    /**
     * @return array<string, mixed>|WP_Error
     */
    public function capture_order(string $order_id, int $form_id, int $entry_id): array|WP_Error {
        // Verify the order_id was created by us and matches the expected form/entry.
        $transient_key = 'gf_pp_order_' . $order_id;
        $expected      = get_transient($transient_key);
        if ($expected === false) {
            return new WP_Error('paypal_order_unknown', 'Unknown or expired PayPal order ID.');
        }
        /** @var array{form_id: int, entry_id: int, amount: float} $expected */
        if ((int) $expected['form_id'] !== $form_id || (int) $expected['entry_id'] !== $entry_id) {
            return new WP_Error('paypal_order_mismatch', 'Order does not match the expected form or entry.');
        }

        $token = $this->get_access_token();
        if (is_wp_error($token)) {
            return $token;
        }

        $response = wp_remote_post($this->get_api_base() . "/v2/checkout/orders/{$order_id}/capture", [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
        ]);

        if (is_wp_error($response)) {
            return $response;
        }
        /** @var array<string, mixed> $body */
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body)) {
            $body = [];
        }

        if (($body['status'] ?? '') !== 'COMPLETED') {
            return new WP_Error('paypal_capture_failed', (string) ($body['message'] ?? 'Failed to capture payment.'));
        }

        $capture  = $body['purchase_units'][0]['payments']['captures'][0] ?? [];
        $amount   = (float) ($capture['amount']['value'] ?? 0);
        $currency = $capture['amount']['currency_code'] ?? 'USD';

        // Verify the captured amount matches the expected amount (tolerance for float precision).
        $expected_amount = (float) $expected['amount'];
        if (abs($amount - $expected_amount) > 0.01) {
            return new WP_Error(
                'paypal_amount_mismatch',
                sprintf('Captured amount %.2f does not match expected amount %.2f.', $amount, $expected_amount)
            );
        }

        // Order verified and captured successfully; remove the transient.
        delete_transient($transient_key);

        $this->store_transaction([
            'form_id'        => $form_id,
            'entry_id'       => $entry_id,
            'transaction_id' => $order_id,
            'type'           => 'payment',
            'status'         => 'completed',
            'amount'         => $amount,
            'currency'       => $currency,
            'metadata'       => $body,
        ]);

        if (function_exists('gorilla_forms_update_entry')) {
            gorilla_forms_update_entry($form_id, $entry_id, [
                'payment_status'   => 'completed',
                'payment_amount'   => $amount,
                'payment_currency' => $currency,
                'transaction_id'   => $order_id,
            ]);
        }

        return ['success' => true, 'transaction_id' => $order_id, 'amount' => $amount, 'currency' => $currency];
    }

    /**
     * @param array<string, mixed> $entry        Entry data.
     * @param array<string, mixed> $feed         Feed config.
     * @param array<string, mixed> $form         Form data.
     * @param array<string, mixed> $payment_data Payment data.
     * @return array<string, mixed>|WP_Error
     */
    public function process_payment(array $entry, array $feed, array $form, array $payment_data) {
        // PayPal uses a different flow: create_order -> user approves -> capture_order
        // This method is called when the order is already approved and needs capture
        $order_id = $payment_data['token'] ?? '';
        if (empty($order_id)) {
            return new WP_Error('missing_order', 'PayPal order ID required.');
        }
        return $this->capture_order($order_id, $form['id'] ?? 0, $entry['id'] ?? 0);
    }

    /**
     * @return array<string, mixed>|WP_Error
     */
    public function process_refund(string $transaction_id, float $amount = 0, string $reason = '') {
        $token = $this->get_access_token();
        if (is_wp_error($token)) {
            return $token;
        }

        // Get capture ID from the order
        $order_response = wp_remote_get($this->get_api_base() . "/v2/checkout/orders/{$transaction_id}", [
            'headers' => ['Authorization' => 'Bearer ' . $token],
        ]);
        if (is_wp_error($order_response)) {
            return $order_response;
        }

        /** @var array<string, mixed> $order */
        $order = json_decode(wp_remote_retrieve_body($order_response), true);
        if (!is_array($order)) {
            $order = [];
        }
        /** @var array<int, array<string, mixed>> $pu */
        $pu = $order['purchase_units'] ?? [];
        /** @var array<string, mixed> $captures_parent */
        $captures_parent = $pu[0]['payments']['captures'][0] ?? [];
        $capture_id      = (string) ($captures_parent['id'] ?? '');
        if (empty($capture_id)) {
            return new WP_Error('no_capture', 'No capture found for this order.');
        }

        $refund_body = [];
        if ($amount > 0) {
            $currency              = $order['purchase_units'][0]['payments']['captures'][0]['amount']['currency_code'] ?? 'USD';
            $refund_body['amount'] = ['currency_code' => $currency, 'value' => number_format($amount, 2, '.', '')];
        }
        if ($reason) {
            $refund_body['note_to_payer'] = $reason;
        }

        $response = wp_remote_post($this->get_api_base() . "/v2/payments/captures/{$capture_id}/refund", [
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'],
            'body'    => (string) wp_json_encode($refund_body),
        ]);

        if (is_wp_error($response)) {
            return $response;
        }
        /** @var array<string, mixed> $body */
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body)) {
            $body = [];
        }

        return ['refund_id' => (string) ($body['id'] ?? ''), 'status' => (string) ($body['status'] ?? ''), 'amount' => $amount];
    }
}
