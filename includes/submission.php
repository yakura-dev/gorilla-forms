<?php
/**
 * Submission — processes form submissions.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Process a form submission.
 *
 * @param int   $form_id     Form ID.
 * @param array<string, mixed> $raw_data    Raw submission data.
 * @param array<string, mixed> $file_params Uploaded file params from multipart request.
 * @return array<string, mixed>|WP_Error Response data on success.
 */
function gorilla_forms_process_submission(int $form_id, array $raw_data, array $file_params = []) {
    $form = gorilla_forms_get_form($form_id);
    if ($form === null) {
        return new WP_Error('form_not_found', __('Form not found.', 'yakura-gorilla-forms'), ['status' => 404]);
    }

    if ($form['status'] !== 'published') {
        return new WP_Error('form_not_active', __('This form is not accepting submissions.', 'yakura-gorilla-forms'), ['status' => 403]);
    }

    $schema = $form['schema'];
    $fields = isset($schema['fields']) ? $schema['fields'] : [];
    $values = isset($raw_data['values']) ? $raw_data['values'] : [];

    // ── Spam checks ──

    // Honeypot
    if (!empty($raw_data['_ff_hp'])) {
        return new WP_Error('spam_detected', __('Submission blocked.', 'yakura-gorilla-forms'), ['status' => 403]);
    }

    // Speed check (minimum 2 seconds)
    if (!empty($raw_data['_ff_t'])) {
        $elapsed_ms = (microtime(true) * 1000) - (float) $raw_data['_ff_t'];
        if ($elapsed_ms < 2000) {
            return new WP_Error('spam_detected', __('Submission blocked.', 'yakura-gorilla-forms'), ['status' => 403]);
        }
    }

    // Turnstile / reCAPTCHA verification
    $spam_token_result = gorilla_forms_verify_spam_token($raw_data);
    if (is_wp_error($spam_token_result)) {
        return $spam_token_result;
    }

    /**
     * Filter to check if submission is spam.
     *
     * @param bool  $is_spam Whether the submission is spam.
     * @param array $values  Submitted values.
     * @param array $form    Form data.
     */
    // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
    $is_spam = apply_filters('gorilla_forms/submission/is_spam', false, $values, $form);

    // ── Determine field visibility via conditional logic ──

    $visibility = [];
    foreach ($fields as $field) {
        if (!isset($field['id'])) {
            continue;
        }
        $field_id = $field['id'];
        // Layout fields are always visible
        if (gorilla_forms_is_layout_field($field['type'] ?? '')) {
            $visibility[$field_id] = true;
            continue;
        }
        // Evaluate conditional logic for this field
        $conditional = $field['conditionalLogic'] ?? null;
        if ($conditional && !empty($conditional['rules'])) {
            $logic_result = gorilla_forms_evaluate_conditional_logic($conditional, $values);
            // Match frontend: actions is an array of {type, target, value}
            $actions     = $conditional['actions'] ?? [];
            $action_type = !empty($actions[0]['type']) ? $actions[0]['type'] : 'show';
            // If action is 'show', field is visible when logic passes; if 'hide', visible when it doesn't
            $visibility[$field_id] = ($action_type === 'show') ? $logic_result : !$logic_result;
        } else {
            $visibility[$field_id] = true;
        }
    }

    // ── Sanitize and validate ──

    $sanitized         = [];
    $validation_errors = [];

    foreach ($fields as $field) {
        if (!isset($field['id'], $field['type'])) {
            continue;
        }

        // Skip layout fields
        if (gorilla_forms_is_layout_field($field['type'])) {
            continue;
        }

        $field_id = $field['id'];

        // Skip hidden fields — don't validate or save their values
        if (!($visibility[$field_id] ?? true)) {
            continue;
        }

        $raw_value = isset($values[$field_id]) ? $values[$field_id] : '';

        if ($field['type'] === 'file_upload') {
            $uploaded_files = gorilla_forms_get_uploaded_file_value($file_params, $field_id);
            if ($uploaded_files !== null) {
                $upload_result = gorilla_forms_handle_file_upload($uploaded_files, $field);
                if (is_wp_error($upload_result)) {
                    $validation_errors[$field_id] = $upload_result->get_error_message();
                    continue;
                }

                if (!empty($upload_result)) {
                    $sanitized[$field_id] = $upload_result;
                    continue;
                }
            }

            // File upload values must come from the upload pipeline, not raw JSON.
            $raw_value = [];
        }

        // Sanitize
        $sanitized_value = gorilla_forms_sanitize_field_value($raw_value, $field['type']);

        // Validate
        $validation = gorilla_forms_validate_field_value($sanitized_value, $field);
        if ($validation !== true) {
            $validation_errors[$field_id] = $validation;
        }

        $sanitized[$field_id] = $sanitized_value;
    }

    // Return validation errors
    if (!empty($validation_errors)) {
        return new WP_Error(
            'validation_failed',
            __('Please fix the errors below.', 'yakura-gorilla-forms'),
            [
                'status'            => 400,
                'validation_errors' => $validation_errors,
            ]
        );
    }

    // ── Recalculate calculated fields ──
    foreach ($fields as $field) {
        if (empty($field['calculation'])) {
            continue;
        }
        $result = gorilla_forms_calculate($field['calculation'], $sanitized);
        if ($result !== null) {
            $sanitized[$field['id']] = $result;
        }
    }

    /**
     * Filter sanitized values before saving.
     *
     * @param array $sanitized Sanitized field values.
     * @param array $form      Form data.
     */
    // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
    $sanitized = apply_filters('gorilla_forms/entry/pre_save', $sanitized, $form);

    /**
     * Action before entry is saved.
     *
     * @param array $sanitized Sanitized field values.
     * @param array $form      Form data.
     */
    // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
    do_action('gorilla_forms/entry/before_save', $sanitized, $form);

    // ── Save entry ──

    $meta = [
        'ip'                    => gorilla_forms_get_client_ip(),
        'user_agent'            => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '',
        'source_url'            => wp_get_referer() ? esc_url_raw(wp_get_referer()) : '',
        'status'                => $is_spam ? 'spam' : 'active',
        // Keep submission side effects behind the final commit decision.
        'fire_after_save_hooks' => false,
    ];

    $entry_id = gorilla_forms_create_entry($form_id, $sanitized, $meta);

    if (is_wp_error($entry_id)) {
        return $entry_id;
    }

    if ($is_spam) {
        return [
            'success'      => true,
            'entry_id'     => $entry_id,
            'confirmation' => gorilla_forms_get_default_confirmation($schema, $sanitized, $form),
        ];
    }

    $resource_claims = gorilla_forms_claim_submission_resources($form_id, $fields, $sanitized);
    if (is_wp_error($resource_claims)) {
        gorilla_forms_delete_entry($form_id, $entry_id, true);
        return $resource_claims;
    }

    $payment_data = gorilla_forms_extract_submission_payment_data($raw_data);
    $feed_result  = GorillaForms_Feed_Processor::process($form_id, $entry_id, $sanitized, $form, [
        'payment_data' => $payment_data,
    ]);

    if (is_wp_error($feed_result)) {
        gorilla_forms_release_submission_resources($resource_claims);
        gorilla_forms_delete_entry($form_id, $entry_id, true);
        return $feed_result;
    }

    gorilla_forms_fire_entry_after_save_hooks($form_id, $entry_id, $sanitized, $form);

    // ── Queue notifications (async) ──
    $entry = gorilla_forms_get_entry($form_id, $entry_id);
    if ($entry !== null) {
        gorilla_forms_queue_notifications($form_id, $entry_id, $form, $entry);
    }

    // ── Build confirmation response ──

    $confirmation = gorilla_forms_get_default_confirmation($schema, $sanitized, $form);

    return [
        'success'      => true,
        'entry_id'     => $entry_id,
        'confirmation' => $confirmation,
    ];
}

