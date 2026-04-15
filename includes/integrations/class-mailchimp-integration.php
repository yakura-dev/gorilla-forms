<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_Mailchimp_Integration extends GorillaForms_Integration {
    public $id          = 'mailchimp';
    public $name        = 'Mailchimp';
    public $icon        = 'Mail';
    public $description = 'Add form submissions to Mailchimp email lists.';

    /** @return array<int, array<string, mixed>> */
    public function settings_fields(): array {
        return [['name' => 'api_key', 'label' => 'API Key', 'type' => 'password']];
    }

    /** @return array<int, array<string, mixed>> */
    public function feed_fields(): array {
        return [
            ['name' => 'list_id', 'label' => 'Audience/List ID', 'type' => 'text', 'required' => true],
            ['name' => 'email_field', 'label' => 'Email Field ID', 'type' => 'text', 'required' => true],
            ['name' => 'first_name_field', 'label' => 'First Name Field ID', 'type' => 'text'],
            ['name' => 'last_name_field', 'label' => 'Last Name Field ID', 'type' => 'text'],
            ['name' => 'double_optin', 'label' => 'Double Opt-in', 'type' => 'select', 'options' => ['yes', 'no'], 'default' => 'no'],
            ['name' => 'tags', 'label' => 'Tags (comma-separated)', 'type' => 'text'],
        ];
    }

    public function is_configured(): bool {
        return !empty($this->get_setting('api_key'));
    }

    /**
     * @param array<string, mixed> $entry Entry data.
     * @param array<string, mixed> $feed  Feed config.
     * @param array<string, mixed> $form  Form data.
     * @return array<string, mixed>|WP_Error
     */
    public function process(array $entry, array $feed, array $form) {
        $api_key = $this->get_setting('api_key');
        $config  = $feed['config'] ?? [];
        $list_id = $config['list_id'] ?? '';
        $fields  = $entry['fields'] ?? $entry;

        $email = $fields[$config['email_field'] ?? ''] ?? '';
        if (empty($email) || empty($list_id)) {
            return new WP_Error('missing_data', 'Email and List ID are required.');
        }

        // Extract datacenter from API key (format: xxxxx-us21)
        $dash_pos = strpos($api_key, '-');
        if ($dash_pos === false) {
            return new WP_Error('invalid_api_key', 'Mailchimp API key format is invalid. Expected format: key-datacenter (e.g., abc123-us21).');
        }
        $dc = substr($api_key, $dash_pos + 1);
        if (empty($dc) || !preg_match('/^[a-z]+\d+$/', $dc)) {
            return new WP_Error('invalid_api_key', 'Could not determine Mailchimp datacenter from API key.');
        }
        $subscriber_hash = md5(strtolower($email));

        $body = [
            'email_address' => $email,
            'status'        => ($config['double_optin'] ?? 'no') === 'yes' ? 'pending' : 'subscribed',
            'merge_fields'  => [],
        ];

        if (!empty($config['first_name_field']) && !empty($fields[$config['first_name_field']])) {
            $body['merge_fields']['FNAME'] = $fields[$config['first_name_field']];
        }
        if (!empty($config['last_name_field']) && !empty($fields[$config['last_name_field']])) {
            $body['merge_fields']['LNAME'] = $fields[$config['last_name_field']];
        }
        if (empty($body['merge_fields'])) {
            unset($body['merge_fields']);
        }

        $response = wp_remote_request("https://{$dc}.api.mailchimp.com/3.0/lists/{$list_id}/members/{$subscriber_hash}", [
            'method'  => 'PUT',
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding credentials for HTTP Basic auth.
            'headers' => ['Authorization' => 'Basic ' . base64_encode('user:' . $api_key), 'Content-Type' => 'application/json'],
            'body'    => (string) wp_json_encode($body),
        ]);

        if (is_wp_error($response)) {
            return $response;
        }
        $status = wp_remote_retrieve_response_code($response);
        if ($status >= 400) {
            /** @var array<string, mixed> $error */
            $error = json_decode(wp_remote_retrieve_body($response), true);
            return new WP_Error('mailchimp_error', is_array($error) ? (string) ($error['detail'] ?? 'Mailchimp API error.') : 'Mailchimp API error.');
        }

        // Add tags if specified
        if (!empty($config['tags'])) {
            $tags     = array_map('trim', explode(',', $config['tags']));
            $tag_body = [
                'tags' => array_map(function ($t) {
                    return ['name' => $t, 'status' => 'active'];
                }, $tags),
            ];
            wp_remote_post("https://{$dc}.api.mailchimp.com/3.0/lists/{$list_id}/members/{$subscriber_hash}/tags", [
                // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding credentials for HTTP Basic auth.
                'headers' => ['Authorization' => 'Basic ' . base64_encode('user:' . $api_key), 'Content-Type' => 'application/json'],
                'body'    => (string) wp_json_encode($tag_body),
            ]);
        }

        return ['subscribed' => true, 'email' => $email];
    }
}
