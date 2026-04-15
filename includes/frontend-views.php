<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * @return void
 */
function gorilla_forms_register_entries_shortcode(): void {
    add_shortcode('yakura-gorilla-forms-entries', 'gorilla_forms_render_entries_shortcode');
}
add_action('init', 'gorilla_forms_register_entries_shortcode');

/**
 * @param array<string, mixed>|string $atts Shortcode attributes.
 * @return string
 */
function gorilla_forms_render_entries_shortcode($atts) {
    $atts = shortcode_atts([
        'id'         => 0,
        'view'       => 'table',
        'fields'     => '',
        'per_page'   => 10,
        'own_only'   => 0,
        'searchable' => 1,
        'sortable'   => 1,
        'status'     => 'active',
    ], $atts, 'yakura-gorilla-forms-entries');

    $form_id = absint($atts['id']);
    if (!$form_id) {
        return '<!-- Yakura Gorilla Forms: Missing form ID -->';
    }

    $form = gorilla_forms_get_form($form_id);
    if (!$form) {
        return '<!-- Yakura Gorilla Forms: Form not found -->';
    }

    // Access control
    if ($atts['own_only'] && !is_user_logged_in()) {
        return '<p>' . esc_html__('Please log in to view entries.', 'yakura-gorilla-forms') . '</p>';
    }

    // Enqueue frontend views assets
    gorilla_forms_enqueue_frontend_views_assets();

    $config = wp_json_encode([
        'formId'     => $form_id,
        'view'       => sanitize_key($atts['view']),
        'fields'     => $atts['fields'] ? explode(',', $atts['fields']) : [],
        'perPage'    => (int) $atts['per_page'],
        'ownOnly'    => (bool) $atts['own_only'],
        'searchable' => (bool) $atts['searchable'],
        'sortable'   => (bool) $atts['sortable'],
        'status'     => sanitize_key($atts['status']),
        'userId'     => get_current_user_id(),
    ]);

    $rest_url = rest_url('yakura-gorilla-forms/v1/');
    $nonce    = wp_create_nonce('wp_rest');
    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding form data for HTML attributes.
    $schema_b64 = base64_encode((string) wp_json_encode($form['schema']));

    return sprintf(
        '<div data-gf-entries="%s" data-gf-rest-url="%s" data-gf-nonce="%s" data-gf-schema="%s"></div>',
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding form data for HTML attributes.
        esc_attr(base64_encode((string) $config)),
        esc_attr($rest_url),
        esc_attr($nonce),
        esc_attr($schema_b64)
    );
}

function gorilla_forms_enqueue_frontend_views_assets(): void {
    static $enqueued = false;
    if ($enqueued) {
        return;
    }
    $enqueued = true;

    $js_path  = GORILLA_FORMS_PLUGIN_DIR . 'assets/js/yakura-gorilla-forms-frontend-views.js';
    $css_path = GORILLA_FORMS_PLUGIN_DIR . 'assets/css/yakura-gorilla-forms-frontend-views.css';

    if (file_exists($js_path)) {
        wp_enqueue_script('yakura-gorilla-forms-frontend-views', GORILLA_FORMS_PLUGIN_URL . 'assets/js/yakura-gorilla-forms-frontend-views.js', [], GORILLA_FORMS_VERSION, true);
    }
    if (file_exists($css_path)) {
        wp_enqueue_style('yakura-gorilla-forms-frontend-views', GORILLA_FORMS_PLUGIN_URL . 'assets/css/yakura-gorilla-forms-frontend-views.css', [], GORILLA_FORMS_VERSION);
    }
}
