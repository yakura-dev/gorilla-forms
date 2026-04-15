<?php
/**
 * Admin — register top-level admin menu and submenus.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register the admin menu pages.
 *
 * @return void
 */
function gorilla_forms_register_admin_menu(): void {
    add_menu_page(
        __('Yakura Gorilla Forms', 'yakura-gorilla-forms'),
        __('Yakura Gorilla Forms', 'yakura-gorilla-forms'),
        'manage_options',
        'yakura-gorilla-forms',
        'gorilla_forms_render_admin_page',
        'dashicons-feedback',
        30
    );

    add_submenu_page(
        'yakura-gorilla-forms',
        __('All Forms', 'yakura-gorilla-forms'),
        __('All Forms', 'yakura-gorilla-forms'),
        'manage_options',
        'yakura-gorilla-forms',
        'gorilla_forms_render_admin_page'
    );

    add_submenu_page(
        'yakura-gorilla-forms',
        __('Add New', 'yakura-gorilla-forms'),
        __('Add New', 'yakura-gorilla-forms'),
        'manage_options',
        'yakura-gorilla-forms-new',
        'gorilla_forms_render_admin_page'
    );

    add_submenu_page(
        'yakura-gorilla-forms',
        __('Entries', 'yakura-gorilla-forms'),
        __('Entries', 'yakura-gorilla-forms'),
        'manage_options',
        'yakura-gorilla-forms-entries',
        'gorilla_forms_render_admin_page'
    );

    add_submenu_page(
        'yakura-gorilla-forms',
        __('Settings', 'yakura-gorilla-forms'),
        __('Settings', 'yakura-gorilla-forms'),
        'manage_options',
        'yakura-gorilla-forms-settings',
        'gorilla_forms_render_admin_page'
    );
}
add_action('admin_menu', 'gorilla_forms_register_admin_menu');

/**
 * Add body class on Yakura Gorilla Forms admin pages for CSS targeting.
 *
 * @param string $classes Space-separated body classes.
 * @return string
 */
function gorilla_forms_admin_body_class($classes) {
    $screen = get_current_screen();
    if ($screen && strpos($screen->id, 'yakura-gorilla-forms') !== false) {
        $classes .= ' yakura-gorilla-forms-admin';
    }
    return $classes;
}
add_filter('admin_body_class', 'gorilla_forms_admin_body_class');

/**
 * Render the admin page shell — Svelte mounts here.
 *
 * @return void
 */
function gorilla_forms_render_admin_page(): void {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to access this page.', 'yakura-gorilla-forms'));
    }

    echo '<div class="wrap">';
    echo '<div id="yakura-gorilla-forms-app"></div>';
    echo '</div>';
}
