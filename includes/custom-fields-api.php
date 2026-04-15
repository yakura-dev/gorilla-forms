<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registry for custom field types.
 */
global $gorilla_forms_custom_field_types;
$gorilla_forms_custom_field_types = [];

/**
 * Register a custom field type.
 *
 * @param string               $type   Unique field type slug.
 * @param array<string, mixed> $config Field type config.
 */
function gorilla_forms_register_field_type(string $type, array $config): void {
    global $gorilla_forms_custom_field_types;

    $config = wp_parse_args($config, [
        'label'             => $type,
        'category'          => 'advanced',
        'icon'              => 'puzzle',
        'defaults'          => [],
        'sanitize_callback' => null,
        'validate_callback' => null,
        'sql_type'          => 'longtext',
    ]);

    $gorilla_forms_custom_field_types[$type] = $config;

    // Register into the field types filter
    add_filter('gorilla_forms/fields/types', function ($types) use ($type, $config) {
        if (!isset($types[$type])) {
            $types[$type] = [
                'type'     => $type,
                'label'    => $config['label'],
                'category' => $config['category'],
                'icon'     => $config['icon'],
                'defaults' => $config['defaults'],
            ];
        }
        return $types;
    });
}

/**
 * Get custom sanitize callback for a field type.
 *
 * @param string $type Field type.
 * @return callable|null
 */
function gorilla_forms_get_custom_sanitize_callback(string $type) {
    global $gorilla_forms_custom_field_types;
    return $gorilla_forms_custom_field_types[$type]['sanitize_callback'] ?? null;
}

/**
 * Get custom validate callback for a field type.
 *
 * @param string $type Field type.
 * @return callable|null
 */
function gorilla_forms_get_custom_validate_callback(string $type) {
    global $gorilla_forms_custom_field_types;
    return $gorilla_forms_custom_field_types[$type]['validate_callback'] ?? null;
}

/**
 * Get custom SQL type for a field type.
 *
 * @param string $type Field type.
 * @return string|null
 */
function gorilla_forms_get_custom_sql_type(string $type) {
    global $gorilla_forms_custom_field_types;
    return $gorilla_forms_custom_field_types[$type]['sql_type'] ?? null;
}
