<?php
/**
 * Settings — defaults, getters, and update helpers.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Single source of truth for default settings.
 *
 * @return array<string, mixed>
 */
function gorilla_forms_get_defaults() {
    return [
        'site_title'                  => '',
        'enable_feature'              => false,
        'theme'                       => 'light',

        // Spam protection
        'spam_provider'               => 'none',
        'allow_remote_spam_providers' => false,
        'turnstile_site_key'          => '',
        'turnstile_secret_key'        => '',
        'recaptcha_site_key'          => '',
        'recaptcha_secret_key'        => '',
        'recaptcha_threshold'         => '0.5',

        // Privacy
        'enable_frontend_analytics'   => false,

        // SMTP
        'smtp_provider'               => 'none',
        'smtp_sendgrid_api_key'       => '',
        'smtp_mailgun_username'       => '',
        'smtp_mailgun_password'       => '',
        'smtp_postmark_token'         => '',
        'smtp_ses_host'               => 'email-smtp.us-east-1.amazonaws.com',
        'smtp_ses_username'           => '',
        'smtp_ses_password'           => '',
        'smtp_custom_host'            => '',
        'smtp_custom_port'            => '587',
        'smtp_custom_username'        => '',
        'smtp_custom_password'        => '',
        'smtp_custom_encryption'      => 'tls',
    ];
}

/**
 * Get all settings, merged with defaults.
 *
 * @return array<string, mixed>
 */
function gorilla_forms_get_settings() {
    $defaults = gorilla_forms_get_defaults();
    $saved    = get_option('gorilla_forms_settings', []);

    if (!is_array($saved)) {
        $saved = [];
    }

    return array_merge($defaults, $saved);
}

/**
 * Get a single setting value with caching.
 *
 * @param string $key     Setting key.
 * @param mixed  $default_value Optional fallback.
 * @return mixed
 */
function gorilla_forms_get_setting($key, $default_value = null) {
    static $cache = null;

    if ($cache === null || !empty($GLOBALS['gorilla_forms_settings_dirty'])) {
        $cache                                   = gorilla_forms_get_settings();
        $GLOBALS['gorilla_forms_settings_dirty'] = false;
    }

    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    if ($default_value !== null) {
        return $default_value;
    }

    $defaults = gorilla_forms_get_defaults();
    return isset($defaults[$key]) ? $defaults[$key] : null;
}

/**
 * Clear the settings cache (call after update).
 *
 * @return void
 */
function gorilla_forms_clear_settings_cache(): void {
    // Force re-read on next get_setting() call by resetting static.
    // PHP doesn't allow resetting static vars, so we use a global flag.
    $GLOBALS['gorilla_forms_settings_dirty'] = true;
}

/**
 * Update settings with sanitization.
 *
 * @param array<string, mixed> $new_settings Settings to save.
 * @return bool True on success.
 */
function gorilla_forms_update_settings($new_settings) {
    $defaults  = gorilla_forms_get_defaults();
    $sanitized = [];

    foreach ($defaults as $key => $defaultValue) {
        if (!array_key_exists($key, $new_settings)) {
            $sanitized[$key] = $defaultValue;
            continue;
        }

        $value = $new_settings[$key];

        if (is_bool($defaultValue)) {
            $sanitized[$key] = (bool) $value;
        } elseif ($key === 'theme') {
            $sanitized[$key] = in_array($value, ['light', 'dark', 'auto'], true) ? $value : $defaultValue;
        } elseif ($key === 'spam_provider') {
            $sanitized[$key] = in_array($value, ['none', 'turnstile', 'recaptcha'], true) ? $value : 'none';
        } elseif ($key === 'smtp_provider') {
            $sanitized[$key] = in_array($value, ['none', 'sendgrid', 'mailgun', 'postmark', 'ses', 'custom'], true) ? $value : 'none';
        } elseif ($key === 'smtp_custom_encryption') {
            $sanitized[$key] = in_array($value, ['tls', 'ssl', 'none'], true) ? $value : 'tls';
        } else {
            $sanitized[$key] = sanitize_text_field((string) $value);
        }
    }

    // Preserve integration settings (stored under 'integrations' key by integration registry)
    $saved = get_option('gorilla_forms_settings', []);
    if (is_array($saved) && isset($saved['integrations']) && is_array($saved['integrations'])) {
        if (isset($new_settings['integrations']) && is_array($new_settings['integrations'])) {
            // Merge updated integration settings
            $sanitized['integrations'] = array_merge($saved['integrations'], $new_settings['integrations']);
        } else {
            // Preserve existing integration settings
            $sanitized['integrations'] = $saved['integrations'];
        }
    } elseif (isset($new_settings['integrations']) && is_array($new_settings['integrations'])) {
        $sanitized['integrations'] = $new_settings['integrations'];
    }

    $updated = update_option('gorilla_forms_settings', $sanitized);
    if ($updated) {
        gorilla_forms_clear_settings_cache();
    }

    return $updated;
}