/**
 * Extract runtime payment data from a submission payload.
 *
 * @param array<string, mixed> $raw_data Raw request payload.
 * @return array<string, string>
 */
function gorilla_forms_extract_submission_payment_data(array $raw_data): array {
    $token_candidates = [
        $raw_data['_payment_token'] ?? '',
        $raw_data['payment_token'] ?? '',
        $raw_data['token'] ?? '',
        $raw_data['order_id'] ?? '',
    ];

    foreach ($token_candidates as $candidate) {
        if (is_string($candidate) && $candidate !== '') {
            return ['token' => sanitize_text_field($candidate)];
        }
    }

    return ['token' => ''];
}

/**
 * Claim coupon and inventory resources before finalizing a submission.
 *
 * @param int                              $form_id Form ID.
 * @param array<int, array<string, mixed>> $fields  Form fields.
 * @param array<string, mixed>             $values  Sanitized submission values.
 * @return array{
 *     coupons: list<string>,
 *     inventory: list<array{form_id: int, field_id: string, qty: int, variant_id: string}>
 * }|WP_Error
 */
function gorilla_forms_claim_submission_resources(int $form_id, array $fields, array $values) {
    /** @var array{coupons: list<string>, inventory: list<array{form_id: int, field_id: string, qty: int, variant_id: string}>} $claims */
    $claims = [
        'coupons'   => [],
        'inventory' => [],
    ];

    $coupon_codes = gorilla_forms_collect_submission_coupon_codes($fields, $values);
    foreach ($coupon_codes as $code) {
        $validation = gorilla_forms_validate_coupon($code, $form_id);
        if (is_wp_error($validation)) {
            return $validation;
        }
    }

    $inventory_claims = gorilla_forms_collect_submission_inventory_claims($fields, $values);
    foreach ($inventory_claims as $claim) {
        $field_id   = $claim['field_id'];
        $qty        = $claim['qty'];
        $variant_id = $claim['variant_id'];

        $availability = gorilla_forms_check_stock($form_id, $field_id, $qty, $variant_id);
        if (is_wp_error($availability)) {
            return $availability;
        }
    }

    foreach ($coupon_codes as $code) {
        if (!gorilla_forms_use_coupon($code)) {
            gorilla_forms_release_submission_resources($claims);
            return new WP_Error('invalid_coupon', __('Invalid or expired coupon.', 'yakura-gorilla-forms'), ['status' => 400]);
        }
        $claims['coupons'][] = $code;
    }

    foreach ($inventory_claims as $claim) {
        $field_id   = $claim['field_id'];
        $qty        = $claim['qty'];
        $variant_id = $claim['variant_id'];

        if (!gorilla_forms_decrement_stock($form_id, $field_id, $qty, $variant_id)) {
            gorilla_forms_release_submission_resources($claims);
            return new WP_Error('out_of_stock', __('This item is no longer available in the requested quantity.', 'yakura-gorilla-forms'), ['status' => 400]);
        }

        $claims['inventory'][] = [
            'form_id'    => $form_id,
            'field_id'   => $field_id,
            'qty'        => $qty,
            'variant_id' => $variant_id,
        ];
    }

    return $claims;
}

