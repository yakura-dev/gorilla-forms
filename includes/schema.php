<?php
/**
 * Schema — validation, sanitization, and utility functions for form schemas.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Generate a unique field ID.
 *
 * @return string Field ID in format "field_" + 8 hex chars.
 */
function gorilla_forms_generate_field_id(): string {
    return 'field_' . bin2hex(random_bytes(4));
}

/**
 * Get the reserved columns used by dynamic entry tables.
 *
 * @return array<int, string>
 */
function gorilla_forms_get_reserved_entry_columns(): array {
    return [
        'id',
        'status',
        'is_read',
        'is_starred',
        'ip_address',
        'user_agent',
        'user_id',
        'source_url',
        'payment_status',
        'payment_amount',
        'payment_currency',
        'transaction_id',
        'created_at',
        'updated_at',
    ];
}

/**
 * Validate a form schema structure.
 *
 * @param array<string, mixed> $schema Schema to validate.
 * @return true|WP_Error True if valid, WP_Error with details if not.
 */
function gorilla_forms_validate_schema(array $schema) {
    $errors = [];

    if (!isset($schema['fields']) || !is_array($schema['fields'])) {
        $errors[] = __('Schema must contain a "fields" array.', 'yakura-gorilla-forms');
    } else {
        $field_ids        = [];
        $reserved_columns = gorilla_forms_get_reserved_entry_columns();
        foreach ($schema['fields'] as $index => $field) {
            if (!isset($field['id']) || !is_string($field['id'])) {
                $errors[] = sprintf(
                    /* translators: %d: field index */
                    __('Field at index %d is missing an "id".', 'yakura-gorilla-forms'),
                    $index
                );
                continue;
            }

            $sanitized_id = sanitize_key($field['id']);
            if ($sanitized_id === '') {
                $errors[] = sprintf(
                    /* translators: %s: field ID */
                    __('Field ID "%s" is invalid after sanitization.', 'yakura-gorilla-forms'),
                    $field['id']
                );
                continue;
            }

            if (in_array($sanitized_id, $reserved_columns, true)) {
                $errors[] = sprintf(
                    /* translators: %s: field ID */
                    __('Field ID "%s" conflicts with a reserved system column.', 'yakura-gorilla-forms'),
                    $field['id']
                );
            }

            if (in_array($sanitized_id, $field_ids, true)) {
                $errors[] = sprintf(
                    /* translators: %s: field ID */
                    __('Duplicate field ID: %s', 'yakura-gorilla-forms'),
                    $field['id']
                );
            }
            $field_ids[] = $sanitized_id;

            if (!isset($field['type']) || !is_string($field['type'])) {
                $errors[] = sprintf(
                    /* translators: %s: field ID */
                    __('Field "%s" is missing a "type".', 'yakura-gorilla-forms'),
                    $field['id']
                );
            }
        }
    }

    if (!empty($errors)) {
        $error       = new WP_Error('invalid_schema', $errors[0], ['status' => 400]);
        $error_count = count($errors);
        for ($i = 1; $i < $error_count; $i++) {
            $error->add('invalid_schema', $errors[$i]);
        }
        return $error;
    }

    return true;
}

/**
 * Sanitize a form schema.
 *
 * @param array<string, mixed> $schema Raw schema.
 * @return array<string, mixed> Sanitized schema.
 */
function gorilla_forms_sanitize_schema(array $schema): array {
    $sanitized = [
        'version'          => isset($schema['version']) ? absint($schema['version']) : 1,
        'title'            => isset($schema['title']) ? sanitize_text_field($schema['title']) : '',
        'fields'           => [],
        'pages'            => isset($schema['pages']) && is_array($schema['pages']) ? $schema['pages'] : [],
        'conditionalLogic' => isset($schema['conditionalLogic']) && is_array($schema['conditionalLogic']) ? $schema['conditionalLogic'] : [],
        'notifications'    => isset($schema['notifications']) && is_array($schema['notifications']) ? $schema['notifications'] : [],
        'confirmations'    => [],
    ];

    // Sanitize confirmation messages (prevent stored XSS in message HTML)
    if (isset($schema['confirmations']) && is_array($schema['confirmations'])) {
        foreach ($schema['confirmations'] as $conf) {
            if (is_array($conf)) {
                if (isset($conf['message'])) {
                    $conf['message'] = wp_kses_post($conf['message']);
                }
                $sanitized['confirmations'][] = $conf;
            }
        }
    }

    if (isset($schema['fields']) && is_array($schema['fields'])) {
        foreach ($schema['fields'] as $field) {
            $sanitized['fields'][] = gorilla_forms_sanitize_field($field);
        }
    }

    return $sanitized;
}

/**
 * Sanitize a single field definition.
 *
 * @param array<string, mixed> $field Raw field data.
 * @return array<string, mixed> Sanitized field.
 */
function gorilla_forms_sanitize_field(array $field): array {
    $sanitized = [];

    // Required keys.
    $sanitized['id']    = isset($field['id']) ? sanitize_key($field['id']) : gorilla_forms_generate_field_id();
    $sanitized['type']  = isset($field['type']) ? sanitize_key($field['type']) : 'text';
    $sanitized['label'] = isset($field['label']) ? sanitize_text_field($field['label']) : '';

    // Common optional keys.
    $optional_text = ['description', 'placeholder', 'cssClass', 'adminLabel'];
    foreach ($optional_text as $key) {
        if (isset($field[$key])) {
            $sanitized[$key] = sanitize_text_field($field[$key]);
        }
    }

    // Boolean keys.
    if (isset($field['required'])) {
        $sanitized['required'] = (bool) $field['required'];
    }

    // Pass through type-specific properties.
    $passthrough = [
        'options', 'parts', 'defaultValue', 'min', 'max', 'step',
        'rows', 'maxLength', 'format', 'allowedExtensions', 'maxFileSize',
        'maxFiles', 'height', 'nextLabel', 'prevLabel',
        'layout', 'conditionalLogic',
    ];

    foreach ($passthrough as $key) {
        if (isset($field[$key])) {
            $sanitized[$key] = $field[$key];
        }
    }

    // Sanitize HTML content separately — allow safe markup, strip scripts and event handlers.
    if (isset($field['content'])) {
        $sanitized['content'] = wp_kses_post($field['content']);
    }

    return $sanitized;
}

/**
 * Extract data-storing fields from a schema (skips layout fields).
 *
 * @param array<string, mixed> $schema Form schema.
 * @return array<int, array<string, mixed>> Array of field definitions that store data.
 */
function gorilla_forms_schema_to_columns(array $schema): array {
    $columns = [];

    if (!isset($schema['fields']) || !is_array($schema['fields'])) {
        return $columns;
    }

    foreach ($schema['fields'] as $field) {
        if (!isset($field['id'], $field['type'])) {
            continue;
        }
        if (gorilla_forms_is_layout_field($field['type'])) {
            continue;
        }
        $columns[] = $field;
    }

    return $columns;
}
