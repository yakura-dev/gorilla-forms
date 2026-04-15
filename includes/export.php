<?php
/**
 * Export — CSV entry export and JSON form export/import.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Export form entries as CSV.
 *
 * @param int                  $form_id Form ID.
 * @param array<string, mixed> $args    Filters.
 */
function gorilla_forms_export_entries_csv(int $form_id, array $args = []): void {
    $form = gorilla_forms_get_form($form_id);
    if ($form === null) {
        wp_die(esc_html__('Form not found.', 'yakura-gorilla-forms'));
    }

    $schema_fields = isset($form['schema']['fields']) ? $form['schema']['fields'] : [];

    // Build column headers from schema
    $headers   = ['Entry ID', 'Date', 'Status', 'IP Address'];
    $field_ids = [];
    foreach ($schema_fields as $field) {
        if (!isset($field['id'], $field['type'])) {
            continue;
        }
        if (gorilla_forms_is_layout_field($field['type'])) {
            continue;
        }
        $headers[]   = $field['label'] ?? $field['id'];
        $field_ids[] = $field['id'];
    }

    // Stream CSV
    $filename = sanitize_file_name($form['slug'] . '-entries-' . gmdate('Y-m-d')) . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    if ($output === false) {
        return;
    }
    /** @var array<int, string> $headers */
    fputcsv($output, $headers);

    // Get all entries (paginated fetching for large datasets)
    $page     = 1;
    $per_page = 100;

    do {
        $result = gorilla_forms_get_entries($form_id, [
            'status'   => isset($args['status']) ? $args['status'] : '',
            'per_page' => $per_page,
            'page'     => $page,
            'orderby'  => 'created_at',
            'order'    => 'ASC',
        ]);

        foreach ($result['items'] as $entry) {
            $row = [
                $entry['id'],
                $entry['created_at'],
                $entry['status'],
                $entry['ip_address'],
            ];

            foreach ($field_ids as $fid) {
                $value = isset($entry['fields'][$fid]) ? $entry['fields'][$fid] : '';
                if (is_array($value)) {
                    $cell = implode(', ', array_map('strval', $value));
                } else {
                    $cell = (string) $value;
                }
                // Prevent CSV injection: prefix dangerous characters with a single quote
                // Also check after trimming whitespace to catch " =CMD" patterns
                $trimmed = ltrim($cell);
                if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    $cell = "'" . $cell;
                }
                $row[] = $cell;
            }

            /** @var array<int, string|int|float|bool|null> $row */
            fputcsv($output, $row);
        }

        ++$page;
    } while ($page <= $result['total_pages']);

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Using PHP streams for CSV export.
    fclose($output);
    exit;
}

/**
 * Export a form as JSON.
 *
 * @param int $form_id Form ID.
 * @return array<string, mixed> Form data for export.
 */
function gorilla_forms_export_form_json(int $form_id): array {
    $form = gorilla_forms_get_form($form_id);
    if ($form === null) {
        return [];
    }

    return [
        'export_version' => '1.0',
        'plugin_version' => GORILLA_FORMS_VERSION,
        'exported_at'    => gmdate('Y-m-d H:i:s'),
        'form'           => [
            'title'    => $form['title'],
            'schema'   => $form['schema'],
            'settings' => $form['settings'],
            'status'   => $form['status'],
        ],
    ];
}

/**
 * Import a form from JSON export data.
 *
 * @param array<string, mixed> $data Import data.
 * @return int|WP_Error Form ID on success.
 */
function gorilla_forms_import_form_json(array $data) {
    if (!isset($data['form'])) {
        return new WP_Error('invalid_import', __('Invalid import data.', 'yakura-gorilla-forms'), ['status' => 400]);
    }

    $form_data = $data['form'];
    $schema    = isset($form_data['schema']) ? $form_data['schema'] : [];

    // Validate and sanitize the imported schema the same way REST create/update does
    if (!empty($schema)) {
        if (!is_array($schema)) {
            return new WP_Error('invalid_schema', __('Imported schema must be an object.', 'yakura-gorilla-forms'), ['status' => 400]);
        }
        $validation = gorilla_forms_validate_schema($schema);
        if (is_wp_error($validation)) {
            return $validation;
        }
        $schema = gorilla_forms_sanitize_schema($schema);
    }

    return gorilla_forms_create_form([
        'title'    => isset($form_data['title']) ? $form_data['title'] : __('Imported Form', 'yakura-gorilla-forms'),
        'schema'   => $schema,
        'settings' => isset($form_data['settings']) ? $form_data['settings'] : [],
        'status'   => 'draft',
    ]);
}
