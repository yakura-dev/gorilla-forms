<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Generate an edit token for an entry.
 */
function gorilla_forms_generate_edit_token(int $form_id, int $entry_id): string {
    $data = $form_id . ':' . $entry_id . ':' . get_current_user_id() . ':' . time();
    return wp_hash($data);
}

/**
 * Check if a user can edit an entry.
 */
function gorilla_forms_can_edit_entry(int $form_id, int $entry_id): bool {
    if (current_user_can('manage_options')) {
        return true;
    }

    // Must be logged in — anonymous users (user_id=0) cannot edit
    if (!is_user_logged_in()) {
        return false;
    }

    $entry = gorilla_forms_get_entry($form_id, $entry_id);
    if (!$entry) {
        return false;
    }

    $entry_user_id = (int) ($entry['user_id'] ?? 0);

    // Require the entry to have a real user_id (not anonymous submission)
    if ($entry_user_id === 0) {
        return false;
    }

    // User must be the original submitter
    return get_current_user_id() === $entry_user_id;
}

/**
 * Handle the edit form shortcode rendering.
 *
 * @param string              $html    Form HTML.
 * @param int                 $form_id Form ID.
 * @param array<string,mixed> $form    Form data.
 * @return string
 */
function gorilla_forms_maybe_render_edit_form($html, $form_id, $form) {
    if (!isset($_GET['ff_edit'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return $html;
    }

    $entry_id = absint(wp_unslash($_GET['ff_edit'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if (!$entry_id) {
        return $html;
    }

    if (!gorilla_forms_can_edit_entry($form_id, $entry_id)) {
        return '<p>' . esc_html__('You do not have permission to edit this entry.', 'yakura-gorilla-forms') . '</p>';
    }

    $entry = gorilla_forms_get_entry($form_id, $entry_id);
    if (!$entry) {
        return '<p>' . esc_html__('Entry not found.', 'yakura-gorilla-forms') . '</p>';
    }

    // Enqueue frontend assets
    gorilla_forms_enqueue_frontend_assets();

    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding form data for HTML attributes.
    $schema_b64 = base64_encode((string) wp_json_encode($form['schema']));
    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding form data for HTML attributes.
    $settings_b64 = base64_encode((string) wp_json_encode($form['settings']));
    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding form data for HTML attributes.
    $values_b64      = base64_encode((string) wp_json_encode($entry['fields'] ?? []));
    $rest_url        = rest_url('yakura-gorilla-forms/v1/');
    $nonce           = wp_create_nonce('wp_rest');
    $plugin_settings = gorilla_forms_get_settings();

    return sprintf(
        '<div data-gf-form="%d" data-gf-schema="%s" data-gf-settings="%s" data-gf-nonce="%s" data-gf-rest-url="%s" data-gf-edit-entry="%d" data-gf-initial-values="%s" data-gf-analytics-enabled="%d"></div>',
        $form_id, esc_attr($schema_b64), esc_attr($settings_b64), esc_attr($nonce), esc_attr($rest_url),
        $entry_id, esc_attr($values_b64), !empty($plugin_settings['enable_frontend_analytics']) ? 1 : 0
    );
}

/**
 * Permission callback for public frontend entry edits.
 *
 * @param WP_REST_Request $request Request.
 * @return bool
 */
function gorilla_forms_rest_can_public_update_entry($request): bool {
    $form_id  = absint($request->get_param('form_id'));
    $entry_id = absint($request->get_param('entry_id'));

    if (!$form_id || !$entry_id) {
        return false;
    }

    return gorilla_forms_can_edit_entry($form_id, $entry_id);
}

// Register public entry update endpoint
add_action('rest_api_init', function () {
    // Accept both PUT (JSON edits) and POST (multipart edits with file uploads).
    // PHP does not populate $_FILES for PUT requests, so file uploads require POST.
    register_rest_route('yakura-gorilla-forms/v1', '/forms/(?P<form_id>\d+)/entries/(?P<entry_id>\d+)/public', [
        [
            'methods'             => 'PUT, POST',
            'callback'            => 'gorilla_forms_rest_public_update_entry',
            'permission_callback' => 'gorilla_forms_rest_can_public_update_entry',
        ],
    ]);
});

/**
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function gorilla_forms_rest_public_update_entry($request) {
    $form_id  = (int) $request->get_param('form_id');
    $entry_id = (int) $request->get_param('entry_id');

    if (!gorilla_forms_can_edit_entry($form_id, $entry_id)) {
        return new WP_Error('forbidden', __('Permission denied.', 'yakura-gorilla-forms'), ['status' => 403]);
    }

    $form = gorilla_forms_get_form($form_id);
    if (!$form) {
        return new WP_Error('form_not_found', 'Form not found.', ['status' => 404]);
    }

    // Support both JSON and FormData (multipart) submissions
    $content_type = $request->get_content_type();
    $is_multipart = $content_type && strpos($content_type['value'] ?? '', 'multipart/form-data') !== false;

    if ($is_multipart) {
        // FormData submission (may have file uploads)
        $values      = [];
        $body_params = $request->get_body_params();

        // Build a set of field types that send structured (array/object) data.
        $structured_field_types = [];
        $schema_fields          = $form['schema']['fields'] ?? [];
        $array_types            = ['checkbox', 'name', 'address', 'repeater', 'product', 'coupon', 'likert', 'matrix', 'user_registration'];
        foreach ($schema_fields as $sf) {
            if (isset($sf['id'], $sf['type']) && in_array($sf['type'], $array_types, true)) {
                $structured_field_types[$sf['id']] = true;
            }
        }

        if (isset($body_params['values']) && is_array($body_params['values'])) {
            foreach ($body_params['values'] as $key => $val) {
                if (is_string($val) && isset($structured_field_types[$key])) {
                    $decoded = json_decode($val, true);
                    if (is_array($decoded)) {
                        $values[$key] = $decoded;
                        continue;
                    }
                }
                $values[$key] = $val;
            }
        }
        $file_params = $request->get_file_params();
    } else {
        $params      = $request->get_json_params();
        $values      = $params['values'] ?? [];
        $file_params = [];
    }

    $fields = $form['schema']['fields'] ?? [];

    // Load the existing entry so we can preserve file URLs when not re-uploaded
    $existing_entry  = gorilla_forms_get_entry($form_id, $entry_id);
    $existing_values = ($existing_entry && isset($existing_entry['fields'])) ? $existing_entry['fields'] : [];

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
            $logic_result          = gorilla_forms_evaluate_conditional_logic($conditional, $values);
            $actions               = $conditional['actions'] ?? [];
            $action_type           = !empty($actions[0]['type']) ? $actions[0]['type'] : 'show';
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

        // Handle file uploads server-side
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

            // For file_upload fields with no new upload, preserve existing URLs.
            if (!empty($existing_values[$field_id])) {
                $sanitized[$field_id] = $existing_values[$field_id];
            }
            continue;
        }

        $raw_value = isset($values[$field_id]) ? $values[$field_id] : '';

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

    $result = gorilla_forms_update_entry($form_id, $entry_id, $sanitized);
    if (is_wp_error($result)) {
        return $result;
    }

    return new WP_REST_Response(['success' => true, 'entry_id' => $entry_id], 200);
}
