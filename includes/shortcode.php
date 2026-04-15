<?php
/**
 * Shortcode — renders forms on the frontend via [yakura-gorilla-forms id="123"].
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register the [yakura-gorilla-forms] shortcode.
 *
 * @return void
 */
function gorilla_forms_register_shortcode(): void {
    add_shortcode('yakura-gorilla-forms', 'gorilla_forms_render_shortcode');
}
add_action('init', 'gorilla_forms_register_shortcode');

/**
 * Render the form shortcode.
 *
 * @param array<string, mixed>|string $atts Shortcode attributes.
 * @return string HTML output.
 */
function gorilla_forms_render_shortcode($atts) {
    $atts    = shortcode_atts(['id' => 0], $atts, 'yakura-gorilla-forms');
    $form_id = absint($atts['id']);

    if (!$form_id) {
        return '<!-- Yakura Gorilla Forms: Missing form ID -->';
    }

    $form = gorilla_forms_get_form($form_id);
    if ($form === null) {
        return '<!-- Yakura Gorilla Forms: Form not found -->';
    }

    if ($form['status'] !== 'published') {
        return '<!-- Yakura Gorilla Forms: Form is not published -->';
    }

    // Enqueue frontend assets
    gorilla_forms_enqueue_frontend_assets();

    $plugin_settings        = gorilla_forms_get_settings();
    $spam_provider          = gorilla_forms_get_active_spam_provider($plugin_settings);
    $spam_provider_site_key = gorilla_forms_get_active_spam_site_key($plugin_settings);

    // Encode schema for the data attribute
    $schema_json = wp_json_encode($form['schema']);
    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding form data for HTML attributes.
    $schema_b64    = base64_encode((string) $schema_json);
    $settings_json = wp_json_encode($form['settings']);
    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding form data for HTML attributes.
    $settings_b64 = base64_encode((string) $settings_json);

    $rest_url = rest_url('yakura-gorilla-forms/v1/');
    $nonce    = wp_create_nonce('wp_rest');

    // Load draft data if ff_draft token is present in the URL
    $draft_attr = '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if (isset($_GET['ff_draft'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $draft_token = sanitize_text_field(wp_unslash($_GET['ff_draft']));
        $draft       = gorilla_forms_get_draft($form_id, $draft_token);
        if ($draft) {
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding form data for HTML attributes.
            $draft_b64  = base64_encode((string) wp_json_encode($draft));
            $draft_attr = sprintf(' data-gf-draft="%s"', esc_attr($draft_b64));
        }
    }

    // Spam config for frontend
    $spam_config = [];
    if ($spam_provider !== 'none') {
        $spam_config = [
            'provider' => $spam_provider,
            'siteKey'  => $spam_provider_site_key,
        ];
    }

    $html = sprintf(
        '<div data-gf-form="%d" data-gf-schema="%s" data-gf-settings="%s" data-gf-nonce="%s" data-gf-rest-url="%s" data-gf-spam="%s" data-gf-form-id="%d" data-gf-analytics-enabled="%d"%s></div>',
        $form_id,
        esc_attr($schema_b64),
        esc_attr($settings_b64),
        esc_attr($nonce),
        esc_attr($rest_url),
        esc_attr(wp_json_encode($spam_config)),
        $form_id,
        !empty($plugin_settings['enable_frontend_analytics']) ? 1 : 0,
        $draft_attr
    );

    return $html;
}

/**
 * Handle AJAX form preview.
 *
 * @return void
 */
function gorilla_forms_preview_handler(): void {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Unauthorized', 'yakura-gorilla-forms'));
    }

    $form_id = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if (!$form_id) {
        wp_die(esc_html__('Missing form ID.', 'yakura-gorilla-forms'));
    }

    $form = gorilla_forms_get_form($form_id);
    if ($form === null) {
        wp_die(esc_html__('Form not found.', 'yakura-gorilla-forms'));
    }

    // Render a simple preview page
    $shortcode_output = gorilla_forms_render_shortcode(['id' => $form_id]);

    $preview_css = 'body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;margin:0;padding:40px;background:#f9fbfd;color:#1e1e1e;}'
        . '.ff-preview-wrap{max-width:680px;margin:0 auto;background:#fff;border:1px solid #e8eaed;border-radius:8px;padding:40px;}'
        . '.ff-preview-title{font-size:13px;color:#8c8f94;margin-bottom:20px;text-align:center;}';
    wp_register_style('yakura-gorilla-forms-preview', false, [], GORILLA_FORMS_VERSION);
    wp_add_inline_style('yakura-gorilla-forms-preview', $preview_css);
    wp_enqueue_style('yakura-gorilla-forms-preview');

    echo '<!DOCTYPE html><html><head>';
    echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . esc_html($form['title']) . ' — Preview</title>';
    wp_head();
    echo '</head><body>';
    echo '<div class="ff-preview-wrap">';
    /* translators: %s: Form title. */
    echo '<div class="ff-preview-title">' . esc_html(sprintf(__('Preview: %s', 'yakura-gorilla-forms'), $form['title'])) . '</div>';
    echo $shortcode_output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo '</div>';
    wp_footer();
    echo '</body></html>';
    exit;
}
add_action('wp_ajax_gorilla_forms_preview', 'gorilla_forms_preview_handler');

/**
 * Enqueue frontend scripts and styles.
 *
 * @return void
 */
function gorilla_forms_enqueue_frontend_assets(): void {
    static $enqueued = false;
    if ($enqueued) {
        return;
    }
    $enqueued = true;

    $js_path  = GORILLA_FORMS_PLUGIN_DIR . 'assets/js/yakura-gorilla-forms-frontend.js';
    $css_path = GORILLA_FORMS_PLUGIN_DIR . 'assets/css/yakura-gorilla-forms-frontend.css';

    if (file_exists($js_path)) {
        wp_enqueue_script(
            'yakura-gorilla-forms-frontend',
            GORILLA_FORMS_PLUGIN_URL . 'assets/js/yakura-gorilla-forms-frontend.js',
            [],
            GORILLA_FORMS_VERSION,
            true
        );
    }

    if (file_exists($css_path)) {
        wp_enqueue_style(
            'yakura-gorilla-forms-frontend',
            GORILLA_FORMS_PLUGIN_URL . 'assets/css/yakura-gorilla-forms-frontend.css',
            [],
            GORILLA_FORMS_VERSION
        );
    }
}
