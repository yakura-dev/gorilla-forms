<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Detect available migration sources.
 *
 * @return array<int, array<string, mixed>>
 */
function gorilla_forms_get_migration_sources(): array {
    global $wpdb;
    $sources = [];

    // Gravity Forms
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}gf_form'") !== null) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $count     = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}gf_form WHERE is_trash = 0");
        $sources[] = ['id' => 'gravity_forms', 'name' => 'Gravity Forms', 'forms' => $count, 'detected' => true];
    }

    // WPForms
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpforms_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'wpforms' AND post_status = 'publish'");
    if ($wpforms_count > 0) {
        $sources[] = ['id' => 'wpforms', 'name' => 'WPForms', 'forms' => $wpforms_count, 'detected' => true];
    }

    // Ninja Forms
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}nf3_forms'") !== null) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $count     = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}nf3_forms");
        $sources[] = ['id' => 'ninja_forms', 'name' => 'Ninja Forms', 'forms' => $count, 'detected' => true];
    }

    // Contact Form 7
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $cf7_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'wpcf7_contact_form' AND post_status = 'publish'");
    if ($cf7_count > 0) {
        $sources[] = ['id' => 'cf7', 'name' => 'Contact Form 7', 'forms' => $cf7_count, 'detected' => true];
    }

    return $sources;
}

/**
 * Get forms from a migration source.
 *
 * @return array<int, array<string, mixed>>
 */
function gorilla_forms_get_source_forms(string $source): array {
    global $wpdb;

    switch ($source) {
        case 'gravity_forms':
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results("SELECT id, title, date_created FROM {$wpdb->prefix}gf_form WHERE is_trash = 0 ORDER BY id DESC", ARRAY_A);
            return array_map(function ($r) {
                return ['id' => (int) $r['id'], 'title' => $r['title'], 'created_at' => $r['date_created']];
            }, $rows ?: []);

        case 'wpforms':
            $posts = get_posts(['post_type' => 'wpforms', 'post_status' => 'publish', 'numberposts' => 100]);
            return array_map(function ($p) {
                return ['id' => $p->ID, 'title' => $p->post_title, 'created_at' => $p->post_date];
            }, $posts);

        case 'ninja_forms':
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results("SELECT id, title, created_at FROM {$wpdb->prefix}nf3_forms ORDER BY id DESC", ARRAY_A);
            return array_map(function ($r) {
                return ['id' => (int) $r['id'], 'title' => $r['title'], 'created_at' => $r['created_at']];
            }, $rows ?: []);

        case 'cf7':
            $posts = get_posts(['post_type' => 'wpcf7_contact_form', 'post_status' => 'publish', 'numberposts' => 100]);
            return array_map(function ($p) {
                return ['id' => $p->ID, 'title' => $p->post_title, 'created_at' => $p->post_date];
            }, $posts);
    }

    return [];
}

/**
 * Migrate a form from a source.
 */
function gorilla_forms_migrate_form(string $source, int $source_form_id): int|WP_Error {
    switch ($source) {
        case 'gravity_forms':
            return gorilla_forms_migrate_gf_form($source_form_id);
        case 'wpforms':
            return gorilla_forms_migrate_wpforms_form($source_form_id);
        case 'ninja_forms':
            return gorilla_forms_migrate_nf_form($source_form_id);
        case 'cf7':
            return gorilla_forms_migrate_cf7_form($source_form_id);
    }
    return new WP_Error('unknown_source', 'Unknown migration source.');
}

// ── Gravity Forms ──

