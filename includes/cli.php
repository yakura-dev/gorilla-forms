<?php
/**
 * WP-CLI commands for Yakura Gorilla Forms.
 *
 * @package GorillaForms
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

/**
 * Manage Yakura Gorilla Forms forms.
 */
class GorillaForms_Form_CLI extends WP_CLI_Command {

    /**
     * Lists all forms.
     *
     * ## OPTIONS
     *
     * [--status=<status>]
     * : Filter by status (draft, published, archived).
     *
     * [--per_page=<per_page>]
     * : Number of forms per page. Default: 20.
     *
     * [--page=<page>]
     * : Page number. Default: 1.
     *
     * [--format=<format>]
     * : Output format (table, json, csv, yaml). Default: table.
     *
     * ## EXAMPLES
     *
     *     wp yakura-gorilla-forms form list
     *     wp yakura-gorilla-forms form list --status=published
     *
     * @subcommand list
     */
    public function list_($args, $assoc_args) {
        $query_args = [
            'status'   => isset($assoc_args['status']) ? $assoc_args['status'] : '',
            'per_page' => isset($assoc_args['per_page']) ? (int) $assoc_args['per_page'] : 20,
            'page'     => isset($assoc_args['page']) ? (int) $assoc_args['page'] : 1,
        ];

        $result = gorilla_forms_get_forms($query_args);
        $items  = $result['items'];

        if (empty($items)) {
            WP_CLI::warning('No forms found.');
            return;
        }

        $format = isset($assoc_args['format']) ? $assoc_args['format'] : 'table';

        \WP_CLI\Utils\format_items(
            $format,
            $items,
            ['id', 'title', 'status', 'entry_count', 'created_at']
        );
    }

    /**
     * Gets details of a specific form.
     *
     * ## OPTIONS
     *
     * <id>
     * : The form ID.
     *
     * [--format=<format>]
     * : Output format (table, json, yaml). Default: table.
     *
     * ## EXAMPLES
     *
     *     wp yakura-gorilla-forms form get 1
     *     wp yakura-gorilla-forms form get 1 --format=json
     *
     * @subcommand get
     */
    public function get($args, $assoc_args) {
        $id   = (int) $args[0];
        $form = gorilla_forms_get_form($id);

        if ($form === null) {
            WP_CLI::error("Form #{$id} not found.");
        }

        $format = isset($assoc_args['format']) ? $assoc_args['format'] : 'table';

        if ($format === 'json') {
            WP_CLI::log(wp_json_encode($form, JSON_PRETTY_PRINT));
        } elseif ($format === 'yaml') {
            \WP_CLI\Utils\format_items('yaml', [$form], array_keys($form));
        } else {
            $flat = [];
            foreach ($form as $key => $value) {
                $flat[] = [
                    'Field' => $key,
                    'Value' => is_array($value) ? wp_json_encode($value) : $value,
                ];
            }
            \WP_CLI\Utils\format_items('table', $flat, ['Field', 'Value']);
        }
    }

    /**
     * Creates a new form.
     *
     * ## OPTIONS
     *
     * --title=<title>
     * : The form title (required).
     *
     * ## EXAMPLES
     *
     *     wp yakura-gorilla-forms form create --title="Contact Form"
     *
     * @subcommand create
     */
    public function create($args, $assoc_args) {
        if (empty($assoc_args['title'])) {
            WP_CLI::error('The --title flag is required.');
        }

        $result = gorilla_forms_create_form(['title' => $assoc_args['title']]);

        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }

        WP_CLI::success("Form created with ID: {$result}");
    }

    /**
     * Deletes a form.
     *
     * ## OPTIONS
     *
     * <id>
     * : The form ID.
     *
     * [--force]
     * : Permanently delete instead of archiving.
     *
     * ## EXAMPLES
     *
     *     wp yakura-gorilla-forms form delete 1
     *     wp yakura-gorilla-forms form delete 1 --force
     *
     * @subcommand delete
     */
    public function delete($args, $assoc_args) {
        $id    = (int) $args[0];
        $force = isset($assoc_args['force']) ? true : false;

        $success = gorilla_forms_delete_form($id, $force);

        if (!$success) {
            WP_CLI::error("Failed to delete form #{$id}.");
        }

        if ($force) {
            WP_CLI::success("Form #{$id} permanently deleted.");
        } else {
            WP_CLI::success("Form #{$id} archived.");
        }
    }

    /**
     * Duplicates a form.
     *
     * ## OPTIONS
     *
     * <id>
     * : The source form ID.
     *
     * ## EXAMPLES
     *
     *     wp yakura-gorilla-forms form duplicate 1
     *
     * @subcommand duplicate
     */
    public function duplicate($args, $assoc_args) {
        $id = (int) $args[0];

        $result = gorilla_forms_duplicate_form($id);

        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }

        WP_CLI::success("Form #{$id} duplicated. New form ID: {$result}");
    }

    /**
     * Exports a form as JSON.
     *
     * ## OPTIONS
     *
     * <id>
     * : The form ID.
     *
     * ## EXAMPLES
     *
     *     wp yakura-gorilla-forms form export 1
     *     wp yakura-gorilla-forms form export 1 > form.json
     *
     * @subcommand export
     */
    public function export($args, $assoc_args) {
        $id   = (int) $args[0];
        $data = gorilla_forms_export_form_json($id);

        if (empty($data)) {
            WP_CLI::error("Form #{$id} not found.");
        }

        WP_CLI::log(wp_json_encode($data, JSON_PRETTY_PRINT));
    }

    /**
     * Imports a form from a JSON file.
     *
     * ## OPTIONS
     *
     * <file>
     * : Path to the JSON file.
     *
     * ## EXAMPLES
     *
     *     wp yakura-gorilla-forms form import form.json
     *
     * @subcommand import
     */
    public function import($args, $assoc_args) {
        $file = $args[0];

        if (!file_exists($file)) {
            WP_CLI::error("File not found: {$file}");
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local file.
        $contents = file_get_contents($file);
        $data     = json_decode($contents, true);

        if ($data === null) {
            WP_CLI::error('Invalid JSON file.');
        }

        $result = gorilla_forms_import_form_json($data);

        if (is_wp_error($result)) {
            WP_CLI::error($result->get_error_message());
        }

        WP_CLI::success("Form imported with ID: {$result}");
    }
}