/**
 * Roll back previously claimed submission resources.
 *
 * @param array{
 *     coupons?: list<string>,
 *     inventory?: list<array{form_id: int, field_id: string, qty: int, variant_id: string}>
 * } $claims Claimed coupon and inventory resources.
 * @return void
 */
function gorilla_forms_release_submission_resources(array $claims): void {
    foreach ($claims['coupons'] ?? [] as $code) {
        if (is_string($code) && $code !== '') {
            gorilla_forms_release_coupon($code);
        }
    }

    foreach ($claims['inventory'] ?? [] as $claim) {
        if (!is_array($claim)) {
            continue;
        }

        gorilla_forms_increment_stock(
            (int) ($claim['form_id'] ?? 0),
            (string) ($claim['field_id'] ?? ''),
            (int) ($claim['qty'] ?? 0),
            (string) ($claim['variant_id'] ?? '')
        );
    }
}

/**
 * Collect coupon codes that should be claimed for this submission.
 *
 * @param array<int, array<string, mixed>> $fields Form fields.
 * @param array<string, mixed>             $values Sanitized submission values.
 * @return array<int, string>
 */
function gorilla_forms_collect_submission_coupon_codes(array $fields, array $values): array {
    $codes = [];

    foreach ($fields as $field) {
        if (($field['type'] ?? '') !== 'coupon') {
            continue;
        }

        $value = $values[$field['id'] ?? ''] ?? [];
        if (!is_array($value)) {
            continue;
        }

        $code = sanitize_text_field((string) ($value['code'] ?? ''));
        if ($code !== '') {
            $codes[] = $code;
        }
    }

    return array_values(array_unique($codes));
}

