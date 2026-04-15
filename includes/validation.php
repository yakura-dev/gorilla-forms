<?php
/**
 * Validation — server-side field validation.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Validate a single field value.
 *
 * @param mixed                $value Field value.
 * @param array<string, mixed> $field Field definition from schema.
 * @return true|string True if valid, error message string if not.
 */
function gorilla_forms_validate_field_value($value, array $field) {
    $type     = $field['type'] ?? 'text';
    $label    = $field['label'] ?? 'Field';
    $required = !empty($field['required']);

    // Required check
    if ($required) {
        if ($value === '' || $value === null) {
            /* translators: %s: field label */
            return sprintf(__('%s is required.', 'yakura-gorilla-forms'), $label);
        }
        if (is_array($value) && empty($value)) {
            /* translators: %s: field label */
            return sprintf(__('%s is required.', 'yakura-gorilla-forms'), $label);
        }
    }

    // Skip further validation if empty and not required
    if ($value === '' || $value === null) {
        return true;
    }

    // Type-specific validation
    switch ($type) {
        case 'email':
            if (!is_email($value)) {
                return __('Please enter a valid email address.', 'yakura-gorilla-forms');
            }
            break;

        case 'url':
            if (!filter_var($value, FILTER_VALIDATE_URL)) {
                return __('Please enter a valid URL.', 'yakura-gorilla-forms');
            }
            break;

        case 'number':
            if (!is_numeric($value)) {
                return __('Please enter a valid number.', 'yakura-gorilla-forms');
            }
            $num = (float) $value;
            if (isset($field['min']) && $field['min'] !== null && $num < (float) $field['min']) {
                /* translators: %s: minimum value */
                return sprintf(__('Must be at least %s.', 'yakura-gorilla-forms'), $field['min']);
            }
            if (isset($field['max']) && $field['max'] !== null && $num > (float) $field['max']) {
                /* translators: %s: maximum value */
                return sprintf(__('Must be at most %s.', 'yakura-gorilla-forms'), $field['max']);
            }
            break;

        case 'phone':
            $cleaned = preg_replace('/[\s\-().+]/', '', (string) $value);
            if (strlen($cleaned) < 7 || !ctype_digit($cleaned)) {
                return __('Please enter a valid phone number.', 'yakura-gorilla-forms');
            }
            break;

        case 'rating':
            if (!is_numeric($value)) {
                return __('Please select a rating.', 'yakura-gorilla-forms');
            }
            $count = isset($field['count']) ? (int) $field['count'] : 5;
            $num   = (float) $value;
            if ($num < 0 || $num > $count) {
                /* translators: %d: maximum rating value */
                return sprintf(__('Rating must be between 0 and %d.', 'yakura-gorilla-forms'), $count);
            }
            break;

        case 'nps':
            if (!is_numeric($value)) {
                return __('Please select a score.', 'yakura-gorilla-forms');
            }
            $num = (int) $value;
            if ($num < 0 || $num > 10) {
                return __('Score must be between 0 and 10.', 'yakura-gorilla-forms');
            }
            break;

        case 'slider':
            if (!is_numeric($value)) {
                return __('Please select a value.', 'yakura-gorilla-forms');
            }
            $num = (float) $value;
            $min = isset($field['min']) ? (float) $field['min'] : 0;
            $max = isset($field['max']) ? (float) $field['max'] : 100;
            if ($num < $min || $num > $max) {
                /* translators: %1$s: minimum value, %2$s: maximum value */
                return sprintf(__('Value must be between %1$s and %2$s.', 'yakura-gorilla-forms'), $min, $max);
            }
            break;

        case 'signature':
            if ($required && (empty($value) || !is_string($value))) {
                /* translators: %s: field label */
                return sprintf(__('%s is required.', 'yakura-gorilla-forms'), $label);
            }
            break;

        case 'matrix':
            if ($required && is_array($value)) {
                $rows = isset($field['matrixRows']) ? $field['matrixRows'] : [];
                foreach ($rows as $row) {
                    $rowVal = $row['value'] ?? '';
                    if (empty($value[$rowVal])) {
                        /* translators: %s: field label */
                        return sprintf(__('Please complete all rows in %s.', 'yakura-gorilla-forms'), $label);
                    }
                }
            }
            break;

        case 'ranking':
            if ($required && (!is_array($value) || empty($value))) {
                /* translators: %s: field label */
                return sprintf(__('%s is required.', 'yakura-gorilla-forms'), $label);
            }
            break;

        case 'repeater':
            if (is_array($value)) {
                $minRows = isset($field['minRows']) ? (int) $field['minRows'] : 0;
                $maxRows = isset($field['maxRows']) ? (int) $field['maxRows'] : 100;
                if (count($value) < $minRows) {
                    /* translators: %d: minimum number of rows */
                    return sprintf(__('At least %d rows are required.', 'yakura-gorilla-forms'), $minRows);
                }
                if (count($value) > $maxRows) {
                    /* translators: %d: maximum number of rows */
                    return sprintf(__('No more than %d rows are allowed.', 'yakura-gorilla-forms'), $maxRows);
                }
            }
            break;

        case 'quantity':
            if (!is_numeric($value)) {
                return __('Please enter a valid quantity.', 'yakura-gorilla-forms');
            }
            $num = (int) $value;
            $min = isset($field['min']) ? (int) $field['min'] : 1;
            $max = isset($field['max']) ? (int) $field['max'] : 99;
            if ($num < $min || $num > $max) {
                /* translators: %1$d: minimum quantity, %2$d: maximum quantity */
                return sprintf(__('Quantity must be between %1$d and %2$d.', 'yakura-gorilla-forms'), $min, $max);
            }
            break;

        case 'file_upload':
            // After server-side handling, value is an array of URL strings
            if (is_array($value)) {
                foreach ($value as $url) {
                    if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
                        return __('Invalid file upload value.', 'yakura-gorilla-forms');
                    }
                }
                $max_files = isset($field['maxFiles']) ? (int) $field['maxFiles'] : 1;
                if (count($value) > $max_files) {
                    /* translators: %d: maximum number of files */
                    return sprintf(__('No more than %d files are allowed.', 'yakura-gorilla-forms'), $max_files);
                }
            }
            break;
    }

    // Custom field type validation
    $custom_validate = gorilla_forms_get_custom_validate_callback($type);
    if ($custom_validate && is_callable($custom_validate)) {
        $result = call_user_func($custom_validate, $value, $field);
        if ($result !== true) {
            return $result;
        }
    }

    // Max length
    if (!empty($field['maxLength']) && is_string($value)) {
        if (mb_strlen($value) > (int) $field['maxLength']) {
            /* translators: %d: max character count */
            return sprintf(__('Must be %d characters or fewer.', 'yakura-gorilla-forms'), $field['maxLength']);
        }
    }

    return true;
}

