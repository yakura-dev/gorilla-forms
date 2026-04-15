<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Processes integration feeds after form submission.
 * Evaluates conditional logic per feed and executes in order.
 */
class GorillaForms_Feed_Processor {

    /**
     * Process all active feeds for a form submission.
     *
     * @param int                  $form_id  Form ID.
     * @param int                  $entry_id Entry ID.
     * @param array<string, mixed> $values   Submitted values.
     * @param array<string, mixed> $form     Form data.
     * @param array<string, mixed> $context  Runtime-only context, not stored in the feed config.
     * @return true|WP_Error
     */
    public static function process(int $form_id, int $entry_id, array $values, array $form, array $context = []) {
        $feeds = self::get_active_feeds($form_id);
        if (empty($feeds)) {
            return true;
        }

        $registry = GorillaForms_Integration_Registry::instance();
        $entry    = gorilla_forms_get_entry($form_id, $entry_id);
        if (!$entry) {
            return new WP_Error('entry_not_found', 'Entry not found.');
        }

        $payment_feeds = [];
        $async_feeds   = [];

        foreach ($feeds as $feed) {
            $integration_id = $feed['integration'] ?? '';
            $integration    = $registry->get($integration_id);
            if (!$integration) {
                continue;
            }
            if (!$integration->is_configured()) {
                continue;
            }

            // Evaluate conditional logic
            $conditional = $feed['conditional_logic'] ?? null;
            if ($conditional && !empty($conditional['rules'])) {
                $result = gorilla_forms_evaluate_conditional_logic($conditional, $values);
                if (!$result) {
                    continue; // Skip this feed
                }
            }

            if ($integration->type === 'payment') {
                $payment_feeds[] = [$feed, $integration];
            } else {
                $async_feeds[] = $feed;
            }
        }

        foreach ($payment_feeds as [$feed, $integration]) {
            if (!empty($context)) {
                $feed['context'] = $context;
            }

            $result = $integration->process($entry, $feed, $form);
            self::log_feed_execution($feed, $form_id, $entry_id, (string) ($feed['integration'] ?? ''), $result);

            if (is_wp_error($result)) {
                return $result;
            }
        }

        foreach ($async_feeds as $feed) {
            wp_schedule_single_event(time(), 'gorilla_forms_process_feed', [
                $feed['id'], $form_id, $entry_id,
            ]);
        }

        return true;
    }

    /**
     * Process a single feed (called by WP cron for async feeds).
     */
    public static function process_single(int $feed_id, int $form_id, int $entry_id): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $feed_row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_feeds WHERE id = %d", $feed_id),
            ARRAY_A
        );
        if (!$feed_row) {
            return;
        }

        $feed = [
            'id'                => (int) $feed_row['id'],
            'form_id'           => (int) $feed_row['form_id'],
            'integration'       => $feed_row['integration'],
            'feed_name'         => $feed_row['feed_name'],
            'config'            => json_decode($feed_row['config_data'], true) ?: [],
            'conditional_logic' => json_decode($feed_row['conditional_logic'], true),
        ];

        $registry    = GorillaForms_Integration_Registry::instance();
        $integration = $registry->get($feed['integration']);
        if (!$integration) {
            return;
        }

        $entry = gorilla_forms_get_entry($form_id, $entry_id);
        $form  = gorilla_forms_get_form($form_id);
        if (!$entry || !$form) {
            return;
        }

        $result = $integration->process($entry, $feed, $form);
        self::log_feed_execution($feed, $form_id, $entry_id, $feed['integration'], $result);
    }

    /**
     * Get active feeds for a form, ordered by feed_order.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function get_active_feeds(int $form_id): array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_feeds WHERE form_id = %d AND is_active = 1 ORDER BY feed_order ASC", $form_id),
            ARRAY_A
        );
        if (!is_array($rows)) {
            return [];
        }

        return array_map(function ($row) {
            return [
                'id'                => (int) $row['id'],
                'form_id'           => (int) $row['form_id'],
                'integration'       => $row['integration'],
                'feed_name'         => $row['feed_name'],
                'config'            => json_decode($row['config_data'], true) ?: [],
                'conditional_logic' => json_decode($row['conditional_logic'], true),
            ];
        }, $rows);
    }

    /**
     * Log a feed execution result.
     *
     * @param array<string, mixed>       $feed           Feed data.
     * @param int                        $form_id        Form ID.
     * @param int                        $entry_id       Entry ID.
     * @param string                     $integration_id Integration ID.
     * @param array<string,mixed>|WP_Error $result       Result.
     */
    private static function log_feed_execution(array $feed, int $form_id, int $entry_id, string $integration_id, $result): void {
        global $wpdb;
        $is_error = is_wp_error($result);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert(gorilla_forms_table('feed_log'), [
            'feed_id'       => (int) $feed['id'],
            'form_id'       => $form_id,
            'entry_id'      => $entry_id,
            'integration'   => $integration_id,
            'status'        => $is_error ? 'failed' : 'success',
            'request_data'  => wp_json_encode($feed['config'] ?? []),
            'response_data' => $is_error ? '' : wp_json_encode($result),
            'error_message' => $is_error ? $result->get_error_message() : '',
            'created_at'    => current_time('mysql', true),
        ], ['%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s']);
    }
}

// Register the cron action for async feed processing
add_action('gorilla_forms_process_feed', ['GorillaForms_Feed_Processor', 'process_single'], 10, 3);
