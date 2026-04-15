<?php
/**
 * Entries — CRUD operations for form submissions.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Create a new entry.
 *
 * @param int                  $form_id      Form ID.
 * @param array<string, mixed> $field_values Sanitized field values.
 * @param array<string, mixed> $meta         Additional metadata and write options.
 * @return int|WP_Error Entry ID on success.
 */
function gorilla_forms_create_entry(int $form_id, array $field_values, array $meta = []) {
    global $wpdb;

    $entry_table_name = gorilla_forms_entry_table($form_id);
    $reserved_columns = gorilla_forms_get_reserved_entry_columns();

    // Verify table exists
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $entry_table_name));
    if ($exists !== $entry_table_name) {
        // Try to create it
        $form = gorilla_forms_get_form($form_id);
        if ($form === null) {
            return new WP_Error('form_not_found', __('Form not found.', 'yakura-gorilla-forms'), ['status' => 404]);
        }
        $fields = isset($form['schema']['fields']) ? $form['schema']['fields'] : [];
        gorilla_forms_create_entry_table($form_id, $fields);
    }

    $data = [
        'status'     => isset($meta['status']) ? sanitize_key($meta['status']) : 'active',
        'is_read'    => 0,
        'is_starred' => 0,
        'ip_address' => isset($meta['ip']) ? sanitize_text_field($meta['ip']) : '',
        'user_agent' => isset($meta['user_agent']) ? sanitize_text_field(substr($meta['user_agent'], 0, 500)) : '',
        'user_id'    => get_current_user_id(),
        'source_url' => isset($meta['source_url']) ? esc_url_raw($meta['source_url']) : '',
        'created_at' => current_time('mysql', true),
        'updated_at' => current_time('mysql', true),
    ];

    // Add field values as columns
    foreach ($field_values as $field_id => $value) {
        $col = sanitize_key($field_id);
        if ($col === '' || in_array($col, $reserved_columns, true)) {
            continue;
        }
        if (is_array($value)) {
            $data[$col] = wp_json_encode($value);
        } else {
            $data[$col] = $value;
        }
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $result = $wpdb->insert(gorilla_forms_entry_table($form_id), $data);

    if ($result === false) {
        return new WP_Error('db_insert_failed', __('Failed to create entry.', 'yakura-gorilla-forms'), ['status' => 500]);
    }

    $entry_id = (int) $wpdb->insert_id;

    // Increment form entry count
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare("UPDATE {$wpdb->prefix}gf_forms SET entry_count = entry_count + 1 WHERE id = %d", $form_id)
    );

    // Log event
    gorilla_forms_log_entry_event($form_id, $entry_id, 'created');

    // Fetch the form for context in hooks
    $form_data = gorilla_forms_get_form($form_id);

    if (!array_key_exists('fire_after_save_hooks', $meta) || $meta['fire_after_save_hooks']) {
        gorilla_forms_fire_entry_after_save_hooks($form_id, $entry_id, $field_values, $form_data);
    }

    return $entry_id;
}

/**
 * Fire the standard post-save hooks for a stored entry.
 *
 * @param int                         $form_id      Form ID.
 * @param int                         $entry_id     Entry ID.
 * @param array<string, mixed>        $field_values Stored field values.
 * @param array<string, mixed>|null   $form_data    Form context.
 * @return void
 */
function gorilla_forms_fire_entry_after_save_hooks(int $form_id, int $entry_id, array $field_values, ?array $form_data = null): void {
    if ($form_data === null) {
        $form_data = gorilla_forms_get_form($form_id);
    }

    /**
     * Fires after an entry is created.
     *
     * @param int   $form_id      Form ID.
     * @param int   $entry_id     Entry ID.
     * @param array<string, mixed> $field_values Field values.
     * @param array<string, mixed>|null $form_data Full form data.
     */
    // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
    do_action('gorilla_forms/entry/after_save', $form_id, $entry_id, $field_values, $form_data);
}

/**
 * Get a single entry.
 *
 * @param int $form_id  Form ID.
 * @param int $entry_id Entry ID.
 * @return array<string, mixed>|null Entry data or null.
 */
