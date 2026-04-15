<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Validate and sanitize a date string for analytics queries.
 *
 * @param string $date    Input date string.
 * @param string $default_value Default date if input is invalid.
 * @return string Valid Y-m-d date string.
 */
function gorilla_forms_sanitize_date(string $date, string $default_value): string {
    if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return $date;
    }
    return $default_value;
}

/**
 * @param int                  $form_id Form ID.
 * @param array<string, mixed> $data    Analytics data.
 */
function gorilla_forms_record_analytics(int $form_id, array $data): void {
    global $wpdb;
    /** @var string $session_id */
    $session_id = $data['session_id'] ?? '';
    /** @var string $event_type */
    $event_type = $data['event_type'] ?? '';

    // Validate session_id: must be non-empty, max 64 chars, alphanumeric + hyphens only
    if ($session_id === '' || strlen($session_id) > 64 || !preg_match('/^[a-zA-Z0-9\-]+$/', $session_id)) {
        return;
    }

    // Validate event_type against known values to prevent analytics data pollution
    $allowed_events = ['impression', 'start', 'submit', 'field_focus', 'field_blur', 'page_view', 'abandon', 'error'];
    if (!in_array($event_type, $allowed_events, true)) {
        return;
    }
    /** @var string $field_id */
    $field_id = $data['field_id'] ?? '';
    /** @var int|mixed $page_number */
    $page_number = $data['page_number'] ?? 0;
    /** @var int|mixed $duration_ms */
    $duration_ms = $data['duration_ms'] ?? 0;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->insert(gorilla_forms_table('analytics'), [
        'form_id'     => $form_id,
        'session_id'  => sanitize_text_field((string) $session_id),
        'event_type'  => sanitize_key((string) $event_type),
        'field_id'    => sanitize_text_field((string) $field_id),
        'page_number' => (int) $page_number,
        'duration_ms' => (int) $duration_ms,
        'metadata'    => wp_json_encode($data['metadata'] ?? []),
        'created_at'  => current_time('mysql', true),
    ]);
}

/**
 * @param int                  $form_id Form ID.
 * @param array<string, mixed> $args    Query args.
 * @return array<string, mixed>
 */
function gorilla_forms_get_analytics_summary(int $form_id, array $args = []): array {
    global $wpdb;
    $start = gorilla_forms_sanitize_date($args['start_date'] ?? '', gmdate('Y-m-d', strtotime('-30 days')));
    $end   = gorilla_forms_sanitize_date($args['end_date'] ?? '', gmdate('Y-m-d'));

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $views = (int) $wpdb->get_var(
        $wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM {$wpdb->prefix}gf_analytics WHERE form_id = %d AND event_type = 'impression' AND created_at >= %s AND created_at <= %s", $form_id, $start, $end . ' 23:59:59')
    );

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $starts = (int) $wpdb->get_var(
        $wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM {$wpdb->prefix}gf_analytics WHERE form_id = %d AND event_type = 'start' AND created_at >= %s AND created_at <= %s", $form_id, $start, $end . ' 23:59:59')
    );

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $submissions = (int) $wpdb->get_var(
        $wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM {$wpdb->prefix}gf_analytics WHERE form_id = %d AND event_type = 'submit' AND created_at >= %s AND created_at <= %s", $form_id, $start, $end . ' 23:59:59')
    );

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $avg_duration = (float) $wpdb->get_var(
        $wpdb->prepare("SELECT AVG(duration_ms) FROM {$wpdb->prefix}gf_analytics WHERE form_id = %d AND event_type = 'submit' AND created_at >= %s AND created_at <= %s", $form_id, $start, $end . ' 23:59:59')
    );

    return [
        'views'           => $views,
        'starts'          => $starts,
        'submissions'     => $submissions,
        'conversion_rate' => $views > 0 ? round(($submissions / $views) * 100, 1) : 0,
        'completion_rate' => $starts > 0 ? round(($submissions / $starts) * 100, 1) : 0,
        'avg_duration_ms' => (int) $avg_duration,
    ];
}

/**
 * @param int                  $form_id Form ID.
 * @param array<string, mixed> $args    Query args.
 * @return array<int, array<string, mixed>>
 */
function gorilla_forms_get_analytics_timeseries(int $form_id, array $args = []): array {
    global $wpdb;
    $start = gorilla_forms_sanitize_date($args['start_date'] ?? '', gmdate('Y-m-d', strtotime('-30 days')));
    $end   = gorilla_forms_sanitize_date($args['end_date'] ?? '', gmdate('Y-m-d'));

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_results(
        $wpdb->prepare("SELECT DATE(created_at) as date, COUNT(DISTINCT CASE WHEN event_type = 'submit' THEN session_id END) as submissions, COUNT(DISTINCT CASE WHEN event_type = 'impression' THEN session_id END) as views FROM {$wpdb->prefix}gf_analytics WHERE form_id = %d AND created_at >= %s AND created_at <= %s GROUP BY DATE(created_at) ORDER BY date ASC", $form_id, $start, $end . ' 23:59:59'),
        ARRAY_A
    );

    return is_array($rows) ? $rows : [];
}

/**
 * @param int                  $form_id Form ID.
 * @param array<string, mixed> $args    Query args.
 * @return array<int, array<string, mixed>>
 */
function gorilla_forms_get_field_analytics(int $form_id, array $args = []): array {
    global $wpdb;
    $start = gorilla_forms_sanitize_date($args['start_date'] ?? '', gmdate('Y-m-d', strtotime('-30 days')));
    $end   = gorilla_forms_sanitize_date($args['end_date'] ?? '', gmdate('Y-m-d'));

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_results(
        $wpdb->prepare("SELECT field_id, COUNT(*) as interactions, AVG(duration_ms) as avg_duration_ms FROM {$wpdb->prefix}gf_analytics WHERE form_id = %d AND event_type = 'field_blur' AND field_id != '' AND created_at >= %s AND created_at <= %s GROUP BY field_id ORDER BY interactions DESC", $form_id, $start, $end . ' 23:59:59'),
        ARRAY_A
    );

    return is_array($rows) ? $rows : [];
}

/**
 * @param int                  $form_id Form ID.
 * @param array<string, mixed> $args    Query args.
 * @return array<int, array<string, mixed>>
 */
function gorilla_forms_get_funnel_analytics(int $form_id, array $args = []): array {
    global $wpdb;
    $start = gorilla_forms_sanitize_date($args['start_date'] ?? '', gmdate('Y-m-d', strtotime('-30 days')));
    $end   = gorilla_forms_sanitize_date($args['end_date'] ?? '', gmdate('Y-m-d'));

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $wpdb->get_results(
        $wpdb->prepare("SELECT page_number, COUNT(DISTINCT session_id) as sessions FROM {$wpdb->prefix}gf_analytics WHERE form_id = %d AND event_type = 'page_view' AND created_at >= %s AND created_at <= %s GROUP BY page_number ORDER BY page_number ASC", $form_id, $start, $end . ' 23:59:59'),
        ARRAY_A
    );

    return is_array($rows) ? $rows : [];
}
