<?php
/**
 * Forms — CRUD operations for form management.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Create a new form.
 *
 * @param array<string, mixed> $data Form data.
 * @return int|WP_Error Form ID on success, WP_Error on failure.
 */
function gorilla_forms_create_form(array $data) {
    global $wpdb;

    $title = isset($data['title']) ? sanitize_text_field($data['title']) : '';
    if (empty($title)) {
        $title = __('Untitled Form', 'yakura-gorilla-forms');
    }

    $schema   = isset($data['schema']) ? $data['schema'] : gorilla_forms_default_schema($title);
    $settings = isset($data['settings']) ? $data['settings'] : [];
    $status   = isset($data['status']) ? sanitize_key($data['status']) : 'draft';

    if (!in_array($status, ['draft', 'published', 'archived'], true)) {
        $status = 'draft';
    }

    $slug = sanitize_title($title);
    $slug = gorilla_forms_unique_slug($slug);

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $result = $wpdb->insert(
        gorilla_forms_table('forms'),
        [
            'title'         => $title,
            'slug'          => $slug,
            'schema_data'   => wp_json_encode($schema),
            'settings_data' => wp_json_encode($settings),
            'status'        => $status,
            'version'       => 1,
            'entry_count'   => 0,
            'created_by'    => get_current_user_id(),
            'created_at'    => current_time('mysql', true),
            'updated_at'    => current_time('mysql', true),
        ],
        ['%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s']
    );

    if ($result === false) {
        return new WP_Error(
            'db_insert_failed',
            __('Failed to create form.', 'yakura-gorilla-forms'),
            ['status' => 500]
        );
    }

    $form_id = (int) $wpdb->insert_id;

    // Create the entry table for this form.
    $fields = isset($schema['fields']) ? $schema['fields'] : [];
    if (!empty($fields)) {
        gorilla_forms_create_entry_table($form_id, $fields);
    }

    /**
     * Fires after a form is created.
     *
     * @param int   $form_id Form ID.
     * @param array $data    Form data.
     */
    // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
    do_action('gorilla_forms/form/created', $form_id, $data);

    return $form_id;
}

/**
 * Get a single form by ID.
 *
 * @param int $id Form ID.
 * @return array<string, mixed>|null Form data or null if not found.
 */
function gorilla_forms_get_form(int $id) {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_forms WHERE id = %d", $id),
        ARRAY_A
    );

    if ($row === null) {
        return null;
    }

    return gorilla_forms_format_form_row($row);
}

/**
 * Get a list of forms.
 *
 * @param array<string, mixed> $args Query arguments.
 * @return array<string, mixed>
 */
