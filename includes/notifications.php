<?php
/**
 * Notifications — send email notifications on form submission.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Queue notifications for a form submission.
 *
 * Called after entry is saved. Schedules async sending via WP cron.
 *
 * @param int                  $form_id  Form ID.
 * @param int                  $entry_id Entry ID.
 * @param array<string, mixed> $form     Form data.
 * @param array<string, mixed> $entry    Entry data.
 */
function gorilla_forms_queue_notifications(int $form_id, int $entry_id, array $form, array $entry): void {
    $schema        = isset($form['schema']) ? $form['schema'] : [];
    $notifications = isset($schema['notifications']) ? $schema['notifications'] : [];

    // Build field values for conditional logic evaluation
    $values = isset($entry['fields']) ? $entry['fields'] : [];

    foreach ($notifications as $notification) {
        if (empty($notification['isActive'])) {
            continue;
        }

        // Evaluate conditional logic if configured
        $conditional = $notification['conditionalLogic'] ?? null;
        if ($conditional && !empty($conditional['rules'])) {
            if (!gorilla_forms_evaluate_conditional_logic($conditional, $values)) {
                continue;
            }
        }

        // Schedule async send
        wp_schedule_single_event(
            time(),
            'gorilla_forms_send_notification_event',
            [$form_id, $entry_id, $notification['id']]
        );
    }
}

/**
 * Cron callback: send a single notification.
 *
 * @param int    $form_id         Form ID.
 * @param int    $entry_id        Entry ID.
 * @param string $notification_id Notification ID.
 */
function gorilla_forms_handle_notification_event(int $form_id, int $entry_id, string $notification_id): void {
    $form = gorilla_forms_get_form($form_id);
    if ($form === null) {
        return;
    }

    $entry = gorilla_forms_get_entry($form_id, $entry_id);
    if ($entry === null) {
        return;
    }

    $schema        = $form['schema'];
    $notifications = isset($schema['notifications']) ? $schema['notifications'] : [];
    $notification  = null;

    foreach ($notifications as $n) {
        if ($n['id'] === $notification_id) {
            $notification = $n;
            break;
        }
    }

    if ($notification === null) {
        return;
    }

    gorilla_forms_send_notification($notification, $entry, $form);
}
add_action('gorilla_forms_send_notification_event', 'gorilla_forms_handle_notification_event', 10, 3);

/**
 * Send a single email notification.
 *
 * @param array<string, mixed> $notification Notification config.
 * @param array<string, mixed> $entry        Entry data.
 * @param array<string, mixed> $form         Form data.
 * @return bool True on success.
 */
function gorilla_forms_send_notification(array $notification, array $entry, array $form): bool {
    $to       = sanitize_email(gorilla_forms_process_merge_tags($notification['to'] ?? '', $entry, $form));
    $subject  = str_replace(["\r", "\n"], '', gorilla_forms_process_merge_tags($notification['subject'] ?? '', $entry, $form));
    $body     = gorilla_forms_process_merge_tags($notification['body'] ?? '', $entry, $form);
    $from     = gorilla_forms_process_merge_tags($notification['from'] ?? '', $entry, $form);
    $reply_to = gorilla_forms_process_merge_tags($notification['replyTo'] ?? '', $entry, $form);

    if (empty($to)) {
        gorilla_forms_log_notification($form['id'], $entry['id'], $notification, 'failed', 'No recipient');
        return false;
    }

    $headers = ['Content-Type: text/html; charset=UTF-8'];

    if (!empty($from)) {
        // Sanitize to prevent email header injection via CRLF in merge tag output
        $from      = sanitize_email($from);
        $from_name = isset($form['title']) ? str_replace(["\r", "\n"], '', $form['title']) : 'Yakura Gorilla Forms';
        if (!empty($from)) {
            $headers[] = "From: {$from_name} <{$from}>";
        }
    }

    if (!empty($reply_to)) {
        // Sanitize to prevent email header injection
        $reply_to = sanitize_email($reply_to);
        if (!empty($reply_to)) {
            $headers[] = "Reply-To: {$reply_to}";
        }
    }

    /**
     * Filter notification before sending.
     *
     * @param array $notification Notification config.
     * @param array $entry        Entry data.
     * @param array $form         Form data.
     */
    // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
    $notification = apply_filters('gorilla_forms/notification/pre_send', $notification, $entry, $form);

    $sent = wp_mail($to, $subject, $body, $headers);

    $status = $sent ? 'sent' : 'failed';
    $error  = $sent ? '' : 'wp_mail returned false';

    gorilla_forms_log_notification($form['id'], $entry['id'], $notification, $status, $error);

    /**
     * Fires after notification is sent.
     *
     * @param array  $notification Notification config.
     * @param array  $entry        Entry data.
     * @param bool   $sent         Whether it was sent.
     */
    // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Slash-separated hooks are intentional.
    do_action('gorilla_forms/notification/sent', $notification, $entry, $sent);

    return $sent;
}

/**
 * Log a notification attempt.
 *
 * @param array<string, mixed> $notification Notification config.
 */
function gorilla_forms_log_notification(int $form_id, int $entry_id, array $notification, string $status, string $error = ''): void {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->insert(
        gorilla_forms_table('notification_log'),
        [
            'form_id'         => $form_id,
            'entry_id'        => $entry_id,
            'notification_id' => $notification['id'] ?? '',
            'channel'         => 'email',
            'recipient'       => $notification['to'] ?? '',
            'subject'         => $notification['subject'] ?? '',
            'status'          => $status,
            'error_message'   => $error,
            'attempts'        => 1,
            'sent_at'         => $status === 'sent' ? current_time('mysql', true) : null,
            'created_at'      => current_time('mysql', true),
        ]
    );
}
