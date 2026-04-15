<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * WordPress Post Fields — create/update WP posts from form submissions.
 */

// Register WordPress field types
add_action('init', function () {
    gorilla_forms_register_field_type('post_title', [
        'label'             => __('Post Title', 'yakura-gorilla-forms'),
        'category'          => 'wordpress',
        'icon'              => 'heading',
        'defaults'          => ['label' => __('Post Title', 'yakura-gorilla-forms'), 'required' => false],
        'sql_type'          => 'varchar(255)',
        'sanitize_callback' => function ($value) { return sanitize_text_field((string) $value); },
    ]);

    gorilla_forms_register_field_type('post_content', [
        'label'             => __('Post Content', 'yakura-gorilla-forms'),
        'category'          => 'wordpress',
        'icon'              => 'file-text',
        'defaults'          => ['label' => __('Post Content', 'yakura-gorilla-forms'), 'required' => false],
        'sql_type'          => 'longtext',
        'sanitize_callback' => function ($value) { return wp_kses_post((string) $value); },
    ]);

    gorilla_forms_register_field_type('post_image', [
        'label'    => __('Post Image', 'yakura-gorilla-forms'),
        'category' => 'wordpress',
        'icon'     => 'image',
        'defaults' => ['label' => __('Featured Image', 'yakura-gorilla-forms'), 'required' => false],
        'sql_type' => 'longtext',
    ]);

    gorilla_forms_register_field_type('post_taxonomy', [
        'label'    => __('Post Taxonomy', 'yakura-gorilla-forms'),
        'category' => 'wordpress',
        'icon'     => 'tags',
        'defaults' => [
            'label'    => __('Category', 'yakura-gorilla-forms'),
            'taxonomy' => 'category',
            'required' => false,
        ],
        'sql_type' => 'longtext',
    ]);

    gorilla_forms_register_field_type('post_meta', [
        'label'    => __('Post Meta', 'yakura-gorilla-forms'),
        'category' => 'wordpress',
        'icon'     => 'settings',
        'defaults' => [
            'label'    => __('Custom Field', 'yakura-gorilla-forms'),
            'metaKey'  => '',
            'required' => false,
        ],
        'sql_type' => 'longtext',
    ]);
}, 5);

/**
 * Create WordPress post from form submission.
 * Hooks into gorilla_forms/entry/after_save.
 */
add_action('gorilla_forms/entry/after_save', function ($form_id, $entry_id, $values, $form) {
    $settings  = $form['settings'] ?? [];
    $post_type = $settings['wp_post_type'] ?? '';

    // Only process if form has WordPress post creation enabled
    if (empty($post_type)) {
        return;
    }

    $schema = $form['schema'] ?? [];
    $fields = $schema['fields'] ?? [];

    $post_data = [
        'post_type'   => sanitize_key($post_type),
        'post_status' => sanitize_key($settings['wp_post_status'] ?? 'draft'),
        'post_author' => get_current_user_id() ?: 1,
    ];

    $taxonomies = [];
    $meta       = [];

    foreach ($fields as $field) {
        $field_type = $field['type'] ?? '';
        $field_id   = $field['id'] ?? '';
        $value      = $values[$field_id] ?? '';

        switch ($field_type) {
            case 'post_title':
                $post_data['post_title'] = sanitize_text_field((string) $value);
                break;
            case 'post_content':
                $post_data['post_content'] = wp_kses_post((string) $value);
                break;
            case 'post_taxonomy':
                $taxonomy              = $field['taxonomy'] ?? 'category';
                $terms                 = is_array($value) ? $value : [$value];
                $taxonomies[$taxonomy] = array_map('sanitize_text_field', $terms);
                break;
            case 'post_meta':
                $meta_key = $field['metaKey'] ?? '';
                if ($meta_key) {
                    // Sanitize meta values to prevent XSS when displayed
                    if (is_string($value)) {
                        $meta[$meta_key] = sanitize_text_field($value);
                    } elseif (is_array($value)) {
                        $meta[$meta_key] = gorilla_forms_sanitize_array_recursive($value);
                    } else {
                        $meta[$meta_key] = $value;
                    }
                }
                break;
        }
    }

    if (empty($post_data['post_title'])) {
        /* translators: %d: entry ID number */
        $post_data['post_title'] = sprintf(__('Form Submission #%d', 'yakura-gorilla-forms'), $entry_id);
    }

    $post_id = wp_insert_post($post_data, true);

    if (is_wp_error($post_id)) {
        return;
    }

    // Set taxonomies
    foreach ($taxonomies as $taxonomy => $terms) {
        wp_set_object_terms($post_id, $terms, $taxonomy);
    }

    // Set meta
    foreach ($meta as $key => $value) {
        update_post_meta($post_id, sanitize_key($key), $value);
    }

    // Store post ID in entry meta
    gorilla_forms_add_entry_meta($form_id, $entry_id, '_wp_post_id', $post_id);
}, 10, 4);

/**
 * Helper to add entry meta.
 *
 * @param mixed $value Meta value.
 */
function gorilla_forms_add_entry_meta(int $form_id, int $entry_id, string $key, $value): void {
    global $wpdb;
    // Custom entry meta is stored in an indexed plugin table, not WordPress core meta tables.
    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->insert(gorilla_forms_table('entry_meta'), [
        'entry_id'   => $entry_id,
        'form_id'    => $form_id,
        'meta_key'   => $key,
        'meta_value' => is_array($value) ? wp_json_encode($value) : (string) $value,
    ], ['%d', '%d', '%s', '%s']);
    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
}