function gorilla_forms_get_forms(array $args = []): array {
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

    $where  = ['1=1'];
    $values = [];

    // Status filter.
    if (!empty($args['status']) && $args['status'] !== 'all') {
        $where[]  = 'status = %s';
        $values[] = sanitize_key($args['status']);
    } else {
        // Exclude archived by default when showing 'all'.
        $where[] = "status != 'archived'";
    }

    // Search filter.
    if (!empty($args['search'])) {
        $where[]  = 'title LIKE %s';
        $values[] = '%' . $wpdb->esc_like(sanitize_text_field($args['search'])) . '%';
    }

    $where_sql = implode(' AND ', $where);

    // Sanitize orderby.
    $allowed_orderby = ['id', 'title', 'status', 'entry_count', 'created_at', 'updated_at'];
    $orderby         = in_array($args['orderby'], $allowed_orderby, true) ? $args['orderby'] : 'created_at';
    $order           = strtoupper($args['order']) === 'ASC' ? 'ASC' : 'DESC';
    $order_by_sql    = sanitize_sql_orderby($orderby . ' ' . $order);
    if ($order_by_sql === false || $order_by_sql === '') {
        $order_by_sql = 'created_at DESC';
    }

    // Count total.
    $count_base = "SELECT COUNT(*) FROM {$wpdb->prefix}gf_forms WHERE {$where_sql}";
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- WHERE fragments are assembled from fixed clauses with prepared placeholders only.
    $total = (int) $wpdb->get_var(!empty($values) ? $wpdb->prepare($count_base, ...$values) : $count_base);

    // Pagination.
    $per_page = max(1, min(100, (int) $args['per_page']));
    $page     = max(1, (int) $args['page']);
    $offset   = ($page - 1) * $per_page;

    // Query items.
    $query_base   = "SELECT * FROM {$wpdb->prefix}gf_forms WHERE {$where_sql} ORDER BY {$order_by_sql} LIMIT %d OFFSET %d";
    $query_values = array_merge($values, [$per_page, $offset]);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- WHERE fragments are assembled from fixed clauses with prepared placeholders only.
    $rows = $wpdb->get_results(
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $wpdb->prepare($query_base, ...$query_values),
        ARRAY_A
    );

    $items = [];
    if (is_array($rows)) {
        foreach ($rows as $row) {
            $items[] = gorilla_forms_format_form_row($row);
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
 * Update an existing form.
 *
 * @param int   $id   Form ID.
 * @param array<string, mixed> $data Fields to update.
 * @return bool|WP_Error True on success.
 */
function gorilla_forms_update_form(int $id, array $data) {
    global $wpdb;

    $form = gorilla_forms_get_form($id);
    if ($form === null) {
        return new WP_Error(
            'form_not_found',
            __('Form not found.', 'yakura-gorilla-forms'),
            ['status' => 404]
        );
    }

    $update = [];
    $format = [];

    if (isset($data['title'])) {
        $update['title'] = sanitize_text_field($data['title']);
        $format[]        = '%s';
    }

    if (isset($data['schema'])) {
        // Save a revision of the old schema.
        gorilla_forms_create_revision($id, $form);

        $update['schema_data'] = wp_json_encode($data['schema']);
        $format[]              = '%s';
        $update['version']     = $form['version'] + 1;
        $format[]              = '%d';

        // Alter entry table if fields changed.
        $new_fields = isset($data['schema']['fields']) ? $data['schema']['fields'] : [];
        if (!empty($new_fields)) {
            gorilla_forms_alter_entry_table($id, $new_fields);
        }
    }

    if (isset($data['settings'])) {
        $update['settings_data'] = wp_json_encode($data['settings']);
        $format[]                = '%s';
    }

    if (isset($data['status'])) {
        $new_status = sanitize_key($data['status']);
        if (in_array($new_status, ['draft', 'published', 'archived'], true)) {
            $update['status'] = $new_status;
            $format[]         = '%s';
        }
    }

    if (empty($update)) {
        return true;
    }

    $update['updated_at'] = current_time('mysql', true);
    $format[]             = '%s';

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $result = $wpdb->update(
        gorilla_forms_table('forms'),
        $update,
        ['id' => $id],
        $format,
        ['%d']
    );

    if ($result === false) {
        return new WP_Error(
            'db_update_failed',
            __('Failed to update form.', 'yakura-gorilla-forms'),
            ['status' => 500]
        );
    }

    /**
     * Fires after a form is updated.
     *
     * @param int   $id   Form ID.
     * @param array $data Updated data.
     * @param array $form Previous form state.
     */
    // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
    do_action('gorilla_forms/form/updated', $id, $data, $form);

    return true;
}

/**
 * Delete or archive a form.
 *
 * @param int  $id    Form ID.
 * @param bool $force True to permanently delete, false to archive.
 * @return bool True on success, false on failure.
 */
function gorilla_forms_delete_form(int $id, bool $force = false): bool {
    global $wpdb;

    $form = gorilla_forms_get_form($id);
    if ($form === null) {
        return false;
    }

    if ($force) {
        // Permanently delete form, revisions, and entry table.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete(gorilla_forms_table('forms'), ['id' => $id], ['%d']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete(gorilla_forms_table('form_revisions'), ['form_id' => $id], ['%d']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete(gorilla_forms_table('feeds'), ['form_id' => $id], ['%d']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete(gorilla_forms_table('entry_meta'), ['form_id' => $id], ['%d']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete(gorilla_forms_table('entry_notes'), ['form_id' => $id], ['%d']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete(gorilla_forms_table('entry_events'), ['form_id' => $id], ['%d']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete(gorilla_forms_table('notification_log'), ['form_id' => $id], ['%d']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete(gorilla_forms_table('drafts'), ['form_id' => $id], ['%d']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete(gorilla_forms_table('analytics'), ['form_id' => $id], ['%d']);

        // Drop entry table.
        $safe_id = absint($id);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query("DROP TABLE IF EXISTS `{$wpdb->prefix}gf_entries_{$safe_id}`");

        /** @param int $id Form ID. */
        // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
        do_action('gorilla_forms/form/deleted', $id);

        return true;
    }

    // Soft delete — archive.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $result = $wpdb->update(
        gorilla_forms_table('forms'),
        [
            'status'     => 'archived',
            'updated_at' => current_time('mysql', true),
        ],
        ['id' => $id],
        ['%s', '%s'],
        ['%d']
    );

    return $result !== false;
}

/**
 * Duplicate a form.
 *
 * @param int $id Source form ID.
 * @return int|WP_Error New form ID on success.
 */
function gorilla_forms_duplicate_form(int $id) {
    $form = gorilla_forms_get_form($id);
    if ($form === null) {
        return new WP_Error(
            'form_not_found',
            __('Form not found.', 'yakura-gorilla-forms'),
            ['status' => 404]
        );
    }

    return gorilla_forms_create_form([
        'title'    => sprintf(
            /* translators: %s: original form title */
            __('%s (Copy)', 'yakura-gorilla-forms'),
            $form['title']
        ),
        'schema'   => $form['schema'],
        'settings' => $form['settings'],
        'status'   => 'draft',
    ]);
}

/**
 * Get the count of forms by status.
 *
 * @param string $status Optional status filter.
 * @return int Count.
 */
function gorilla_forms_get_form_count(string $status = ''): int {
    global $wpdb;

    if (!empty($status)) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}gf_forms WHERE status = %s", $status)
        );
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}gf_forms WHERE status != 'archived'");
}

