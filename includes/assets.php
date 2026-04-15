<?php
/**
 * Assets — enqueue Svelte bundles on admin and frontend.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Enqueue admin scripts and styles on Yakura Gorilla Forms pages.
 *
 * @param string $hook_suffix The current admin page hook.
 */
function gorilla_forms_enqueue_admin_assets(string $hook_suffix): void {
    // Only load on Yakura Gorilla Forms admin pages.
    if (strpos($hook_suffix, 'yakura-gorilla-forms') === false) {
        return;
    }

    // Load WP editor (TinyMCE) and media uploader for form settings.
    wp_enqueue_editor();
    wp_enqueue_media();

    $js_path  = GORILLA_FORMS_PLUGIN_DIR . 'assets/js/yakura-gorilla-forms.js';
    $css_path = GORILLA_FORMS_PLUGIN_DIR . 'assets/css/yakura-gorilla-forms.css';

    if (file_exists($js_path)) {
        wp_enqueue_script(
            'yakura-gorilla-forms-admin',
            GORILLA_FORMS_PLUGIN_URL . 'assets/js/yakura-gorilla-forms.js',
            [],
            GORILLA_FORMS_VERSION,
            true
        );

        // Determine which admin page we're on.
        $page = '';
        if (isset($_GET['page'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $page = sanitize_key(wp_unslash($_GET['page'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }

        wp_localize_script('yakura-gorilla-forms-admin', 'yakuraGorillaFormsData', [
            'restUrl'     => (string) rest_url('yakura-gorilla-forms/v1/'),
            'nonce'       => (string) wp_create_nonce('wp_rest'),
            'siteName'    => (string) get_bloginfo('name'),
            'adminUrl'    => (string) admin_url(),
            'version'     => (string) GORILLA_FORMS_VERSION,
            'currentPage' => $page,
        ]);
    }

    if (file_exists($css_path)) {
        wp_enqueue_style(
            'yakura-gorilla-forms-admin',
            GORILLA_FORMS_PLUGIN_URL . 'assets/css/yakura-gorilla-forms.css',
            [],
            GORILLA_FORMS_VERSION
        );
    }
}
add_action('admin_enqueue_scripts', 'gorilla_forms_enqueue_admin_assets');

/**
 * Add type="module" to Yakura Gorilla Forms script tags (Vite outputs ES modules).
 *
 * @param string $tag    Script HTML tag.
 * @param string $handle Script handle.
 * @return string Modified tag.
 */
function gorilla_forms_script_type_module($tag, $handle) {
    if (in_array($handle, ['yakura-gorilla-forms-admin', 'yakura-gorilla-forms-frontend'], true)) {
        $tag = str_replace(' src=', ' type="module" src=', $tag);
    }
    return $tag;
}
add_filter('script_loader_tag', 'gorilla_forms_script_type_module', 10, 2);
