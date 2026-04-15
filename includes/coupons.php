<?php
/**
 * Coupons — discount code validation and management.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Validate a coupon code.
 *
 * @param string $code    Coupon code.
 * @param int    $form_id Form ID.
 * @return array<string, mixed>|WP_Error Coupon details on success, WP_Error on failure.
 */
function gorilla_forms_validate_coupon(string $code, int $form_id) {
    global $wpdb;

    // Check if table exists (it may not have been created yet)
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', gorilla_forms_table('coupons')));
    if (!$table_exists) {
        return new WP_Error('no_coupons', __('Coupons are not configured.', 'yakura-gorilla-forms'), ['status' => 400]);
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $coupon = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_coupons WHERE code = %s AND is_active = 1", $code),
        ARRAY_A
    );

    if (!$coupon) {
        return new WP_Error('invalid_coupon', __('Invalid coupon code.', 'yakura-gorilla-forms'), ['status' => 400]);
    }

    // Check expiry
    if ($coupon['expires_at'] && strtotime($coupon['expires_at']) < time()) {
        return new WP_Error('expired_coupon', __('This coupon has expired.', 'yakura-gorilla-forms'), ['status' => 400]);
    }

    // Check usage limit
    if ($coupon['max_uses'] > 0 && $coupon['used_count'] >= $coupon['max_uses']) {
        return new WP_Error('depleted_coupon', __('This coupon has reached its usage limit.', 'yakura-gorilla-forms'), ['status' => 400]);
    }

    // Check form restriction
    if (!empty($coupon['form_ids'])) {
        $allowed_forms = json_decode($coupon['form_ids'], true);
        if (is_array($allowed_forms) && !in_array($form_id, $allowed_forms, true)) {
            return new WP_Error('invalid_coupon', __('This coupon is not valid for this form.', 'yakura-gorilla-forms'), ['status' => 400]);
        }
    }

    return [
        'valid'         => true,
        'code'          => $coupon['code'],
        'discount_type' => $coupon['discount_type'],
        'amount'        => (float) $coupon['amount'],
    ];
}

/**
 * Atomically increment coupon usage count, respecting max_uses.
 *
 * Uses a conditional UPDATE to prevent race conditions where concurrent
 * requests could exceed max_uses.
 *
 * @param string $code Coupon code.
 * @return bool True if the coupon was successfully claimed, false if limit reached.
 */
function gorilla_forms_use_coupon(string $code): bool {
    global $wpdb;
    // Atomic increment: only succeeds if max_uses is 0 (unlimited) or used_count < max_uses
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $affected = $wpdb->query(
        $wpdb->prepare("UPDATE {$wpdb->prefix}gf_coupons SET used_count = used_count + 1 WHERE code = %s AND (max_uses = 0 OR used_count < max_uses)", $code)
    );
    return $affected > 0;
}

/**
 * Release a previously claimed coupon use.
 *
 * @param string $code Coupon code.
 * @return void
 */
function gorilla_forms_release_coupon(string $code): void {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare("UPDATE {$wpdb->prefix}gf_coupons SET used_count = GREATEST(used_count - 1, 0) WHERE code = %s", $code)
    );
}

/**
 * Create a coupon.
 *
 * @param array<string, mixed> $data Coupon data.
 * @return int|false Insert ID on success, false on failure.
 */
function gorilla_forms_create_coupon(array $data) {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $result = $wpdb->insert(gorilla_forms_table('coupons'), [
        'code'          => sanitize_text_field($data['code']),
        'discount_type' => in_array($data['discount_type'] ?? '', ['percentage', 'fixed'], true) ? $data['discount_type'] : 'percentage',
        'amount'        => (float) ($data['amount'] ?? 0),
        'min_purchase'  => (float) ($data['min_purchase'] ?? 0),
        'max_uses'      => (int) ($data['max_uses'] ?? 0),
        'used_count'    => 0,
        'form_ids'      => !empty($data['form_ids']) ? wp_json_encode($data['form_ids']) : '',
        'is_active'     => 1,
        'expires_at'    => !empty($data['expires_at']) ? sanitize_text_field($data['expires_at']) : null,
        'created_at'    => current_time('mysql', true),
    ], ['%s', '%s', '%f', '%f', '%d', '%d', '%s', '%d', '%s', '%s']);

    return $result ? (int) $wpdb->insert_id : false;
}