function gorilla_forms_migrate_gf_form(int $gf_form_id): int|WP_Error {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $gf_form = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_form WHERE id = %d", $gf_form_id), ARRAY_A);
    if (!$gf_form) {
        return new WP_Error('not_found', 'GF form not found.');
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $gf_meta   = $wpdb->get_var($wpdb->prepare("SELECT display_meta FROM {$wpdb->prefix}gf_form_meta WHERE form_id = %d", $gf_form_id));
    $gf_schema = $gf_meta ? maybe_unserialize($gf_meta) : [];
    if (!is_array($gf_schema)) {
        /** @var array<string, mixed> $gf_schema */
        $gf_schema = json_decode((string) $gf_meta, true) ?: [];
    }

    $gf_fields = $gf_schema['fields'] ?? [];
    $ff_fields = [];

    $type_map = [
        'text'        => 'text',
        'textarea'    => 'textarea',
        'select'      => 'select',
        'multiselect' => 'select',
        'number'      => 'number',
        'email'       => 'email',
        'phone'       => 'phone',
        'website'     => 'url',
        'name'        => 'name',
        'address'     => 'address',
        'date'        => 'date',
        'time'        => 'time',
        'fileupload'  => 'file_upload',
        'hidden'      => 'hidden',
        'html'        => 'html',
        'section'     => 'section',
        'page'        => 'page_break',
        'radio'       => 'radio',
        'checkbox'    => 'checkbox',
        'consent'     => 'toggle',
    ];

    foreach ($gf_fields as $gf_field) {
        $gf_type  = $gf_field['type'] ?? 'text';
        $ff_type  = $type_map[$gf_type] ?? 'text';
        $ff_field = [
            'id'       => gorilla_forms_generate_field_id(),
            'type'     => $ff_type,
            'label'    => $gf_field['label'] ?? 'Field',
            'required' => !empty($gf_field['isRequired']),
        ];
        if (!empty($gf_field['placeholder'])) {
            $ff_field['placeholder'] = $gf_field['placeholder'];
        }
        if (!empty($gf_field['description'])) {
            $ff_field['description'] = $gf_field['description'];
        }

        // Map options for select/radio/checkbox
        if (in_array($ff_type, ['select', 'radio', 'checkbox'], true) && !empty($gf_field['choices'])) {
            $ff_field['options'] = array_map(function ($c) {
                return ['label' => $c['text'] ?? '', 'value' => $c['value'] ?? ''];
            }, $gf_field['choices']);
        }

        $ff_fields[] = $ff_field;
    }

    $ff_schema           = gorilla_forms_default_schema($gf_form['title']);
    $ff_schema['fields'] = $ff_fields;

    return gorilla_forms_create_form([
        'title'  => $gf_form['title'] . ' (Migrated)',
        'schema' => $ff_schema,
        'status' => 'draft',
    ]);
}

// ── WPForms ──

function gorilla_forms_migrate_wpforms_form(int $wpf_id): int|WP_Error {
    $post = get_post($wpf_id);
    if (!$post) {
        return new WP_Error('not_found', 'WPForms form not found.');
    }

    $form_data = json_decode($post->post_content, true);
    if (!is_array($form_data)) {
        return new WP_Error('invalid_data', 'Invalid WPForms data.');
    }

    $wpf_fields = $form_data['fields'] ?? [];
    $ff_fields  = [];

    $type_map = [
        'text'        => 'text',
        'textarea'    => 'textarea',
        'select'      => 'select',
        'number'      => 'number',
        'email'       => 'email',
        'phone'       => 'phone',
        'url'         => 'url',
        'name'        => 'name',
        'address'     => 'address',
        'date-time'   => 'date',
        'file-upload' => 'file_upload',
        'hidden'      => 'hidden',
        'html'        => 'html',
        'divider'     => 'section',
        'pagebreak'   => 'page_break',
        'radio'       => 'radio',
        'checkbox'    => 'checkbox',
    ];

    foreach ($wpf_fields as $wpf_field) {
        $wpf_type = $wpf_field['type'] ?? 'text';
        $ff_type  = $type_map[$wpf_type] ?? 'text';
        $ff_field = [
            'id'       => gorilla_forms_generate_field_id(),
            'type'     => $ff_type,
            'label'    => $wpf_field['label'] ?? 'Field',
            'required' => !empty($wpf_field['required']),
        ];
        if (!empty($wpf_field['placeholder'])) {
            $ff_field['placeholder'] = $wpf_field['placeholder'];
        }

        if (in_array($ff_type, ['select', 'radio', 'checkbox'], true) && !empty($wpf_field['choices'])) {
            $ff_field['options'] = array_values(array_map(function ($c) {
                return ['label' => $c['label'] ?? '', 'value' => $c['value'] ?? $c['label'] ?? ''];
            }, $wpf_field['choices']));
        }

        $ff_fields[] = $ff_field;
    }

    $title               = $form_data['settings']['form_title'] ?? $post->post_title;
    $ff_schema           = gorilla_forms_default_schema($title);
    $ff_schema['fields'] = $ff_fields;

    return gorilla_forms_create_form([
        'title'  => $title . ' (Migrated)',
        'schema' => $ff_schema,
        'status' => 'draft',
    ]);
}

// ── Ninja Forms ──

function gorilla_forms_migrate_nf_form(int $nf_id): int|WP_Error {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $nf_form = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}nf3_forms WHERE id = %d", $nf_id), ARRAY_A);
    if (!$nf_form) {
        return new WP_Error('not_found', 'Ninja Forms form not found.');
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $nf_fields = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}nf3_fields WHERE parent_id = %d ORDER BY field_order ASC", $nf_id
    ), ARRAY_A);

    $type_map = [
        'textbox'      => 'text',
        'textarea'     => 'textarea',
        'listselect'   => 'select',
        'number'       => 'number',
        'email'        => 'email',
        'phone'        => 'phone',
        'hidden'       => 'hidden',
        'html'         => 'html',
        'hr'           => 'section',
        'pagebreak'    => 'page_break',
        'listradio'    => 'radio',
        'listcheckbox' => 'checkbox',
        'date'         => 'date',
        'firstname'    => 'text',
        'lastname'     => 'text',
        'address'      => 'address',
    ];

    $ff_fields = [];
    foreach ($nf_fields ?: [] as $nf_field) {
        $nf_type     = $nf_field['type'] ?? 'textbox';
        $ff_type     = $type_map[$nf_type] ?? 'text';
        $ff_fields[] = [
            'id'       => gorilla_forms_generate_field_id(),
            'type'     => $ff_type,
            'label'    => $nf_field['label'] ?? 'Field',
            'required' => (bool) ($nf_field['required'] ?? 0),
        ];
    }

    $ff_schema           = gorilla_forms_default_schema($nf_form['title']);
    $ff_schema['fields'] = $ff_fields;

    return gorilla_forms_create_form([
        'title'  => $nf_form['title'] . ' (Migrated)',
        'schema' => $ff_schema,
        'status' => 'draft',
    ]);
}

