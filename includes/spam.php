<?php
/**
 * Spam — honeypot and speed check protection.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check if a submission is spam.
 *
 * @param array<string, mixed> $raw_data  Raw submission data.
 * @param array<string, mixed> $form      Form data.
 * @return bool True if spam.
 */
function gorilla_forms_check_spam(array $raw_data, array $form): bool {
    // Honeypot — hidden field should be empty
    if (!empty($raw_data['_ff_hp'])) {
        return true;
    }

    // Speed check — minimum 2 seconds between page load and submit
    if (!empty($raw_data['_ff_t'])) {
        $elapsed_ms = (microtime(true) * 1000) - (float) $raw_data['_ff_t'];
        if ($elapsed_ms < 2000) {
            return true;
        }
    }

    /**
     * Filter to add custom spam checks.
     *
     * @param bool  $is_spam Whether submission is spam.
     * @param array $raw_data Raw submission data.
     * @param array $form     Form data.
     */
    // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
    return (bool) apply_filters('gorilla_forms/spam/check', false, $raw_data, $form);
}

/**
 * Get the active remote spam provider, if fully enabled and configured.
 *
 * @param array<string, mixed> $settings Plugin settings.
 * @return string Provider slug or 'none'.
 */
function gorilla_forms_get_active_spam_provider(array $settings = []): string {
    if (empty($settings)) {
        $settings = gorilla_forms_get_settings();
    }

    $provider = is_string($settings['spam_provider'] ?? null) ? $settings['spam_provider'] : 'none';
    if (!in_array($provider, ['turnstile', 'recaptcha'], true)) {
        return 'none';
    }

    if (empty($settings['allow_remote_spam_providers'])) {
        return 'none';
    }

    if ($provider === 'turnstile') {
        $site_key   = (string) ($settings['turnstile_site_key'] ?? '');
        $secret_key = (string) ($settings['turnstile_secret_key'] ?? '');
        return ($site_key !== '' && $secret_key !== '') ? 'turnstile' : 'none';
    }

    $site_key   = (string) ($settings['recaptcha_site_key'] ?? '');
    $secret_key = (string) ($settings['recaptcha_secret_key'] ?? '');
    return ($site_key !== '' && $secret_key !== '') ? 'recaptcha' : 'none';
}

/**
 * Get the site key for the active remote spam provider.
 *
 * @param array<string, mixed> $settings Plugin settings.
 * @return string
 */
function gorilla_forms_get_active_spam_site_key(array $settings = []): string {
    if (empty($settings)) {
        $settings = gorilla_forms_get_settings();
    }

    $provider = gorilla_forms_get_active_spam_provider($settings);
    if ($provider === 'turnstile') {
        return (string) ($settings['turnstile_site_key'] ?? '');
    }

    if ($provider === 'recaptcha') {
        return (string) ($settings['recaptcha_site_key'] ?? '');
    }

    return '';
}

/**
 * Verify Cloudflare Turnstile token.
 *
 * @param string $token Turnstile response token.
 * @return bool True if valid.
 */
function gorilla_forms_verify_turnstile(string $token): bool {
    $settings = gorilla_forms_get_settings();
    if (gorilla_forms_get_active_spam_provider($settings) !== 'turnstile') {
        return true;
    }

    $secret = $settings['turnstile_secret_key'] ?? '';

    $response = wp_remote_post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
        'body' => [
            'secret'   => $secret,
            'response' => $token,
            'remoteip' => sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ),
        ],
    ]);

    if (is_wp_error($response)) {
        return false;
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    return !empty($body['success']);
}

/**
 * Verify reCAPTCHA v3 token.
 *
 * @param string $token reCAPTCHA response token.
 * @return bool True if valid and score meets threshold.
 */
function gorilla_forms_verify_recaptcha(string $token): bool {
    $settings = gorilla_forms_get_settings();
    if (gorilla_forms_get_active_spam_provider($settings) !== 'recaptcha') {
        return true;
    }

    $secret    = $settings['recaptcha_secret_key'] ?? '';
    $threshold = (float) ($settings['recaptcha_threshold'] ?? 0.5);

    $response = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', [
        'body' => [
            'secret'   => $secret,
            'response' => $token,
            'remoteip' => sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) ),
        ],
    ]);

    if (is_wp_error($response)) {
        return false;
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    return !empty($body['success']) && (float) ($body['score'] ?? 0) >= $threshold;
}

/**
 * Verify spam token based on configured provider.
 *
 * @param array<string, mixed> $params Submission parameters.
 * @return true|WP_Error True if valid, WP_Error on failure.
 */
function gorilla_forms_verify_spam_token(array $params) {
    $settings = gorilla_forms_get_settings();
    $provider = gorilla_forms_get_active_spam_provider($settings);

    if ($provider === 'turnstile') {
        $token = $params['_ff_turnstile_token'] ?? '';
        if (empty($token) || !gorilla_forms_verify_turnstile($token)) {
            return new WP_Error('spam_detected', __('Security verification failed. Please try again.', 'yakura-gorilla-forms'), ['status' => 403]);
        }
    }

    if ($provider === 'recaptcha') {
        $token = $params['_ff_recaptcha_token'] ?? '';
        if (empty($token) || !gorilla_forms_verify_recaptcha($token)) {
            return new WP_Error('spam_detected', __('Security verification failed. Please try again.', 'yakura-gorilla-forms'), ['status' => 403]);
        }
    }

    return true;
}
