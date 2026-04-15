<?php
/**
 * Database — table installer and dynamic entry table management.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Get a prefixed table name.
 *
 * @param string $table Short table name (e.g. 'forms').
 * @return string Full prefixed table name.
 */
function gorilla_forms_table(string $table): string {
    global $wpdb;
    return $wpdb->prefix . 'gf_' . $table;
}

/**
 * Get the entry table name for a specific form.
 *
 * @param int $form_id Form ID.
 * @return string Full prefixed entry table name.
 */
function gorilla_forms_entry_table(int $form_id): string {
    global $wpdb;
    return $wpdb->prefix . 'gf_entries_' . absint($form_id);
}

/**
 * Install all static database tables.
 *
 * Called on plugin activation and on admin_init when DB version changes.
 */
function gorilla_forms_install_tables(): void {
    global $wpdb;

    $charset_collate = $wpdb->get_charset_collate();

    // dbDelta requires:
    // - Each field on its own line
    // - KEY instead of INDEX
    // - Two spaces between PRIMARY KEY and the column definition
    // - No JSON column type (use LONGTEXT instead)
    $sql = "
CREATE TABLE {$wpdb->prefix}gf_forms (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(255) NOT NULL DEFAULT '',
  slug varchar(255) DEFAULT '',
  schema_data longtext NOT NULL,
  settings_data longtext DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'draft',
  version int(10) unsigned NOT NULL DEFAULT 1,
  entry_count int(10) unsigned NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_status (status),
  KEY idx_slug (slug)
) {$charset_collate};

CREATE TABLE {$wpdb->prefix}gf_form_revisions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  schema_data longtext NOT NULL,
  settings_data longtext DEFAULT '',
  version int(10) unsigned NOT NULL,
  created_by bigint(20) unsigned DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_form_version (form_id,version)
) {$charset_collate};

CREATE TABLE {$wpdb->prefix}gf_entry_meta (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  entry_id bigint(20) unsigned NOT NULL,
  meta_key varchar(255) NOT NULL DEFAULT '',
  meta_value longtext,
  PRIMARY KEY  (id),
  KEY idx_entry_meta (entry_id,meta_key),
  KEY idx_form_meta (form_id,meta_key)
) {$charset_collate};

CREATE TABLE {$wpdb->prefix}gf_entry_notes (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  entry_id bigint(20) unsigned NOT NULL,
  form_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned DEFAULT 0,
  note text NOT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_entry (entry_id)
) {$charset_collate};

CREATE TABLE {$wpdb->prefix}gf_entry_events (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  entry_id bigint(20) unsigned NOT NULL,
  form_id bigint(20) unsigned NOT NULL,
  event_type varchar(50) NOT NULL DEFAULT '',
  event_data longtext,
  user_id bigint(20) unsigned DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_entry_events (entry_id,event_type),
  KEY idx_form_events (form_id,event_type)
) {$charset_collate};

CREATE TABLE {$wpdb->prefix}gf_drafts (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  token varchar(64) NOT NULL DEFAULT '',
  draft_data longtext NOT NULL,
  files_data longtext,
  email varchar(255) DEFAULT '',
  user_id bigint(20) unsigned DEFAULT 0,
  current_page int(10) NOT NULL DEFAULT 1,
  expires_at datetime NOT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY idx_token (token),
  KEY idx_form_drafts (form_id),
  KEY idx_expires (expires_at)
) {$charset_collate};

CREATE TABLE {$wpdb->prefix}gf_notification_log (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  entry_id bigint(20) unsigned NOT NULL,
  notification_id varchar(64) DEFAULT '',
  channel varchar(20) NOT NULL DEFAULT 'email',
  recipient varchar(255) DEFAULT '',
  subject varchar(255) DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'queued',
  error_message text,
  attempts int(10) NOT NULL DEFAULT 0,
  sent_at datetime DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_entry_notifications (entry_id),
  KEY idx_status (status)
) {$charset_collate};

CREATE TABLE {$wpdb->prefix}gf_feeds (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  integration varchar(100) NOT NULL DEFAULT '',
  feed_name varchar(255) DEFAULT '',
  config_data longtext NOT NULL,
  conditional_logic longtext,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  feed_order int(10) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_form_feeds (form_id,integration)
) {$charset_collate};

CREATE TABLE {$wpdb->prefix}gf_analytics (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  session_id varchar(64) NOT NULL DEFAULT '',
  event_type varchar(20) NOT NULL DEFAULT '',
  field_id varchar(64) DEFAULT '',
  page_number int(10) DEFAULT NULL,
  duration_ms int(10) DEFAULT NULL,
  metadata longtext,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_form_analytics (form_id,event_type,created_at),
  KEY idx_session (session_id)
) {$charset_collate};

