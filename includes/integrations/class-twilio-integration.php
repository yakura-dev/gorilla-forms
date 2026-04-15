<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_Twilio_Integration extends GorillaForms_Integration {
    public $id          = 'twilio';
    public $name        = 'Twilio';
    public $icon        = 'Phone';
    public $description = 'Send SMS notifications via Twilio when forms are submitted.';

    /** @return array<int, array<string, mixed>> */
    public function settings_fields(): array {
        return [
            ['name' => 'account_sid', 'label' => 'Account SID', 'type' => 'text'],
            ['name' => 'auth_token', 'label' => 'Auth Token', 'type' => 'password'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function feed_fields(): array {
        return [
            ['name' => 'from_number', 'label' => 'From Number', 'type' => 'text', 'required' => true, 'description' => 'Twilio phone number (e.g. +15551234567).'],
            ['name' => 'to_number_field', 'label' => 'To Number Field ID', 'type' => 'text', 'required' => true, 'description' => 'Field ID containing the recipient phone number, or a static number.'],
            ['name' => 'message_body', 'label' => 'Message Body', 'type' => 'textarea', 'required' => true, 'description' => 'Supports merge tags.'],
        ];
    }

    public function is_configured(): bool {
        return !empty($this->get_setting('account_sid')) && !empty($this->get_setting('auth_token'));
    }

    /**
     * @param array<string, mixed> $entry Entry data.
     * @param array<string, mixed> $feed  Feed config.
     * @param array<string, mixed> $form  Form data.
     * @return array<string, mixed>|WP_Error
     */
    public function process(array $entry, array $feed, array $form) {
        $account_sid = $this->get_setting('account_sid');
        $auth_token  = $this->get_setting('auth_token');
        $config      = $feed['config'] ?? [];
        $fields      = $entry['fields'] ?? $entry;

        $from             = $config['from_number'] ?? '';
        $to_field         = $config['to_number_field'] ?? '';
        $message_template = $config['message_body'] ?? '';

        if (empty($from) || empty($to_field) || empty($message_template)) {
            return new WP_Error('missing_data', 'From number, to number, and message body are required.');
        }

        // Resolve to number: use field value if it looks like a field ID, otherwise treat as static number
        if (isset($fields[$to_field])) {
            $to = $fields[$to_field];
        } elseif (preg_match('/^\+?\d[\d\s\-().]+$/', $to_field)) {
            // Looks like a phone number — use as static value
            $to = $to_field;
        } else {
            return new WP_Error('invalid_to_field', sprintf('Field "%s" not found in entry and is not a valid phone number.', $to_field));
        }

        // Process merge tags in message body
        $message = function_exists('gorilla_forms_process_merge_tags')
            ? gorilla_forms_process_merge_tags($message_template, $entry, $form)
            : $message_template;

        $url = "https://api.twilio.com/2010-04-01/Accounts/{$account_sid}/Messages.json";

        $response = wp_remote_post($url, [
            'headers' => [
                // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding credentials for HTTP Basic auth.
                'Authorization' => 'Basic ' . base64_encode($account_sid . ':' . $auth_token),
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ],
            'body'    => [
                'From' => $from,
                'To'   => $to,
                'Body' => $message,
            ],
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $status = wp_remote_retrieve_response_code($response);
        if ($status >= 400) {
            /** @var array<string, mixed> $error */
            $error = json_decode(wp_remote_retrieve_body($response), true);
            return new WP_Error('twilio_error', is_array($error) ? (string) ($error['message'] ?? 'Twilio API error.') : 'Twilio API error.');
        }

        /** @var array<string, mixed> $result */
        $result = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($result)) {
            $result = [];
        }
        return [
            'message_sid' => (string) ($result['sid'] ?? ''),
            'to'          => $to,
            'status'      => (string) ($result['status'] ?? 'sent'),
        ];
    }
}
