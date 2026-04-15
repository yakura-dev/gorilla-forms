<?php
/**
 * Yakura Gorilla Forms — Uninstall
 *
 * Fired when the plugin is deleted via the WordPress admin.
 * Removes all plugin data: options, custom tables, and transients.
 *
 * @package GorillaForms
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Remove plugin options.
delete_option( 'gorilla_forms_settings' );
delete_option( 'gorilla_forms_db_version' );
delete_option( 'gorilla_forms_installed_at' );

// Remove all custom tables.
$gorilla_forms_tables = [
	'gf_forms',
	'gf_form_revisions',
	'gf_entry_meta',
	'gf_entry_notes',
	'gf_entry_events',
	'gf_drafts',
	'gf_notification_log',
	'gf_feeds',
	'gf_feed_log',
	'gf_analytics',
	'gf_coupons',
	'gf_partials',
	'gf_transactions',
	'gf_inventory',
	'gf_workflows',
	'gf_workflow_instances',
];

foreach ( $gorilla_forms_tables as $gorilla_forms_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- hardcoded table names during uninstall.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$gorilla_forms_table}" );
}

// Drop per-form entry tables (gf_entries_{id}).
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$gorilla_forms_entry_tables = $wpdb->get_col(
	$wpdb->prepare(
		"SHOW TABLES LIKE %s",
		$wpdb->esc_like( $wpdb->prefix . 'gf_entries_' ) . '%'
	)
);

foreach ( $gorilla_forms_entry_tables as $gorilla_forms_entry_table ) {
	$gorilla_forms_safe_table = esc_sql( $gorilla_forms_entry_table );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from SHOW TABLES.
	$wpdb->query( "DROP TABLE IF EXISTS `{$gorilla_forms_safe_table}`" );
}

// Clean up transients.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_gorilla_forms_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_gorilla_forms_' ) . '%'
	)
);
