<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Apply translations to a form schema.
 *
 * @param array<string, mixed> $form   Form data.
 * @param string               $locale Locale.
 * @return array<string, mixed>
 */
function gorilla_forms_get_translated_schema(array $form, string $locale): array {
    $settings     = $form['settings'] ?? [];
    $translations = $settings['translations'] ?? [];

    if (empty($translations[$locale])) {
        return $form;
    }

    $trans  = $translations[$locale];
    $schema = $form['schema'];

    // Translate fields
    if (!empty($trans['fields']) && !empty($schema['fields'])) {
        foreach ($schema['fields'] as &$field) {
            $field_trans = $trans['fields'][$field['id']] ?? [];
            if (!empty($field_trans['label'])) {
                $field['label'] = $field_trans['label'];
            }
            if (!empty($field_trans['placeholder'])) {
                $field['placeholder'] = $field_trans['placeholder'];
            }
            if (!empty($field_trans['description'])) {
                $field['description'] = $field_trans['description'];
            }
        }
    }

    // Translate confirmations
    if (!empty($trans['confirmations']) && !empty($schema['confirmations'])) {
        foreach ($schema['confirmations'] as &$conf) {
            $conf_trans = $trans['confirmations'][$conf['id']] ?? [];
            if (!empty($conf_trans['message'])) {
                $conf['message'] = $conf_trans['message'];
            }
        }
    }

    $form['schema'] = $schema;
    return $form;
}

/**
 * Detect the current locale.
 */
function gorilla_forms_detect_locale(): string {
    // 1. URL parameter
    if (!empty($_GET['lang'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return sanitize_text_field( wp_unslash( $_GET['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }
    if (!empty($_REQUEST['lang'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return sanitize_text_field( wp_unslash( $_REQUEST['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }

    // 2. Polylang
    if (function_exists('pll_current_language')) {
        $lang = pll_current_language('slug');
        if ($lang) {
            return $lang;
        }
    }

    // 3. WPML
    if (defined('ICL_LANGUAGE_CODE')) {
        return ICL_LANGUAGE_CODE;
    }

    // 4. WordPress locale
    $locale = determine_locale();
    return substr($locale, 0, 2); // Return 2-letter code
}