/**
 * Collect inventory claims for selected product fields.
 *
 * @param array<int, array<string, mixed>> $fields Form fields.
 * @param array<string, mixed>             $values Sanitized submission values.
 * @return list<array{field_id: string, variant_id: string, qty: int}>
 */
function gorilla_forms_collect_submission_inventory_claims(array $fields, array $values): array {
    $products     = [];
    $quantity_map = [];

    foreach ($fields as $field) {
        if (($field['type'] ?? '') !== 'product' || empty($field['id'])) {
            continue;
        }

        $value = $values[$field['id']] ?? [];
        if (!is_array($value) || empty($value['selected'])) {
            continue;
        }

        $products[$field['id']] = [
            'field_id'     => $field['id'],
            'variant_id'   => sanitize_text_field((string) ($value['variant'] ?? '')),
            'default_qty'  => 1,
            'linked_qty'   => 0,
            'has_quantity' => false,
        ];
    }

    foreach ($fields as $field) {
        if (($field['type'] ?? '') !== 'quantity') {
            continue;
        }

        $linked_product = sanitize_key((string) ($field['linkedProduct'] ?? ''));
        if ($linked_product === '' || !isset($products[$linked_product])) {
            continue;
        }

        $qty                                       = max(0, (int) ($values[$field['id'] ?? ''] ?? 0));
        $quantity_map[$linked_product]             = ($quantity_map[$linked_product] ?? 0) + $qty;
        $products[$linked_product]['has_quantity'] = true;
    }

    $claims = [];
    foreach ($products as $product_id => $product) {
        $qty = !empty($product['has_quantity']) ? (int) ($quantity_map[$product_id] ?? 0) : (int) $product['default_qty'];
        if ($qty <= 0) {
            continue;
        }

        $claims[] = [
            'field_id'   => (string) $product['field_id'],
            'variant_id' => (string) $product['variant_id'],
            'qty'        => $qty,
        ];
    }

    return $claims;
}

/**
 * Get the applicable confirmation for a form submission.
 *
 * Evaluates conditional confirmations first and falls back to the default.
 * Resolves page-type confirmations to their permalink and appends any
 * query-string merge tags.
 *
 * @param array<string, mixed> $schema    Form schema.
 * @param array<string, mixed> $values    Submitted values.
 * @param array<string, mixed> $_form     Full form data (unused, kept for hook compatibility).
 * @return array<string, mixed> Confirmation data.
 */
function gorilla_forms_get_default_confirmation(array $schema, array $values, array $_form): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Signature kept for hook compatibility.
    $confirmations = isset($schema['confirmations']) ? $schema['confirmations'] : [];

    // ── 1. Evaluate conditional confirmations ──
    // Loop through non-default confirmations with conditional logic.
    // Use the first one whose conditions pass.
    $default_confirmation = null;
    $matched_confirmation = null;

    foreach ($confirmations as $conf) {
        if (!empty($conf['isDefault'])) {
            $default_confirmation = $conf;
            continue;
        }

        // Only evaluate confirmations that have conditional logic rules.
        $conditional = $conf['conditionalLogic'] ?? null;
        if ($conditional && !empty($conditional['rules'])) {
            if (gorilla_forms_evaluate_conditional_logic($conditional, $values)) {
                $matched_confirmation = $conf;
                break;
            }
        }
    }

    // Fall back to the default confirmation.
    $confirmation = $matched_confirmation ?? $default_confirmation;

    if ($confirmation === null) {
        return [
            'type'    => 'message',
            'message' => __('Thank you for your submission.', 'yakura-gorilla-forms'),
        ];
    }

    $type = $confirmation['type'] ?? 'message';
    $url  = $confirmation['url'] ?? '';

    // ── 2. Resolve page-type confirmations ──
    if ($type === 'page' && !empty($confirmation['pageId'])) {
        $permalink = get_permalink((int) $confirmation['pageId']);
        if ($permalink) {
            $url = $permalink;
        }
    }

    // ── 3. Append query string with merge-tag replacement ──
    if (!empty($confirmation['queryString']) && $url !== '') {
        $query_string = gorilla_forms_replace_merge_tags((string) $confirmation['queryString'], $values);
        $url          = add_query_arg(wp_parse_args($query_string), $url);
    }

    return [
        'type'    => $type,
        'message' => $confirmation['message'] ?? __('Thank you for your submission.', 'yakura-gorilla-forms'),
        'url'     => $url,
    ];
}