/**
 * Manage Yakura Gorilla Forms entries.
 */
// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
class GorillaForms_Entry_CLI extends WP_CLI_Command {

    /**
     * Lists entries for a form.
     *
     * ## OPTIONS
     *
     * <form_id>
     * : The form ID.
     *
     * [--format=<format>]
     * : Output format (table, json, csv, yaml). Default: table.
     *
     * ## EXAMPLES
     *
     *     wp yakura-gorilla-forms entry list 1
     *     wp yakura-gorilla-forms entry list 1 --format=json
     *
     * @subcommand list
     */
    public function list_($args, $assoc_args) {
        $form_id = (int) $args[0];

        $result = gorilla_forms_get_entries($form_id);
        $items  = $result['items'];

        if (empty($items)) {
            WP_CLI::warning("No entries found for form #{$form_id}.");
            return;
        }

        $format = isset($assoc_args['format']) ? $assoc_args['format'] : 'table';

        \WP_CLI\Utils\format_items(
            $format,
            $items,
            ['id', 'status', 'is_read', 'is_starred', 'created_at']
        );
    }

    /**
     * Exports entries for a form as CSV.
     *
     * ## OPTIONS
     *
     * <form_id>
     * : The form ID.
     *
     * [--output=<file>]
     * : File path to write CSV output to.
     *
     * ## EXAMPLES
     *
     *     wp yakura-gorilla-forms entry export 1
     *     wp yakura-gorilla-forms entry export 1 --output=entries.csv
     *
     * @subcommand export
     */
    public function export($args, $assoc_args) {
        $form_id = (int) $args[0];
        $output  = isset($assoc_args['output']) ? $assoc_args['output'] : '';

        if (!empty($output)) {
            ob_start();
            gorilla_forms_export_entries_csv($form_id);
            $csv = ob_get_clean();
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing local file.
            file_put_contents($output, $csv);
            WP_CLI::success("Entries exported to {$output}");
        } else {
            gorilla_forms_export_entries_csv($form_id);
        }
    }
}

/**
 * Manage Yakura Gorilla Forms database.
 */
// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
class GorillaForms_DB_CLI extends WP_CLI_Command {

    /**
     * Installs or upgrades database tables.
     *
     * ## EXAMPLES
     *
     *     wp yakura-gorilla-forms db install
     *
     * @subcommand install
     */
    public function install($args, $assoc_args) {
        gorilla_forms_install_tables();
        WP_CLI::success('Database tables installed successfully.');
    }

    /**
     * Shows database status.
     *
     * ## EXAMPLES
     *
     *     wp yakura-gorilla-forms db status
     *
     * @subcommand status
     */
    public function status($args, $assoc_args) {
        global $wpdb;

        $db_version = get_option('gorilla_forms_db_version', 'Not set');
        WP_CLI::log("DB Version: {$db_version}");

        $tables = [
            'forms'            => gorilla_forms_table('forms'),
            'form_revisions'   => gorilla_forms_table('form_revisions'),
            'feeds'            => gorilla_forms_table('feeds'),
            'entry_meta'       => gorilla_forms_table('entry_meta'),
            'entry_notes'      => gorilla_forms_table('entry_notes'),
            'entry_events'     => gorilla_forms_table('entry_events'),
            'notification_log' => gorilla_forms_table('notification_log'),
            'drafts'           => gorilla_forms_table('drafts'),
            'analytics'        => gorilla_forms_table('analytics'),
        ];

        $rows = [];
        foreach ($tables as $name => $table_name) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name));
            if ($exists === $table_name) {
                // Table name is from a hardcoded list and verified by SHOW TABLES above.
                $safe_table = esc_sql($table_name);
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $count  = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$safe_table}`");
                $rows[] = [
                    'Table'     => $name,
                    'Full Name' => $table_name,
                    'Rows'      => $count,
                ];
            } else {
                $rows[] = [
                    'Table'     => $name,
                    'Full Name' => $table_name,
                    'Rows'      => '(not found)',
                ];
            }
        }

        \WP_CLI\Utils\format_items('table', $rows, ['Table', 'Full Name', 'Rows']);
    }
}

WP_CLI::add_command('yakura-gorilla-forms form', 'GorillaForms_Form_CLI');
WP_CLI::add_command('yakura-gorilla-forms entry', 'GorillaForms_Entry_CLI');
WP_CLI::add_command('yakura-gorilla-forms db', 'GorillaForms_DB_CLI');
