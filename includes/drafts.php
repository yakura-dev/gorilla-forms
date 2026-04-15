<?php
/**
 * Drafts — save and continue later functionality.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Create or update a draft.
 *
 * @param int                  $form_id Form ID.
 * @param array<string, mixed> $data    Draft data.
 * @return array<string, string>|WP_Error Token and resume URL, or WP_Error on failure.
 */
function gorilla_forms_save_draft(int $form_id, array $data) {
    global $wpdb;
    $token = isset($data['token']) ? sanitize_text_field($data['token']) : '';

    // If token provided, update existing
    if ($token) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $existing = $wpdb->get_row(
            $wpdb->prepare("SELECT id FROM {$wpdb->prefix}gf_drafts WHERE form_id = %d AND token = %s", $form_id, $token)
        );
        if ($existing) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $result = $wpdb->update(gorilla_forms_table('drafts'), [
                'draft_data'   => wp_json_encode($data['values'] ?? []),
                'current_page' => (int) ($data['current_page'] ?? 1),
                'email'        => sanitize_email($data['email'] ?? ''),
                'updated_at'   => current_time('mysql', true),
            ], ['id' => $existing->id], ['%s', '%d', '%s', '%s'], ['%d']);
            if ($result === false) {
                return new WP_Error('db_update_failed', __('Failed to save draft.', 'yakura-gorilla-forms'), ['status' => 500]);
            }
            return ['token' => $token, 'resume_url' => gorilla_forms_draft_resume_url($form_id, $token)];
        }
    }

    // Create new
    $token   = wp_generate_password(64, false);
    $expires = gmdate('Y-m-d H:i:s', time() + (30 * DAY_IN_SECONDS)); // 30 days

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $result = $wpdb->insert(gorilla_forms_table('drafts'), [
        'form_id'      => $form_id,
        'token'        => $token,
        'draft_data'   => wp_json_encode($data['values'] ?? []),
        'files_data'   => wp_json_encode([]),
        'email'        => sanitize_email($data['email'] ?? ''),
        'user_id'      => get_current_user_id(),
        'current_page' => (int) ($data['current_page'] ?? 1),
        'expires_at'   => $expires,
        'created_at'   => current_time('mysql', true),
        'updated_at'   => current_time('mysql', true),
    ], ['%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s']);
    if ($result === false) {
        return new WP_Error('db_insert_failed', __('Failed to save draft.', 'yakura-gorilla-forms'), ['status' => 500]);
    }

    return ['token' => $token, 'resume_url' => gorilla_forms_draft_resume_url($form_id, $token)];
}

/**
 * Load a draft by token.
 *
 * @param int    $form_id Form ID.
 * @param string $token   Draft token.
 * @return array<string, mixed>|null
 */
function gorilla_forms_get_draft(int $form_id, string $token) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_drafts WHERE form_id = %d AND token = %s AND expires_at > %s", $form_id, $token, current_time('mysql', true)),
        ARRAY_A
    );

    if (!$row) {
        return null;
    }

    return [
        'token'        => $row['token'],
        'values'       => json_decode($row['draft_data'], true) ?: [],
        'current_page' => (int) $row['current_page'],
        'expires_at'   => $row['expires_at'],
    ];
}

/**
 * Delete a draft.
 *
 * @param int    $form_id Form ID.
 * @param string $token   Draft token.
 * @return bool True on success.
 */
function gorilla_forms_delete_draft(int $form_id, string $token): bool {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $result = $wpdb->delete(gorilla_forms_table('drafts'), [
        'form_id' => $form_id,
        'token'   => $token,
    ], ['%d', '%s']);
    return $result !== false;
}

/**
 * Get drafts for a user.
 *
 * @param int $form_id Form ID.
 * @param int $user_id User ID.
 * @return array<int, array<string, mixed>>
 */
function gorilla_forms_get_user_drafts(int $form_id, int $user_id): array {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_results(
        $wpdb->prepare("SELECT token, current_page, expires_at, updated_at FROM {$wpdb->prefix}gf_drafts WHERE form_id = %d AND user_id = %d AND expires_at > %s ORDER BY updated_at DESC", $form_id, $user_id, current_time('mysql', true)),
        ARRAY_A
    );
    return is_array($rows) ? $rows : [];
}

/**
 * Build the resume URL for a draft.
 *
 * @param int    $form_id Form ID.
 * @param string $token   Draft token.
 * @return string Resume URL.
 */
function gorilla_forms_draft_resume_url(int $form_id, string $token): string {
    global $wpdb;
    // Look for a page containing this form's shortcode
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $page_id = $wpdb->get_var($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND (post_content LIKE %s OR post_content LIKE %s) LIMIT 1",
        '%[yakura-gorilla-forms id="' . $form_id . '"%',
        '%<!-- wp:yakura-gorilla-forms/form {"formId":' . $form_id . '%'
    ));

    $base_url = $page_id ? get_permalink($page_id) : home_url();
    return add_query_arg('ff_draft', $token, $base_url);
}

/**
 * Clean up expired drafts (cron job).
 */
function gorilla_forms_cleanup_expired_drafts(): void {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare("DELETE FROM {$wpdb->prefix}gf_drafts WHERE expires_at < %s", current_time('mysql', true))
    );
}

// Schedule daily cleanup
if (!wp_next_scheduled('gorilla_forms_draft_cleanup')) {
    wp_schedule_event(time(), 'daily', 'gorilla_forms_draft_cleanup');
}
add_action('gorilla_forms_draft_cleanup', 'gorilla_forms_cleanup_expired_drafts');