function gorilla_forms_get_entry(int $form_id, int $entry_id) {
    global $wpdb;

    $safe_form_id = absint($form_id);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM `{$wpdb->prefix}gf_entries_{$safe_form_id}` WHERE id = %d", $entry_id), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        ARRAY_A
    );

    if ($row === null) {
        return null;
    }

    return gorilla_forms_format_entry_row($row, $form_id);
}

/**
 * Get entries for a form with pagination, search, and filtering.
 *
 * @param int                  $form_id Form ID.
 * @param array<string, mixed> $args    Query arguments.
 * @return array<string, mixed>
 */
function gorilla_forms_get_entries(int $form_id, array $args = []): array {
    global $wpdb;

    $defaults = [
        'status'   => '',
        'search'   => '',
        'per_page' => 20,
        'page'     => 1,
        'orderby'  => 'created_at',
        'order'    => 'DESC',
    ];
    $args     = array_merge($defaults, $args);

    $entry_table_name = gorilla_forms_entry_table($form_id);

    // Check table exists
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $entry_table_name));
    if ($exists !== $entry_table_name) {
        return ['items' => [], 'total' => 0, 'total_pages' => 0, 'page' => 1, 'per_page' => 20];
    }

    $where  = ['1=1'];
    $values = [];

    if (!empty($args['status'])) {
        $where[]  = 'status = %s';
        $values[] = sanitize_key($args['status']);
    } else {
        $where[] = "status != 'trash'";
    }

    // Filter by user_id (used by public entries endpoint for own_only)
    if (isset($args['user_id'])) {
        $where[]  = 'user_id = %d';
        $values[] = (int) $args['user_id'];
    }

    $where_sql = implode(' AND ', $where);

    // Sanitize orderby
    $allowed_orderby = ['id', 'status', 'created_at', 'updated_at', 'is_starred'];
    $orderby         = in_array($args['orderby'], $allowed_orderby, true) ? $args['orderby'] : 'created_at';
    $order           = strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';
    $order_by_sql    = sanitize_sql_orderby($orderby . ' ' . $order);
    if ($order_by_sql === false || $order_by_sql === '') {
        $order_by_sql = 'created_at DESC';
    }

    // Count
    $safe_fid   = absint($form_id);
    $count_base = "SELECT COUNT(*) FROM `{$wpdb->prefix}gf_entries_{$safe_fid}` WHERE {$where_sql}";
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- WHERE fragments are assembled from fixed clauses with prepared placeholders only.
    $total = (int) $wpdb->get_var(!empty($values) ? $wpdb->prepare($count_base, ...$values) : $count_base);

    // Pagination
    $per_page = max(1, min(100, (int) $args['per_page']));
    $page     = max(1, (int) $args['page']);
    $offset   = ($page - 1) * $per_page;

    // Query
    $query_base   = "SELECT * FROM `{$wpdb->prefix}gf_entries_{$safe_fid}` WHERE {$where_sql} ORDER BY {$order_by_sql} LIMIT %d OFFSET %d";
    $query_values = array_merge($values, [$per_page, $offset]);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- WHERE fragments are assembled from fixed clauses with prepared placeholders only.
    $rows = $wpdb->get_results(
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->prepare($query_base, ...$query_values),
        ARRAY_A
    );

    $items = [];
    if (is_array($rows)) {
        foreach ($rows as $row) {
            $items[] = gorilla_forms_format_entry_row($row, $form_id);
        }
    }

    return [
        'items'       => $items,
        'total'       => $total,
        'total_pages' => (int) ceil($total / $per_page),
        'page'        => $page,
        'per_page'    => $per_page,
    ];
}

/**
 * Update an entry.
 *
 * @param int                  $form_id  Form ID.
 * @param int                  $entry_id Entry ID.
 * @param array<string, mixed> $data     Fields to update.
 * @return bool|WP_Error True on success.
 */