/**
 * Get form counts grouped by status.
 *
 * @return array<string, int> Status => count map.
 */
function gorilla_forms_get_form_counts(): array {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_results(
        "SELECT status, COUNT(*) as count FROM {$wpdb->prefix}gf_forms GROUP BY status",
        ARRAY_A
    );

    $counts = [
        'all'       => 0,
        'draft'     => 0,
        'published' => 0,
        'archived'  => 0,
    ];

    if (is_array($rows)) {
        foreach ($rows as $row) {
            $counts[$row['status']] = (int) $row['count'];
            if ($row['status'] !== 'archived') {
                $counts['all'] += (int) $row['count'];
            }
        }
    }

    return $counts;
}

// --- Internal helpers ---

/**
 * Create a revision for a form.
 *
 * @param int   $form_id Form ID.
 * @param array<string, mixed> $form Current form data.
 */
function gorilla_forms_create_revision(int $form_id, array $form): void {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->insert(
        gorilla_forms_table('form_revisions'),
        [
            'form_id'       => $form_id,
            'schema_data'   => wp_json_encode($form['schema']),
            'settings_data' => wp_json_encode($form['settings']),
            'version'       => $form['version'],
            'created_by'    => get_current_user_id(),
            'created_at'    => current_time('mysql', true),
        ],
        ['%d', '%s', '%s', '%d', '%d', '%s']
    );
}

/**
 * Generate a unique slug for a form.
 *
 * @param string $slug Base slug.
 * @return string Unique slug.
 */
