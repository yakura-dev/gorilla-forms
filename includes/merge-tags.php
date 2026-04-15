<?php
/**
 * Merge Tags — replace placeholders with dynamic values.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Process merge tags in a string.
 *
 * Supported tags:
 *   {field_id}          — Field value by ID
 *   {field_id:part}     — Sub-part of a multi-part field (e.g. {field_name:first})
 *   {admin_email}       — WordPress admin email
 *   {site_name}         — Site name
 *   {site_url}          — Site URL
 *   {entry:id}          — Entry ID
 *   {entry:created_at}  — Entry creation date
 *   {entry:ip}          — Submitter IP
 *   {form:title}        — Form title
 *   {form:id}           — Form ID
 *   {all_fields}        — HTML table of all field values
 *
 * @param string               $text  Text containing merge tags.
 * @param array<string, mixed> $entry Entry data.
 * @param array<string, mixed> $form  Form data.
 * @return string Processed text.
 */
function gorilla_forms_process_merge_tags(string $text, array $entry, array $form): string {
    // System tags
    $text = str_replace('{admin_email}', get_option('admin_email', ''), $text);
    $text = str_replace('{site_name}', get_bloginfo('name'), $text);
    $text = str_replace('{site_url}', home_url(), $text);

    // Entry tags
    $text = str_replace('{entry:id}', isset($entry['id']) ? (string) $entry['id'] : '', $text);
    $text = str_replace('{entry:created_at}', isset($entry['created_at']) ? $entry['created_at'] : '', $text);
    $text = str_replace('{entry:ip}', isset($entry['ip_address']) ? $entry['ip_address'] : '', $text);

    // Form tags
    $text = str_replace('{form:title}', isset($form['title']) ? $form['title'] : '', $text);
    $text = str_replace('{form:id}', isset($form['id']) ? (string) $form['id'] : '', $text);

    // {all_fields} — generate an HTML table of all field values
    if (strpos($text, '{all_fields}') !== false) {
        $text = str_replace('{all_fields}', gorilla_forms_render_all_fields($entry, $form), $text);
    }

    // Field tags — {field_id} and {field_id:part}
    $fields        = isset($entry['fields']) ? $entry['fields'] : [];
    $schema_fields = isset($form['schema']['fields']) ? $form['schema']['fields'] : [];

    /** @var string $text */
    $text = preg_replace_callback('/\{([a-z0-9_]+)(?::([a-z0-9_]+))?\}/', function ($matches) use ($fields) {
        $field_id = $matches[1];
        $part     = isset($matches[2]) ? $matches[2] : null;

        if (!isset($fields[$field_id])) {
            return $matches[0]; // Leave unmatched tags as-is
        }

        $value = $fields[$field_id];

        // Sub-part for multi-part fields (name, address)
        if ($part !== null && is_array($value)) {
            return isset($value[$part]) ? (string) $value[$part] : '';
        }

        // Array values (checkbox, etc.)
        if (is_array($value)) {
            return implode(', ', array_map('strval', $value));
        }

        return (string) $value;
    }, $text);

    return $text;
}

/**
 * Render all fields as an HTML table.
 *
 * @param array<string, mixed> $entry Entry data.
 * @param array<string, mixed> $form  Form data.
 * @return string HTML table.
 */
function gorilla_forms_render_all_fields(array $entry, array $form): string {
    $fields        = isset($entry['fields']) ? $entry['fields'] : [];
    $schema_fields = isset($form['schema']['fields']) ? $form['schema']['fields'] : [];

    if (empty($fields)) {
        return '';
    }

    $rows = '';
    foreach ($schema_fields as $field) {
        if (!isset($field['id'], $field['type'])) {
            continue;
        }
        if (gorilla_forms_is_layout_field($field['type'])) {
            continue;
        }

        // Exclude hidden fields from {all_fields} — they contain internal/admin data
        if ($field['type'] === 'hidden') {
            continue;
        }

        $field_id = $field['id'];
        $label    = isset($field['label']) ? esc_html($field['label']) : $field_id;
        $value    = isset($fields[$field_id]) ? $fields[$field_id] : '';

        if (is_array($value)) {
            // Multi-part fields (name, address)
            if (isset($value[0])) {
                $display = esc_html(implode(', ', $value));
            } else {
                $display = esc_html(implode(' ', array_filter($value)));
            }
        } else {
            $display = esc_html((string) $value);
        }

        if ($display === '') {
            $display = '&mdash;';
        }

        $rows .= "<tr><td style=\"padding:8px 12px;border-bottom:1px solid #eee;font-weight:600;vertical-align:top;width:35%\">{$label}</td><td style=\"padding:8px 12px;border-bottom:1px solid #eee\">{$display}</td></tr>";
    }

    return "<table style=\"width:100%;border-collapse:collapse;font-family:sans-serif;font-size:14px\">{$rows}</table>";
}