CREATE TABLE {$wpdb->prefix}gf_coupons (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  code varchar(100) NOT NULL,
  discount_type varchar(20) NOT NULL DEFAULT 'percentage',
  amount decimal(19,4) NOT NULL DEFAULT 0,
  min_purchase decimal(19,4) DEFAULT 0,
  max_uses int(10) DEFAULT 0,
  used_count int(10) NOT NULL DEFAULT 0,
  form_ids longtext,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  expires_at datetime DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY idx_code (code)
) $charset_collate;

CREATE TABLE {$wpdb->prefix}gf_partials (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  session_id varchar(64) NOT NULL,
  values_data longtext NOT NULL,
  current_page int(10) DEFAULT 1,
  email varchar(255) DEFAULT '',
  ip_address varchar(45) DEFAULT '',
  user_id bigint(20) unsigned DEFAULT 0,
  last_field_id varchar(64) DEFAULT '',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_form_session (form_id, session_id),
  KEY idx_form_created (form_id, created_at)
) $charset_collate;

CREATE TABLE {$wpdb->prefix}gf_feed_log (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  feed_id bigint(20) unsigned NOT NULL,
  form_id bigint(20) unsigned NOT NULL,
  entry_id bigint(20) unsigned NOT NULL,
  integration varchar(100) NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  request_data longtext,
  response_data longtext,
  error_message text,
  duration_ms int(10) DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_feed (feed_id),
  KEY idx_entry (entry_id),
  KEY idx_status (status)
) $charset_collate;

CREATE TABLE {$wpdb->prefix}gf_transactions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  entry_id bigint(20) unsigned NOT NULL,
  integration varchar(100) NOT NULL,
  transaction_id varchar(255) NOT NULL,
  type varchar(20) NOT NULL DEFAULT 'payment',
  status varchar(20) NOT NULL DEFAULT 'pending',
  amount decimal(19,4) NOT NULL DEFAULT 0,
  currency varchar(3) NOT NULL DEFAULT 'USD',
  customer_id varchar(255) DEFAULT '',
  subscription_id varchar(255) DEFAULT '',
  metadata longtext,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_form (form_id),
  KEY idx_entry (entry_id),
  KEY idx_transaction (transaction_id),
  KEY idx_status (status)
) $charset_collate;

CREATE TABLE {$wpdb->prefix}gf_inventory (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  field_id varchar(64) NOT NULL,
  variant_id varchar(64) DEFAULT '',
  stock int(10) NOT NULL DEFAULT 0,
  reserved int(10) NOT NULL DEFAULT 0,
  sold int(10) NOT NULL DEFAULT 0,
  sold_out_action varchar(20) DEFAULT 'hide',
  PRIMARY KEY  (id),
  KEY idx_form_field (form_id, field_id)
) $charset_collate;

CREATE TABLE {$wpdb->prefix}gf_workflows (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  name varchar(255) NOT NULL DEFAULT '',
  steps_data longtext NOT NULL,
  is_active tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_form (form_id)
) $charset_collate;

CREATE TABLE {$wpdb->prefix}gf_workflow_instances (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  workflow_id bigint(20) unsigned NOT NULL,
  form_id bigint(20) unsigned NOT NULL,
  entry_id bigint(20) unsigned NOT NULL,
  current_step int(10) NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'pending',
  assigned_to bigint(20) unsigned DEFAULT 0,
  due_date datetime DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_form_entry (form_id, entry_id),
  KEY idx_assigned (assigned_to, status)
) $charset_collate;
";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);

    update_option('gorilla_forms_db_version', GORILLA_FORMS_DB_VERSION);
}

/**
 * Check if DB needs upgrading and run installer.
 */
function gorilla_forms_maybe_upgrade_db(): void {
    $installed = (string) get_option('gorilla_forms_db_version', '0');
    if (version_compare($installed, GORILLA_FORMS_DB_VERSION, '<')) {
        gorilla_forms_install_tables();
    }
}
add_action('admin_init', 'gorilla_forms_maybe_upgrade_db');

/**
 * Map a field type to its SQL column type.
 *
 * @param string $type  Field type.
 * @return string SQL column definition.
 */
function gorilla_forms_get_sql_type(string $type): string {
    $map = [
        'text'         => 'varchar(255)',
        'email'        => 'varchar(255)',
        'url'          => 'varchar(2048)',
        'phone'        => 'varchar(50)',
        'hidden'       => 'varchar(255)',
        'textarea'     => 'text',
        'number'       => 'decimal(19,4)',
        'toggle'       => 'tinyint(1)',
        'select'       => 'varchar(255)',
        'radio'        => 'varchar(255)',
        'checkbox'     => 'longtext',
        'date'         => 'date',
        'time'         => 'time',
        'datetime'     => 'datetime',
        'name'         => 'longtext',
        'address'      => 'longtext',
        'file_upload'  => 'longtext',
        'signature'    => 'longtext',
        'repeater'     => 'longtext',
        'rich_text'    => 'longtext',
        'rating'       => 'int(10)',
        'slider'       => 'decimal(19,4)',
        'nps'          => 'int(10)',
        'color_picker' => 'varchar(20)',
        'matrix'       => 'longtext',
        'ranking'      => 'longtext',
        'product'      => 'longtext',
        'quantity'     => 'int(10)',
        'coupon'       => 'longtext',
        'total'        => 'longtext',
    ];

    return isset($map[$type]) ? $map[$type] : 'longtext';
}