function gorilla_forms_unique_slug(string $slug): string {
    global $wpdb;

    $original = $slug;
    $counter  = 1;

    while (true) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $exists = $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM {$wpdb->prefix}gf_forms WHERE slug = %s LIMIT 1", $slug)
        );
        if ($exists === null) {
            break;
        }
        ++$counter;
        $slug = $original . '-' . $counter;
    }

    return $slug;
}

/**
 * Format a raw database row into a form array.
 *
 * @param array<string, mixed> $row Raw database row.
 * @return array<string, mixed> Formatted form data.
 */
function gorilla_forms_format_form_row(array $row): array {
    $schema   = json_decode($row['schema_data'], true);
    $settings = json_decode($row['settings_data'], true);

    return [
        'id'          => (int) $row['id'],
        'title'       => $row['title'],
        'slug'        => $row['slug'],
        'schema'      => is_array($schema) ? $schema : [],
        'settings'    => is_array($settings) ? $settings : [],
        'status'      => $row['status'],
        'version'     => (int) $row['version'],
        'entry_count' => (int) $row['entry_count'],
        'created_by'  => (int) $row['created_by'],
        'created_at'  => $row['created_at'],
        'updated_at'  => $row['updated_at'],
    ];
}

/**
 * Generate the default schema for a new form.
 *
 * @param string $title Form title.
 * @return array<string, mixed> Default schema.
 */
function gorilla_forms_default_schema(string $title): array {
    return [
        'version'          => 1,
        'title'            => $title,
        'fields'           => [],
        'pages'            => [],
        'conditionalLogic' => [],
        'notifications'    => [
            [
                'id'       => 'notif_admin',
                'name'     => __('Admin Notification', 'yakura-gorilla-forms'),
                'channel'  => 'email',
                'to'       => '{admin_email}',
                'subject'  => sprintf(
                    /* translators: %s: form title */
                    __('New submission: %s', 'yakura-gorilla-forms'),
                    $title
                ),
                'body'     => '{all_fields}',
                'isActive' => true,
            ],
        ],
        'confirmations'    => [
            [
                'id'        => 'confirm_default',
                'name'      => __('Default', 'yakura-gorilla-forms'),
                'type'      => 'message',
                'message'   => __('Thank you for your submission.', 'yakura-gorilla-forms'),
                'isDefault' => true,
            ],
        ],
    ];
}

/**
 * Get revisions for a form.
 *
 * @return array<int, array<string, mixed>>
 */
function gorilla_forms_get_revisions(int $form_id): array {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_results(
        $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_form_revisions WHERE form_id = %d ORDER BY version DESC", $form_id),
        ARRAY_A
    );
    if (!is_array($rows)) {
        return [];
    }
    return array_map(function ($row) {
        return [
            'id'         => (int) $row['id'],
            'form_id'    => (int) $row['form_id'],
            'version'    => (int) $row['version'],
            'schema'     => json_decode($row['schema_data'], true) ?: [],
            'settings'   => json_decode($row['settings_data'], true) ?: [],
            'created_by' => (int) $row['created_by'],
            'created_at' => $row['created_at'],
        ];
    }, $rows);
}

/**
 * Restore a form to a specific revision.
 *
 * @return bool|WP_Error
 */
function gorilla_forms_restore_revision(int $form_id, int $revision_id) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rev = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_form_revisions WHERE id = %d AND form_id = %d", $revision_id, $form_id),
        ARRAY_A
    );
    if (!$rev) {
        return new WP_Error('revision_not_found', __('Revision not found.', 'yakura-gorilla-forms'), ['status' => 404]);
    }
    $schema   = json_decode($rev['schema_data'], true);
    $settings = json_decode($rev['settings_data'], true);
    return gorilla_forms_update_form($form_id, [
        'schema'   => $schema ?: [],
        'settings' => $settings ?: [],
    ]);
}
