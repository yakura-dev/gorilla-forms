<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_HubSpot_Integration extends GorillaForms_Integration {
    public $id          = 'hubspot';
    public $name        = 'HubSpot';
    public $icon        = 'Users';
    public $description = 'Create or update HubSpot CRM contacts from form submissions.';

    /** @return array<int, array<string, mixed>> */
    public function settings_fields(): array {
        return [['name' => 'access_token', 'label' => 'Private App Access Token', 'type' => 'password']];
    }

    /** @return array<int, array<string, mixed>> */
    public function feed_fields(): array {
        return [
            ['name' => 'email_field', 'label' => 'Email Field ID', 'type' => 'text', 'required' => true],
            ['name' => 'firstname_field', 'label' => 'First Name Field ID', 'type' => 'text'],
            ['name' => 'lastname_field', 'label' => 'Last Name Field ID', 'type' => 'text'],
            ['name' => 'phone_field', 'label' => 'Phone Field ID', 'type' => 'text'],
            ['name' => 'company_field', 'label' => 'Company Field ID', 'type' => 'text'],
        ];
    }

    public function is_configured(): bool {
        return !empty($this->get_setting('access_token'));
    }

    /**
     * @param array<string, mixed> $entry Entry data.
     * @param array<string, mixed> $feed  Feed config.
     * @param array<string, mixed> $form  Form data.
     * @return array<string, mixed>|WP_Error
     */
    public function process(array $entry, array $feed, array $form) {
        $access_token = $this->get_setting('access_token');
        $config       = $feed['config'] ?? [];
        $fields       = $entry['fields'] ?? $entry;

        $email = $fields[$config['email_field'] ?? ''] ?? '';
        if (empty($email)) {
            return new WP_Error('missing_data', 'Email is required.');
        }

        $properties = ['email' => $email];

        $map = [
            'firstname_field' => 'firstname',
            'lastname_field'  => 'lastname',
            'phone_field'     => 'phone',
            'company_field'   => 'company',
        ];

        foreach ($map as $config_key => $hubspot_prop) {
            if (!empty($config[$config_key]) && !empty($fields[$config[$config_key]])) {
                $properties[$hubspot_prop] = $fields[$config[$config_key]];
            }
        }

        // Try to find existing contact by email first
        $search_response = wp_remote_post('https://api.hubapi.com/crm/v3/objects/contacts/search', [
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type'  => 'application/json',
            ],
            'body'    => (string) wp_json_encode([
                'filterGroups' => [
                    [
                        'filters' => [['propertyName' => 'email', 'operator' => 'EQ', 'value' => $email]],
                    ],
                ],
            ]),
        ]);

        $existing_id = null;
        if (!is_wp_error($search_response)) {
            /** @var array<string, mixed> $search_data */
            $search_data = json_decode(wp_remote_retrieve_body($search_response), true);
            if (is_array($search_data) && !empty($search_data['results'][0]['id'])) {
                $existing_id = $search_data['results'][0]['id'];
            }
        }

        // Update existing or create new contact
        if ($existing_id) {
            $response = wp_remote_request("https://api.hubapi.com/crm/v3/objects/contacts/{$existing_id}", [
                'method'  => 'PATCH',
                'headers' => [
                    'Authorization' => 'Bearer ' . $access_token,
                    'Content-Type'  => 'application/json',
                ],
                'body'    => (string) wp_json_encode(['properties' => $properties]),
            ]);
        } else {
            $response = wp_remote_post('https://api.hubapi.com/crm/v3/objects/contacts', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $access_token,
                    'Content-Type'  => 'application/json',
                ],
                'body'    => (string) wp_json_encode(['properties' => $properties]),
            ]);
        }

        if (is_wp_error($response)) {
            return $response;
        }

        $status = wp_remote_retrieve_response_code($response);
        if ($status >= 400) {
            /** @var array<string, mixed> $error */
            $error = json_decode(wp_remote_retrieve_body($response), true);
            return new WP_Error('hubspot_error', is_array($error) ? (string) ($error['message'] ?? 'HubSpot API error.') : 'HubSpot API error.');
        }

        /** @var array<string, mixed> $result */
        $result = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($result)) {
            $result = [];
        }
        return [
            'contact_id' => $result['id'] ?? $existing_id,
            'email'      => $email,
            'updated'    => !empty($existing_id),
        ];
    }
}