/**
 * Sanitize a field value based on type.
 *
 * @param mixed  $value Raw value.
 * @param string $type  Field type.
 * @return mixed Sanitized value.
 */
/**
 * Recursively sanitize array values.
 *
 * @param array<int|string, mixed> $arr   Input array.
 * @param int                      $depth Current depth.
 * @return array<int|string, mixed>
 */
function gorilla_forms_sanitize_array_recursive(array $arr, int $depth = 0): array {
    if ($depth > 10) {
        return []; // Prevent excessive nesting
    }
    $out = [];
    foreach ($arr as $key => $value) {
        $safe_key = is_int($key) ? $key : sanitize_text_field((string) $key);
        if (is_array($value)) {
            $out[$safe_key] = gorilla_forms_sanitize_array_recursive($value, $depth + 1);
        } elseif (is_bool($value)) {
            $out[$safe_key] = $value;
        } elseif (is_numeric($value)) {
            $out[$safe_key] = $value;
        } elseif (is_string($value)) {
            $out[$safe_key] = sanitize_text_field($value);
        } else {
            $out[$safe_key] = '';
        }
    }
    return $out;
}

/**
 * @param mixed  $value Raw value.
 * @param string $type  Field type.
 * @return mixed
 */
function gorilla_forms_sanitize_field_value($value, string $type) {
    // Custom sanitize callback takes precedence
    $custom_sanitize = gorilla_forms_get_custom_sanitize_callback($type);
    if ($custom_sanitize && is_callable($custom_sanitize)) {
        return call_user_func($custom_sanitize, $value, $type);
    }

    switch ($type) {
        case 'text':
        case 'phone':
        case 'hidden':
            return sanitize_text_field((string) $value);

        case 'email':
            return sanitize_email((string) $value);

        case 'url':
            return esc_url_raw((string) $value);

        case 'textarea':
            return sanitize_textarea_field((string) $value);

        case 'number':
            return is_numeric($value) ? (float) $value : '';

        case 'toggle':
            return (bool) $value;

        case 'select':
        case 'radio':
            return sanitize_text_field((string) $value);

        case 'checkbox':
            if (is_array($value)) {
                return array_map('sanitize_text_field', $value);
            }
            return [];

        case 'date':
            // Validate date format Y-m-d
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value)) {
                return (string) $value;
            }
            return '';

        case 'time':
            if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', (string) $value)) {
                return (string) $value;
            }
            return '';

        case 'name':
        case 'address':
            if (is_array($value)) {
                return array_map('sanitize_text_field', $value);
            }
            return [];

        case 'rating':
        case 'nps':
            return is_numeric($value) ? (int) $value : 0;

        case 'slider':
            return is_numeric($value) ? (float) $value : 0;

        case 'quantity':
            return is_numeric($value) ? (int) $value : 1;

        case 'signature':
            // Data URL — allow only safe raster image MIME types with valid base64 structure
            if (is_string($value) && preg_match('#^data:image/(png|jpeg|jpg|gif|webp);base64,[A-Za-z0-9+/\r\n]+=*$#', $value)) {
                return $value;
            }
            return '';

        case 'rich_text':
            return wp_kses_post((string) $value);

        case 'file_upload':
            // After server-side handling, value is an array of URL strings
            if (is_array($value)) {
                return array_map('esc_url_raw', array_filter($value, 'is_string'));
            }
            // A single URL string (legacy or fallback)
            if (is_string($value) && $value !== '') {
                return esc_url_raw($value);
            }
            return [];

        case 'matrix':
        case 'ranking':
        case 'repeater':
        case 'product':
        case 'coupon':
        case 'total':
        case 'likert':
        case 'user_registration':
            // JSON-serializable arrays — sanitize recursively
            if (is_array($value)) {
                return gorilla_forms_sanitize_array_recursive($value);
            }
            if (is_string($value)) {
                $decoded = json_decode($value, true);
                return is_array($decoded) ? gorilla_forms_sanitize_array_recursive($decoded) : [];
            }
            return [];

        default:
            if (is_string($value)) {
                return sanitize_text_field($value);
            }
            return $value;
    }
}