function gorilla_forms_update_entry(int $form_id, int $entry_id, array $data) {
    global $wpdb;

    $data['updated_at'] = current_time('mysql', true);

    // JSON-encode array values so they are stored correctly (matches create path).
    foreach ($data as $key => $value) {
        if (is_array($value)) {
            $data[$key] = wp_json_encode($value);
        }
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $result = $wpdb->update(gorilla_forms_entry_table($form_id), $data, ['id' => $entry_id]);

    if ($result === false) {
        return new WP_Error('db_update_failed', __('Failed to update entry.', 'yakura-gorilla-forms'), ['status' => 500]);
    }

    gorilla_forms_log_entry_event($form_id, $entry_id, 'updated');

    return true;
}

/**
 * Delete or trash an entry.
 *
 * @param int  $form_id  Form ID.
 * @param int  $entry_id Entry ID.
 * @param bool $force    Permanently delete.
 * @return bool True on success.
 */
function gorilla_forms_delete_entry(int $form_id, int $entry_id, bool $force = false): bool {
    global $wpdb;

    if ($force) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $result = $wpdb->delete(gorilla_forms_entry_table($form_id), ['id' => $entry_id], ['%d']);
        if ($result) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->delete(gorilla_forms_table('entry_meta'), ['entry_id' => $entry_id, 'form_id' => $form_id]);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->delete(gorilla_forms_table('entry_notes'), ['entry_id' => $entry_id, 'form_id' => $form_id]);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->delete(gorilla_forms_table('entry_events'), ['entry_id' => $entry_id, 'form_id' => $form_id]);

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query(
                $wpdb->prepare("UPDATE {$wpdb->prefix}gf_forms SET entry_count = GREATEST(entry_count - 1, 0) WHERE id = %d", $form_id)
            );
        }
        return $result !== false;
    }

    // Soft delete — trash
    return gorilla_forms_update_entry($form_id, $entry_id, ['status' => 'trash']) === true;
}

/**
 * Star/unstar an entry.
 */
function gorilla_forms_star_entry(int $form_id, int $entry_id, bool $starred): bool {
    return gorilla_forms_update_entry($form_id, $entry_id, ['is_starred' => $starred ? 1 : 0]) === true;
}

/**
 * Mark entry as read.
 */
function gorilla_forms_mark_entry_read(int $form_id, int $entry_id): bool {
    return gorilla_forms_update_entry($form_id, $entry_id, ['is_read' => 1]) === true;
}

/**
 * Log an entry event.
 *
 * @param int                  $form_id    Form ID.
 * @param int                  $entry_id   Entry ID.
 * @param string               $event_type Event type.
 * @param array<string, mixed> $data       Event data.
 */
function gorilla_forms_log_entry_event(int $form_id, int $entry_id, string $event_type, array $data = []): void {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->insert(
        gorilla_forms_table('entry_events'),
        [
            'entry_id'   => $entry_id,
            'form_id'    => $form_id,
            'event_type' => $event_type,
            'event_data' => !empty($data) ? wp_json_encode($data) : null,
            'user_id'    => get_current_user_id(),
            'created_at' => current_time('mysql', true),
        ]
    );
}

/**
 * Format a raw entry row.
 *
 * @param array<string, mixed> $row     Raw DB row.
 * @param int                  $form_id Form ID.
 * @return array<string, mixed>
 */
function gorilla_forms_format_entry_row(array $row, int $form_id): array {
    // System columns
    $system_cols = gorilla_forms_get_reserved_entry_columns();

    $entry = [
        'id'               => (int) $row['id'],
        'form_id'          => $form_id,
        'status'           => $row['status'],
        'is_read'          => (bool) $row['is_read'],
        'is_starred'       => (bool) $row['is_starred'],
        'ip_address'       => $row['ip_address'] ?? '',
        'user_agent'       => $row['user_agent'] ?? '',
        'user_id'          => (int) ($row['user_id'] ?? 0),
        'source_url'       => $row['source_url'] ?? '',
        'payment_status'   => $row['payment_status'] ?? '',
        'payment_amount'   => $row['payment_amount'] ?? '',
        'payment_currency' => $row['payment_currency'] ?? '',
        'transaction_id'   => $row['transaction_id'] ?? '',
        'created_at'       => $row['created_at'] ?? '',
        'updated_at'       => $row['updated_at'] ?? '',
        'fields'           => [],
    ];

    // Extract field values (non-system columns)
    foreach ($row as $key => $value) {
        if (!in_array($key, $system_cols, true)) {
            // Try to decode JSON values (checkbox, name, address, files)
            // Only use decoded value when it's an array — scalar JSON decodes (e.g. "42" → 42) corrupt types
            $decoded               = json_decode((string) $value, true);
            $entry['fields'][$key] = (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : $value;
        }
    }

    return $entry;
}
