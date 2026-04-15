<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * User Registration Field — creates WordPress users from form submissions.
 */

add_action('init', function () {
    gorilla_forms_register_field_type('user_registration', [
        'label'             => __('User Registration', 'yakura-gorilla-forms'),
        'category'          => 'wordpress',
        'icon'              => 'user-plus',
        'defaults'          => [
            'label'          => __('Register Account', 'yakura-gorilla-forms'),
            'showUsername'   => true,
            'showEmail'      => true,
            'showPassword'   => true,
            'showFirstName'  => true,
            'showLastName'   => true,
            'role'           => 'subscriber',
            'sendActivation' => true,
            'autoLogin'      => false,
            'required'       => false,
        ],
        'sql_type'          => 'longtext',
        // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Signature required by field validation callback.
        'validate_callback' => function ($value, $_field) {
            if (!is_array($value)) {
                return true;
            }

            $username = $value['username'] ?? '';
            $email    = $value['email'] ?? '';

            if (!empty($username) && username_exists($username)) {
                return __('This username is already taken.', 'yakura-gorilla-forms');
            }
            if (!empty($email) && email_exists($email)) {
                return __('This email is already registered.', 'yakura-gorilla-forms');
            }
            if (!empty($value['password']) && strlen($value['password']) < 8) {
                return __('Password must be at least 8 characters.', 'yakura-gorilla-forms');
            }

            return true;
        },
    ]);
}, 5);

/**
 * Create WP user from submission.
 */
add_action('gorilla_forms/entry/after_save', function ($form_id, $entry_id, $values, $form) {
    $schema = $form['schema'] ?? [];
    $fields = $schema['fields'] ?? [];

    foreach ($fields as $field) {
        if (($field['type'] ?? '') !== 'user_registration') {
            continue;
        }

        $value = $values[$field['id']] ?? [];
        if (!is_array($value) || empty($value)) {
            continue;
        }

        $username  = sanitize_user($value['username'] ?? '');
        $email     = sanitize_email($value['email'] ?? '');
        $password  = $value['password'] ?? wp_generate_password();
        $firstName = sanitize_text_field($value['firstName'] ?? '');
        $lastName  = sanitize_text_field($value['lastName'] ?? '');
        $role      = sanitize_key($field['role'] ?? 'subscriber');

        if (empty($username) && !empty($email)) {
            $username = sanitize_user(strstr($email, '@', true));
        }

        if (empty($username) || empty($email)) {
            continue;
        }
        if (username_exists($username) || email_exists($email)) {
            continue;
        }

        // Restrict roles to prevent privilege escalation
        $allowed_roles = ['subscriber', 'contributor', 'author'];
        if (!in_array($role, $allowed_roles, true)) {
            $role = 'subscriber';
        }

        $user_id = wp_insert_user([
            'user_login' => $username,
            'user_email' => $email,
            'user_pass'  => $password,
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'role'       => $role,
        ]);

        if (is_wp_error($user_id)) {
            continue;
        }

        // Send notification
        $sendActivation = $field['sendActivation'] ?? true;
        if ($sendActivation) {
            wp_new_user_notification($user_id, null, 'both');
        }

        // Auto-login
        $autoLogin = $field['autoLogin'] ?? false;
        if ($autoLogin && !is_user_logged_in()) {
            wp_set_current_user($user_id);
            wp_set_auth_cookie($user_id);
        }

        // Store user ID in entry meta
        gorilla_forms_add_entry_meta($form_id, $entry_id, '_wp_user_id', $user_id);
    }
}, 10, 4);