/**
 * Create the entry table for a specific form.
 *
 * @param int                            $form_id Form ID.
 * @param array<int, array<string, mixed>> $fields  Field definitions.
 * @return bool True on success.
 */
function gorilla_forms_create_entry_table(int $form_id, array $fields): bool {
    global $wpdb;

    $charset_collate = $wpdb->get_charset_collate();
    $columns         = gorilla_forms_build_field_columns($fields);
    $form_id_safe    = absint($form_id);

    $sql = "CREATE TABLE {$wpdb->prefix}gf_entries_{$form_id_safe} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  status varchar(20) NOT NULL DEFAULT 'active',
  is_read tinyint(1) NOT NULL DEFAULT 0,
  is_starred tinyint(1) NOT NULL DEFAULT 0,
  ip_address varchar(45) DEFAULT '',
  user_agent text,
  user_id bigint(20) unsigned DEFAULT 0,
  source_url varchar(2048) DEFAULT '',
  payment_status varchar(20) DEFAULT '',
  payment_amount decimal(19,4) DEFAULT NULL,
  payment_currency varchar(3) DEFAULT '',
  transaction_id varchar(255) DEFAULT '',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  {$columns}
  PRIMARY KEY  (id),
  KEY idx_status (status),
  KEY idx_created (created_at),
  KEY idx_user (user_id)
) {$charset_collate};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);

    // Verify the table was created.
    $expected_table = gorilla_forms_entry_table($form_id);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $result = $wpdb->get_var(
        $wpdb->prepare('SHOW TABLES LIKE %s', $expected_table)
    );
    return $result === $expected_table;
}

/**
 * Alter the entry table when form fields change.
 *
 * @param int                            $form_id    Form ID.
 * @param array<int, array<string, mixed>> $new_fields New field definitions.
 * @return bool True on success.
 */
function gorilla_forms_alter_entry_table(int $form_id, array $new_fields): bool {
    global $wpdb;

    $form_id_safe   = absint($form_id);
    $expected_table = gorilla_forms_entry_table($form_id);
    $reserved_cols  = gorilla_forms_get_reserved_entry_columns();

    // Check if table exists.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $exists = $wpdb->get_var(
        $wpdb->prepare('SHOW TABLES LIKE %s', $expected_table)
    );
    if ($exists !== $expected_table) {
        return gorilla_forms_create_entry_table($form_id, $new_fields);
    }

    // Get existing columns.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $existing_columns = $wpdb->get_col("SHOW COLUMNS FROM `{$wpdb->prefix}gf_entries_{$form_id_safe}`");

    foreach ($new_fields as $field) {
        if (!isset($field['id'], $field['type'])) {
            continue;
        }

        // Skip layout fields — they don't store data.
        if (gorilla_forms_is_layout_field($field['type'])) {
            continue;
        }

        $col_name = sanitize_key($field['id']);
        if ($col_name === '' || in_array($col_name, $reserved_cols, true)) {
            continue;
        }
        if (in_array($col_name, $existing_columns, true)) {
            continue;
        }

        $sql_type  = gorilla_forms_get_sql_type($field['type']);
        $safe_col  = esc_sql($col_name);
        $safe_type = esc_sql($sql_type);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query("ALTER TABLE `{$wpdb->prefix}gf_entries_{$form_id_safe}` ADD COLUMN `{$safe_col}` {$safe_type} DEFAULT NULL");
    }

    return true;
}

/**
 * Build the SQL column definitions from field array.
 *
 * @param array<int, array<string, mixed>> $fields Field definitions.
 * @return string SQL column definitions string.
 */
function gorilla_forms_build_field_columns(array $fields): string {
    $columns       = [];
    $reserved_cols = gorilla_forms_get_reserved_entry_columns();

    foreach ($fields as $field) {
        if (!isset($field['id'], $field['type'])) {
            continue;
        }

        // Skip layout fields — they don't store data.
        if (gorilla_forms_is_layout_field($field['type'])) {
            continue;
        }

        $col_name = sanitize_key($field['id']);
        if ($col_name === '' || in_array($col_name, $reserved_cols, true)) {
            continue;
        }
        $sql_type  = gorilla_forms_get_sql_type($field['type']);
        $columns[] = "  {$col_name} {$sql_type} DEFAULT NULL,";
    }

    return implode("\n", $columns);
}

/**
 * Check if a field type is a layout-only field (stores no data).
 *
 * @param string $type Field type.
 * @return bool True if layout field.
 */
function gorilla_forms_is_layout_field(string $type): bool {
    return in_array($type, ['section', 'page_break', 'group', 'columns', 'html', 'spacer'], true);
}
