<?php
if (!defined('ABSPATH')) {
    exit;
}

class GorillaForms_Google_Sheets_Integration extends GorillaForms_Integration {
    public $id          = 'google_sheets';
    public $name        = 'Google Sheets';
    public $icon        = 'Table';
    public $description = 'Append form submissions as rows in a Google Sheets spreadsheet.';

    /** @return array<int, array<string, mixed>> */
    public function settings_fields(): array {
        return [
            ['name' => 'api_key', 'label' => 'API Key', 'type' => 'password', 'description' => 'Google API key with Sheets API enabled.'],
            ['name' => 'service_account_json', 'label' => 'Service Account JSON', 'type' => 'textarea', 'description' => 'Paste the full service account JSON key. Required for writing to sheets.'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function feed_fields(): array {
        return [
            ['name' => 'spreadsheet_id', 'label' => 'Spreadsheet ID', 'type' => 'text', 'required' => true, 'description' => 'Found in the spreadsheet URL.'],
            ['name' => 'sheet_name', 'label' => 'Sheet Name', 'type' => 'text', 'default' => 'Sheet1'],
            ['name' => 'column_mapping', 'label' => 'Column Mapping (JSON)', 'type' => 'textarea', 'required' => true, 'description' => 'JSON object mapping field IDs to column letters. E.g. {"field_abc": "A", "field_def": "B"}'],
        ];
    }

    public function is_configured(): bool {
        return !empty($this->get_setting('service_account_json'));
    }

    /**
     * @param array<string, mixed> $entry Entry data.
     * @param array<string, mixed> $feed  Feed config.
     * @param array<string, mixed> $form  Form data.
     * @return array<string, mixed>|WP_Error
     */
    public function process(array $entry, array $feed, array $form) {
        $config = $feed['config'] ?? [];
        $fields = $entry['fields'] ?? $entry;

        $spreadsheet_id     = $config['spreadsheet_id'] ?? '';
        $sheet_name         = $config['sheet_name'] ?? 'Sheet1';
        $column_mapping_raw = $config['column_mapping'] ?? '';

        if (empty($spreadsheet_id) || empty($column_mapping_raw)) {
            return new WP_Error('missing_data', 'Spreadsheet ID and column mapping are required.');
        }

        $column_mapping = is_array($column_mapping_raw) ? $column_mapping_raw : json_decode($column_mapping_raw, true);
        if (!is_array($column_mapping) || empty($column_mapping)) {
            return new WP_Error('invalid_mapping', 'Column mapping must be a valid JSON object.');
        }

        // Get access token from service account
        $access_token = $this->get_access_token();
        if (is_wp_error($access_token)) {
            return $access_token;
        }

        // Build row data in column order
        $columns = array_values($column_mapping);
        sort($columns);
        $max_col = end($columns);
        $range   = "{$sheet_name}!A:{$max_col}";

        // Map field values to columns — supports multi-letter columns (AA, AB, etc.)
        $row       = [];
        $col_index = [];
        $max_index = self::col_to_index($max_col);
        for ($i = 0; $i <= $max_index; $i++) {
            $col_index[self::index_to_col($i)] = $i;
        }
        $row_size = $max_index + 1;
        $row      = array_fill(0, $row_size, '');

        foreach ($column_mapping as $field_id => $column_letter) {
            $col = strtoupper($column_letter);
            if (isset($col_index[$col]) && isset($fields[$field_id])) {
                $value                 = $fields[$field_id];
                $row[$col_index[$col]] = is_array($value) ? implode(', ', $value) : (string) $value;
            }
        }

        $url = "https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheet_id}/values/{$range}:append";
        $url = add_query_arg([
            'valueInputOption' => 'USER_ENTERED',
            'insertDataOption' => 'INSERT_ROWS',
        ], $url);

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type'  => 'application/json',
            ],
            'body'    => (string) wp_json_encode(['values' => [$row]]),
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $status = wp_remote_retrieve_response_code($response);
        if ($status >= 400) {
            /** @var array<string, mixed> $error */
            $error = json_decode(wp_remote_retrieve_body($response), true);
            if (!is_array($error)) {
                $error = [];
            }
            /** @var array<string, mixed> $error_inner */
            $error_inner = is_array($error['error'] ?? null) ? $error['error'] : [];
            $msg         = (string) ($error_inner['message'] ?? 'Google Sheets API error.');
            return new WP_Error('sheets_error', $msg);
        }

        /** @var array<string, mixed> $result */
        $result = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($result)) {
            $result = [];
        }
        /** @var array<string, mixed> $updates */
        $updates = is_array($result['updates'] ?? null) ? $result['updates'] : [];
        return [
            'appended'      => true,
            'updated_range' => (string) ($updates['updatedRange'] ?? ''),
        ];
    }

    /**
     * Convert a column letter (A, B, ..., Z, AA, AB) to a zero-based index.
     */
    private static function col_to_index(string $col): int {
        $col    = strtoupper($col);
        $index  = 0;
        $length = strlen($col);
        for ($i = 0; $i < $length; $i++) {
            $index = $index * 26 + (ord($col[$i]) - ord('A') + 1);
        }
        return $index - 1;
    }

    /**
     * Convert a zero-based index to a column letter.
     */
    private static function index_to_col(int $index): string {
        $col = '';
        ++$index;
        while ($index > 0) {
            --$index;
            $col   = chr(($index % 26) + ord('A')) . $col;
            $index = intdiv($index, 26);
        }
        return $col;
    }

    /**
     * Generate an OAuth2 access token from the service account JSON.
     *
     * @return string|WP_Error
     */
    private function get_access_token() {
        /** @var string $json_str */
        $json_str = $this->get_setting('service_account_json');
        /** @var array<string, mixed>|null $sa */
        $sa = json_decode((string) $json_str, true);
        if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
            return new WP_Error('invalid_sa', 'Invalid service account JSON.');
        }

        $now = time();
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding JWT header.
        $header = base64_encode((string) wp_json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding JWT claim.
        $claim = base64_encode((string) wp_json_encode([
            'iss'   => (string) $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/spreadsheets',
            'aud'   => 'https://oauth2.googleapis.com/token',
            'exp'   => $now + 3600,
            'iat'   => $now,
        ]));

        $signing_input = $header . '.' . $claim;
        $signature     = '';
        $key           = openssl_pkey_get_private((string) $sa['private_key']);
        if (!$key) {
            return new WP_Error('invalid_key', 'Cannot load private key.');
        }
        openssl_sign($signing_input, $signature, $key, OPENSSL_ALGO_SHA256);
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding JWT signature.
        $jwt = $signing_input . '.' . rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

        $response = wp_remote_post('https://oauth2.googleapis.com/token', [
            'body' => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ],
        ]);

        if (is_wp_error($response)) {
            return $response;
        }
        /** @var array<string, mixed> $data */
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data) || empty($data['access_token'])) {
            $err_desc = is_array($data) ? (string) ($data['error_description'] ?? 'Failed to get access token.') : 'Failed to get access token.';
            return new WP_Error('token_error', $err_desc);
        }

        return (string) $data['access_token'];
    }
}