/**
 * Replace simple merge tags in a string with submitted values.
 *
 * Supports tags in the format `{field_id}` where `field_id` matches a key
 * in the submitted values array.
 *
 * @param string               $text   The string containing merge tags.
 * @param array<string, mixed> $values Submitted field values.
 * @return string The string with merge tags replaced.
 */
function gorilla_forms_replace_merge_tags(string $text, array $values): string {
    return (string) preg_replace_callback(
        '/\{([a-zA-Z0-9_]+)\}/',
        static function (array $matches) use ($values): string {
            $field_id = $matches[1];
            if (isset($values[$field_id])) {
                $value = $values[$field_id];
                // Arrays (e.g. multi-select) are joined with commas.
                if (is_array($value)) {
                    $raw = implode(',', array_map('strval', $value));
                } else {
                    $raw = (string) $value;
                }
                // URL-encode to prevent query-string parameter injection.
                // This function is used to build confirmation redirect query strings,
                // so values must not contain unescaped & or = characters.
                return rawurlencode($raw);
            }
            // Leave tag as-is when there is no matching field.
            return $matches[0];
        },
        $text
    );
}

/**
 * Get the client IP address.
 *
 * By default, only trust REMOTE_ADDR. Proxy headers are trivially spoofable.
 * Sites behind trusted proxies can use the 'gorilla_forms/trusted_proxy_headers' filter
 * to specify which headers to check (e.g., ['HTTP_X_FORWARDED_FOR']).
 *
 * @return string IP address.
 */