// ── Contact Form 7 ──

function gorilla_forms_migrate_cf7_form(int $cf7_id): int|WP_Error {
    $post = get_post($cf7_id);
    if (!$post || $post->post_type !== 'wpcf7_contact_form') {
        return new WP_Error('not_found', 'CF7 form not found.');
    }

    $content   = $post->post_content;
    $ff_fields = [];

    // Parse CF7 tags: [text* your-name], [email* your-email], [textarea your-message]
    preg_match_all('/\[(\w+)\*?\s+([^\]]+)\]/', $content, $matches, PREG_SET_ORDER);

    $type_map = [
        'text'     => 'text',
        'email'    => 'email',
        'url'      => 'url',
        'tel'      => 'phone',
        'textarea' => 'textarea',
        'select'   => 'select',
        'checkbox' => 'checkbox',
        'radio'    => 'radio',
        'file'     => 'file_upload',
        'number'   => 'number',
        'date'     => 'date',
        'hidden'   => 'hidden',
    ];

    foreach ($matches as $match) {
        $cf7_type    = $match[1];
        $is_required = strpos($match[0], '*') !== false;
        $attrs       = trim($match[2]);
        $name        = explode(' ', $attrs)[0];

        $ff_type = $type_map[$cf7_type] ?? null;
        if (!$ff_type) {
            continue;
        }

        $label = ucfirst(str_replace(['-', '_'], ' ', $name));

        $ff_fields[] = [
            'id'       => gorilla_forms_generate_field_id(),
            'type'     => $ff_type,
            'label'    => $label,
            'required' => $is_required,
        ];
    }

    $ff_schema           = gorilla_forms_default_schema($post->post_title);
    $ff_schema['fields'] = $ff_fields;

    return gorilla_forms_create_form([
        'title'  => $post->post_title . ' (Migrated)',
        'schema' => $ff_schema,
        'status' => 'draft',
    ]);
}
