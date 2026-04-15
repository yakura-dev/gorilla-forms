<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * @return array<string, mixed>|WP_Error
 */
function gorilla_forms_process_refund(int $form_id, int $entry_id, float $amount = 0, string $reason = '') {
    global $wpdb;
    // Find the latest refundable transaction (completed or partially_refunded)
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $transaction = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$wpdb->prefix}gf_transactions WHERE form_id = %d AND entry_id = %d AND status IN ('completed', 'partially_refunded') AND type = 'payment' ORDER BY created_at DESC LIMIT 1", $form_id, $entry_id),
        ARRAY_A
    );

    if (!$transaction) {
        return new WP_Error('no_transaction', __('No refundable payment found for this entry.', 'yakura-gorilla-forms'), ['status' => 404]);
    }

    // Validate refund amount does not exceed original transaction amount
    $original_amount = (float) $transaction['amount'];
    if ($amount > 0 && $amount > $original_amount) {
        return new WP_Error('refund_exceeds_payment', __('Refund amount cannot exceed the original payment amount.', 'yakura-gorilla-forms'), ['status' => 400]);
    }

    // Atomically mark as refund_pending to prevent double refunds
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $locked = $wpdb->query(
        $wpdb->prepare("UPDATE {$wpdb->prefix}gf_transactions SET status = 'refund_pending' WHERE id = %d AND status IN ('completed', 'partially_refunded')", $transaction['id'])
    );
    if (!$locked) {
        return new WP_Error('refund_in_progress', __('A refund is already being processed for this payment.', 'yakura-gorilla-forms'), ['status' => 409]);
    }

    // phpcs:ignore Squiz.PHP.CommentedOutCode.Found -- Status values: completed, partially_refunded.
    $original_status = $transaction['status']; // 'completed' or 'partially_refunded'

    $registry    = GorillaForms_Integration_Registry::instance();
    $integration = $registry->get($transaction['integration']);
    if (!$integration || !($integration instanceof GorillaForms_Payment_Integration)) {
        // Restore original status since we couldn't process
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(gorilla_forms_table('transactions'), ['status' => $original_status], ['id' => $transaction['id']]);
        return new WP_Error('invalid_integration', __('Payment integration not found.', 'yakura-gorilla-forms'), ['status' => 400]);
    }

    $result = $integration->process_refund($transaction['transaction_id'], $amount, $reason);
    if (is_wp_error($result)) {
        // Restore original status on failure
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(gorilla_forms_table('transactions'), ['status' => $original_status], ['id' => $transaction['id']]);
        return $result;
    }

    // Update transaction status to final refund state
    $new_status = ($amount > 0 && $amount < (float) $transaction['amount']) ? 'partially_refunded' : 'refunded';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->update(gorilla_forms_table('transactions'), ['status' => $new_status], ['id' => $transaction['id']]);

    // Update entry payment status
    gorilla_forms_update_entry($form_id, $entry_id, ['payment_status' => $new_status]);

    // Log the refund as a new transaction record
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->insert(gorilla_forms_table('transactions'), [
        'form_id'        => $form_id,
        'entry_id'       => $entry_id,
        'integration'    => $transaction['integration'],
        'transaction_id' => $result['refund_id'] ?? '',
        'type'           => 'refund',
        'status'         => 'completed',
        'amount'         => $amount > 0 ? $amount : (float) $transaction['amount'],
        'currency'       => $transaction['currency'],
        'metadata'       => wp_json_encode($result),
        'created_at'     => current_time('mysql', true),
    ]);

    // Restore inventory if applicable
    gorilla_forms_log_entry_event($form_id, $entry_id, 'refunded', ['amount' => $amount, 'reason' => $reason]);

    return $result;
}