function gorilla_forms_get_client_ip(): string {
    // By default, only trust REMOTE_ADDR. Proxy headers are trivially spoofable.
    // Sites behind trusted proxies can use the 'gorilla_forms/trusted_proxy_headers' filter
    // to specify which headers to check (e.g., ['HTTP_X_FORWARDED_FOR']).
    // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
    $trusted_headers = apply_filters('gorilla_forms/trusted_proxy_headers', []);

    foreach ($trusted_headers as $header) {
        if (!empty($_SERVER[$header])) {
            $ips = explode(',', sanitize_text_field(wp_unslash($_SERVER[$header])));
            $ip  = trim($ips[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }

    if (!empty($_SERVER['REMOTE_ADDR'])) {
        $ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
    }

    return '';
}

/**
 * Get the uploaded file payload for a specific field from REST file params.
 *
 * Supports normalized REST shapes, raw PHP nested $_FILES shapes, and flat
 * bracket-key shapes used by some HTTP clients.
 *
 * @param array<string, mixed> $file_params Uploaded file params.
 * @param string               $field_id    Field ID.
 * @return array<string, mixed>|null
 */
function gorilla_forms_get_uploaded_file_value(array $file_params, string $field_id): ?array {
    if (isset($file_params['files'][$field_id]) && is_array($file_params['files'][$field_id])) {
        return $file_params['files'][$field_id];
    }

    if (isset($file_params['files']) && is_array($file_params['files'])) {
        $files_root = $file_params['files'];
        if (
            isset($files_root['name']) &&
            is_array($files_root['name']) &&
            array_key_exists($field_id, $files_root['name'])
        ) {
            return [
                'name'     => $files_root['name'][$field_id],
                'tmp_name' => $files_root['tmp_name'][$field_id] ?? '',
                'size'     => $files_root['size'][$field_id] ?? 0,
                'error'    => $files_root['error'][$field_id] ?? UPLOAD_ERR_NO_FILE,
                'type'     => $files_root['type'][$field_id] ?? '',
            ];
        }
    }

    $flat_key = sprintf('files[%s]', $field_id);
    if (isset($file_params[$flat_key]) && is_array($file_params[$flat_key])) {
        return $file_params[$flat_key];
    }

    $flat_array_key = sprintf('files[%s][]', $field_id);
    if (isset($file_params[$flat_array_key]) && is_array($file_params[$flat_array_key])) {
        return $file_params[$flat_array_key];
    }

    return null;
}

/**
 * Handle uploaded files for a file_upload field.
 *
 * Accepts either a single file array (name/tmp_name/size/error are strings)
 * or a multi-file array (name/tmp_name/size/error are arrays), validates
 * each file against the field's allowedExtensions and maxFileSize, then
 * moves accepted files into the WordPress uploads directory.
 *
 * @param array<string, mixed>  $files Raw file data from $_FILES (single or multi).
 * @param array<string, mixed>  $field Field definition from schema.
 * @return array<int, string>|WP_Error Array of uploaded file URLs on success.
 */
function gorilla_forms_handle_file_upload(array $files, array $field) {
    // Normalise: $_FILES can come as either a single file or a multi-file array.
    if (is_array($files['name'] ?? null)) {
        // Multi-file upload — pivot the PHP $_FILES structure
        $file_list = [];
        $count     = count($files['name']);
        for ($i = 0; $i < $count; $i++) {
            $file_list[] = [
                'name'     => $files['name'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'size'     => $files['size'][$i],
                'error'    => $files['error'][$i],
                'type'     => $files['type'][$i] ?? '',
            ];
        }
    } else {
        // Single file upload
        $file_list = [$files];
    }

    // Field-level constraints
    $allowed_ext_str = $field['allowedExtensions'] ?? '';
    $allowed_exts    = [];
    if ($allowed_ext_str !== '') {
        $allowed_exts = array_map('trim', explode(',', strtolower($allowed_ext_str)));
        $allowed_exts = array_filter($allowed_exts);
    }
    $max_size_mb    = isset($field['maxFileSize']) ? (float) $field['maxFileSize'] : 10;
    $max_size_bytes = $max_size_mb * 1024 * 1024;

    $label = $field['label'] ?? __('File Upload', 'yakura-gorilla-forms');

    // Enforce maxFiles limit
    $max_files = isset($field['maxFiles']) ? (int) $field['maxFiles'] : 1;
    if ($max_files > 0 && count($file_list) > $max_files) {
        return new WP_Error(
            'too_many_files',
            sprintf(
                /* translators: 1: field label, 2: max files */
                __('%1$s: too many files. Maximum allowed: %2$d.', 'yakura-gorilla-forms'),
                $label,
                $max_files
            ),
            ['status' => 400]
        );
    }

    $urls = [];

    // Require the WordPress file handling functions
    if (!function_exists('wp_handle_upload')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    foreach ($file_list as $file) {
        // Skip empty file slots
        if (empty($file['tmp_name']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        // Check for upload errors
        if ((int) $file['error'] !== UPLOAD_ERR_OK) {
            return new WP_Error(
                'upload_error',
                /* translators: %s: field label */
                sprintf(__('Upload error for %s.', 'yakura-gorilla-forms'), $label),
                ['status' => 400]
            );
        }

        // Validate extension
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!empty($allowed_exts) && !in_array($ext, $allowed_exts, true)) {
            return new WP_Error(
                'invalid_file_type',
                sprintf(
                    /* translators: 1: field label, 2: file extension, 3: allowed extensions */
                    __('%1$s: file type ".%2$s" is not allowed. Allowed: %3$s.', 'yakura-gorilla-forms'),
                    $label,
                    $ext,
                    $allowed_ext_str
                ),
                ['status' => 400]
            );
        }

        // Validate size
        if ((int) $file['size'] > $max_size_bytes) {
            return new WP_Error(
                'file_too_large',
                sprintf(
                    /* translators: 1: field label, 2: max size in MB */
                    __('%1$s: file exceeds the maximum size of %2$sMB.', 'yakura-gorilla-forms'),
                    $label,
                    $max_size_mb
                ),
                ['status' => 400]
            );
        }

        // Use wp_handle_upload to move the file into the uploads directory
        $overrides = [
            'test_form' => false, // Not coming from a traditional form post
        ];

        $upload = wp_handle_upload($file, $overrides);

        if (isset($upload['error'])) {
            return new WP_Error(
                'upload_failed',
                /* translators: 1: field label, 2: error message */
                sprintf(__('%1$s: %2$s', 'yakura-gorilla-forms'), $label, $upload['error']),
                ['status' => 400]
            );
        }

        $urls[] = esc_url_raw($upload['url']);
    }

    return $urls;
}
