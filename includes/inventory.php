<?php
if (!defined('ABSPATH')) {
    exit;
}

function gorilla_forms_check_stock(int $form_id, string $field_id, int $qty, string $variant_id = ''): true|WP_Error {
    if ($qty <= 0) {
        return new WP_Error('invalid_quantity', __('Quantity must be greater than zero.', 'yakura-gorilla-forms'), ['status' => 400]);
    }
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $wpdb->get_row(
        $wpdb->prepare("SELECT stock, sold FROM {$wpdb->prefix}gf_inventory WHERE form_id = %d AND field_id = %s AND variant_id = %s", $form_id, $field_id, $variant_id)
    );
    if (!$row) {
        return true; // No inventory tracking for this product
    }
    $available = (int) $row->stock - (int) $row->sold;
    if ($qty > $available) {
        /* translators: %d: number of items available */
        return new WP_Error('out_of_stock', sprintf(__('Only %d items available.', 'yakura-gorilla-forms'), $available), ['status' => 400]);
    }
    return true;
}

/**
 * Atomically decrement stock. Uses conditional UPDATE to prevent overselling.
 *
 * @return bool True if stock was successfully decremented, false if insufficient stock.
 */
function gorilla_forms_decrement_stock(int $form_id, string $field_id, int $qty, string $variant_id = ''): bool {
    if ($qty <= 0) {
        return false;
    }
    global $wpdb;
    // Atomic: only succeeds if enough stock is available (stock - sold >= qty)
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $affected = $wpdb->query(
        $wpdb->prepare("UPDATE {$wpdb->prefix}gf_inventory SET sold = sold + %d WHERE form_id = %d AND field_id = %s AND variant_id = %s AND (stock - sold) >= %d", $qty, $form_id, $field_id, $variant_id, $qty)
    );
    return $affected > 0;
}

function gorilla_forms_increment_stock(int $form_id, string $field_id, int $qty, string $variant_id = ''): void {
    if ($qty <= 0) {
        return;
    }
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare("UPDATE {$wpdb->prefix}gf_inventory SET sold = GREATEST(0, sold - %d) WHERE form_id = %d AND field_id = %s AND variant_id = %s", $qty, $form_id, $field_id, $variant_id)
    );
}

function gorilla_forms_set_stock(int $form_id, string $field_id, int $stock, string $variant_id = '', string $sold_out_action = 'hide'): void {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $existing = $wpdb->get_var(
        $wpdb->prepare("SELECT id FROM {$wpdb->prefix}gf_inventory WHERE form_id = %d AND field_id = %s AND variant_id = %s", $form_id, $field_id, $variant_id)
    );
    if ($existing) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(gorilla_forms_table('inventory'), ['stock' => $stock, 'sold_out_action' => $sold_out_action], ['id' => $existing]);
    } else {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert(gorilla_forms_table('inventory'), [
            'form_id'         => $form_id,
            'field_id'        => $field_id,
            'variant_id'      => $variant_id,
            'stock'           => $stock,
            'sold'            => 0,
            'reserved'        => 0,
            'sold_out_action' => $sold_out_action,
        ]);
    }
}
