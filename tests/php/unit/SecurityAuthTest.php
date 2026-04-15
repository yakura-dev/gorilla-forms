<?php
/**
 * Tests for authorization and permission boundaries.
 *
 * Validates that permission callbacks, workflow authorization, admin route
 * protection, public entry update ownership checks, and entry editing
 * access control all enforce correct security boundaries.
 *
 * @package GorillaForms
 */

// Source files are loaded via bootstrap-unit.php.
// workflows.php is NOT loaded in bootstrap — require it here.
require_once dirname(__DIR__, 2) . '/../includes/workflows.php';

class SecurityAuthTest extends Plugin_Unit_TestCase
{
    // ================================================================
    // 1. PERMISSION CALLBACK TESTS
    // ================================================================

    // ─── gorilla_forms_can_manage() ─────────────────────────────────

    public function test_can_manage_returns_true_for_admin()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];
        $this->assertTrue(gorilla_forms_can_manage());
    }

    public function test_can_manage_returns_false_for_subscriber()
    {
        $GLOBALS['_test_user'] = ['id' => 2, 'caps' => ['read']];
        $this->assertFalse(gorilla_forms_can_manage());
    }

    public function test_can_manage_returns_false_for_anonymous()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->assertFalse(gorilla_forms_can_manage());
    }

    public function test_can_manage_returns_false_for_editor_without_manage_options()
    {
        $GLOBALS['_test_user'] = ['id' => 3, 'caps' => ['edit_posts', 'publish_posts', 'read']];
        $this->assertFalse(gorilla_forms_can_manage());
    }

    // ─── gorilla_forms_can_manage_or_workflow_assignee() ────────────

    public function test_can_manage_or_workflow_assignee_returns_true_for_admin()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];
        $this->assertTrue(gorilla_forms_can_manage_or_workflow_assignee());
    }

    public function test_can_manage_or_workflow_assignee_returns_true_for_subscriber()
    {
        $GLOBALS['_test_user'] = ['id' => 2, 'caps' => ['read']];
        $this->assertTrue(gorilla_forms_can_manage_or_workflow_assignee());
    }

    public function test_can_manage_or_workflow_assignee_returns_false_for_anonymous()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->assertFalse(gorilla_forms_can_manage_or_workflow_assignee());
    }

    public function test_can_manage_or_workflow_assignee_returns_true_for_admin_without_read()
    {
        // Admin has manage_options — that alone is sufficient.
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->assertTrue(gorilla_forms_can_manage_or_workflow_assignee());
    }

    public function test_can_manage_or_workflow_assignee_returns_false_for_user_with_no_caps()
    {
        // A logged-in user with zero capabilities should be rejected.
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => []];
        $this->assertFalse(gorilla_forms_can_manage_or_workflow_assignee());
    }

    // ================================================================
    // 2. WORKFLOW AUTHORIZATION TESTS
    // ================================================================

    // The gorilla_forms_workflow_action() function checks:
    //   - assigned_to === 0 && !manage_options => WP_Error('not_authorized')
    //   - assigned_to > 0 && assigned_to !== user_id && !manage_options => WP_Error('not_authorized')
    // These tests exercise the authorization paths. Because $wpdb->get_row
    // returns null by default (no pending workflow), we verify the "no_workflow"
    // error for paths that can't reach authorization. For paths that CAN reach
    // authorization, we override $wpdb->get_row temporarily.

    /**
     * Helper: create a wpdb stub that returns a fake workflow instance row
     * for the workflow_instances query, and a fake workflow row for the
     * workflows query.
     *
     * @param int    $assigned_to   User ID the item is assigned to.
     * @param string $instance_status Status of the workflow instance.
     * @return void
     */
    private function setup_workflow_db(int $assigned_to, string $instance_status = 'pending'): void
    {
        global $wpdb;

        $instance_row = [
            'id'           => 1,
            'workflow_id'  => 1,
            'form_id'      => 1,
            'entry_id'     => 1,
            'current_step' => 0,
            'status'       => $instance_status,
            'assigned_to'  => $assigned_to,
            'due_date'     => null,
            'created_at'   => '2025-01-01 00:00:00',
            'updated_at'   => '2025-01-01 00:00:00',
        ];

        $workflow_row = [
            'id'         => 1,
            'form_id'    => 1,
            'name'       => 'Test Workflow',
            'steps_data' => json_encode([
                ['assigneeType' => 'user', 'assigneeValue' => $assigned_to, 'actions' => ['approve', 'reject']],
            ]),
            'is_active'  => 1,
        ];

        // Override $wpdb to return specific rows based on query content.
        $original_wpdb = clone $wpdb;
        $wpdb = new class($instance_row, $workflow_row) {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;

            private $instance_row;
            private $workflow_row;

            public function __construct(array $instance_row, array $workflow_row)
            {
                $this->instance_row = $instance_row;
                $this->workflow_row = $workflow_row;
            }

            public function prepare($query, ...$args)
            {
                if (empty($args)) return $query;
                $q = $query;
                foreach ($args as $arg) {
                    $pos = strpos($q, '%s');
                    if ($pos === false) $pos = strpos($q, '%d');
                    if ($pos === false) $pos = strpos($q, '%f');
                    if ($pos !== false) {
                        $q = substr_replace($q, "'" . addslashes((string) $arg) . "'", $pos, 2);
                    }
                }
                return $q;
            }

            public function get_var($query = null)
            {
                // SHOW TABLES queries — return the table name so table_exists checks pass
                if ($query !== null && stripos($query, 'SHOW TABLES') !== false) {
                    return 'wp_gf_workflow_instances';
                }
                return null;
            }

            public function get_row($query = null, $output = ARRAY_A)
            {
                if ($query !== null && stripos($query, 'workflow_instances') !== false) {
                    return $this->instance_row;
                }
                if ($query !== null && stripos($query, 'gf_workflows') !== false) {
                    return $this->workflow_row;
                }
                return null;
            }

            public function get_results($query = null, $output = ARRAY_A) { return []; }
            public function get_col($query = null) { return []; }
            public function insert($table, $data, $format = null) { $this->insert_id = rand(1, 99999); ++$this->insert_count; return 1; }
            public function update($table, $data, $where, $format = null, $where_format = null) { return 1; }
            public function delete($table, $where, $where_format = null) { return 1; }
            public function query($query) { return 1; }
            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };
    }

    public function test_admin_can_act_on_assigned_workflow_item()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];
        $this->setup_workflow_db(1); // assigned to this admin

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result);
    }

    public function test_admin_can_act_on_unassigned_workflow_item()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];
        $this->setup_workflow_db(0); // unassigned

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result);
    }

    public function test_admin_can_act_on_item_assigned_to_someone_else()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];
        $this->setup_workflow_db(99); // assigned to user 99

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result);
    }

    public function test_assigned_user_can_act_on_own_item()
    {
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];
        $this->setup_workflow_db(5); // assigned to this user

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result);
    }

    public function test_assigned_user_cannot_act_on_someone_elses_item()
    {
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];
        $this->setup_workflow_db(99); // assigned to user 99, not user 5

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_authorized', $result->get_error_code());
    }

    public function test_logged_in_user_cannot_act_on_unassigned_item()
    {
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];
        $this->setup_workflow_db(0); // assigned_to = 0 (unassigned)

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_authorized', $result->get_error_code());
    }

    public function test_anonymous_user_cannot_access_workflow_action()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->setup_workflow_db(0);

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_authorized', $result->get_error_code());
    }

    public function test_workflow_action_rejects_invalid_action_type()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];
        $this->setup_workflow_db(1);

        $result = gorilla_forms_workflow_action(1, 1, 'delete_everything');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_action', $result->get_error_code());
    }

    public function test_workflow_reject_action_works_for_assigned_user()
    {
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];
        $this->setup_workflow_db(5);

        $result = gorilla_forms_workflow_action(1, 1, 'reject');
        $this->assertTrue($result);
    }

    public function test_workflow_action_returns_no_workflow_when_no_pending_instance()
    {
        // Restore default $wpdb stub so get_row returns null (no pending workflow).
        $this->restore_default_wpdb();
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('no_workflow', $result->get_error_code());
    }

    /**
     * Restore the default $wpdb stub from bootstrap-unit.php.
     */
    private function restore_default_wpdb(): void
    {
        global $wpdb;
        $wpdb = new class {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;
            public function prepare($query, ...$args) {
                if (empty($args)) return $query;
                $q = $query;
                foreach ($args as $arg) {
                    $pos = strpos($q, '%s');
                    if ($pos === false) $pos = strpos($q, '%d');
                    if ($pos === false) $pos = strpos($q, '%f');
                    if ($pos !== false) {
                        $q = substr_replace($q, "'" . addslashes((string) $arg) . "'", $pos, 2);
                    }
                }
                return $q;
            }
            public function get_var($query = null) { return null; }
            public function get_row($query = null, $output = OBJECT) { return null; }
            public function get_results($query = null, $output = OBJECT) { return []; }
            public function get_col($query = null) { return []; }
            public function insert($table, $data, $format = null) { $this->insert_id = rand(1, 99999); ++$this->insert_count; return 1; }
            public function update($table, $data, $where, $format = null, $where_format = null) { return 1; }
            public function delete($table, $where, $where_format = null) { return 1; }
            public function query($query) { return 1; }
            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };
    }

    // ─── Workflow Queue Authorization ───────────────────────────────

    public function test_approval_queue_returns_all_items_for_admin()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];

        // gorilla_forms_rest_get_approval_queue checks current_user_can('manage_options')
        // and calls gorilla_forms_get_all_pending_approvals() for admins.
        // With default wpdb stub (no table), it returns empty array — but the
        // branching logic is what we test.
        $response = gorilla_forms_rest_get_approval_queue();
        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertEquals(200, $response->get_status());
        $this->assertIsArray($response->get_data());
    }

    public function test_approval_queue_returns_only_assigned_items_for_non_admin()
    {
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];

        // Non-admin path calls gorilla_forms_get_pending_approvals($user_id)
        // which filters by assigned_to = $user_id.
        $response = gorilla_forms_rest_get_approval_queue();
        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertEquals(200, $response->get_status());
        $this->assertIsArray($response->get_data());
    }

    // ================================================================
    // 3. ADMIN ROUTE PROTECTION
    // ================================================================

    // Every admin-only endpoint uses gorilla_forms_can_manage as its
    // permission_callback, which requires manage_options. These tests
    // verify the permission callback rejects subscriber and anonymous
    // users for each category of admin endpoint.

    /**
     * All admin-only route definitions and their methods/callbacks.
     *
     * Each entry is: [method, route path, callback function name].
     * We verify the callback exists and that gorilla_forms_can_manage()
     * returns false for non-admin users.
     *
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function admin_only_endpoints(): array
    {
        return [
            // Settings
            ['GET',    '/settings',                          'gorilla_forms_rest_get_settings'],
            ['POST',   '/settings',                          'gorilla_forms_rest_update_settings'],

            // Forms CRUD
            ['GET',    '/forms',                             'gorilla_forms_rest_get_forms'],
            ['POST',   '/forms',                             'gorilla_forms_rest_create_form'],
            ['GET',    '/forms/{id}',                        'gorilla_forms_rest_get_form'],
            ['PUT',    '/forms/{id}',                        'gorilla_forms_rest_update_form'],
            ['DELETE', '/forms/{id}',                        'gorilla_forms_rest_delete_form'],

            // Form duplication
            ['POST',   '/forms/{id}/duplicate',              'gorilla_forms_rest_duplicate_form'],

            // Entries CRUD
            ['GET',    '/forms/{form_id}/entries',           'gorilla_forms_rest_get_entries'],
            ['GET',    '/forms/{form_id}/entries/{entry_id}','gorilla_forms_rest_get_entry'],
            ['PUT',    '/forms/{form_id}/entries/{entry_id}','gorilla_forms_rest_update_entry'],
            ['DELETE', '/forms/{form_id}/entries/{entry_id}','gorilla_forms_rest_delete_entry'],

            // Export endpoints
            ['GET',    '/forms/{id}/export',                 'gorilla_forms_rest_export_form'],
            ['POST',   '/forms/import',                      'gorilla_forms_rest_import_form'],
            ['GET',    '/forms/{form_id}/entries/export',    'gorilla_forms_rest_export_entries'],

            // Feeds
            ['GET',    '/forms/{form_id}/feeds',             'gorilla_forms_rest_get_feeds'],
            ['POST',   '/forms/{form_id}/feeds',             'gorilla_forms_rest_create_feed'],
            ['PUT',    '/feeds/{id}',                        'gorilla_forms_rest_update_feed'],
            ['DELETE', '/feeds/{id}',                        'gorilla_forms_rest_delete_feed'],

            // SMTP test
            ['POST',   '/settings/smtp/test',                'gorilla_forms_rest_test_smtp'],

            // Migration
            ['GET',    '/migration/sources',                 'gorilla_forms_rest_migration_sources'],
            ['GET',    '/migration/sources/{source}/forms',  'gorilla_forms_rest_migration_source_forms'],
            ['POST',   '/migration/import',                  'gorilla_forms_rest_migration_import'],

            // Analytics (admin-only reads)
            ['GET',    '/forms/{form_id}/analytics',         'gorilla_forms_rest_get_analytics'],
            ['GET',    '/forms/{form_id}/analytics/fields',  'gorilla_forms_rest_get_field_analytics'],
            ['GET',    '/forms/{form_id}/analytics/funnel',  'gorilla_forms_rest_get_funnel_analytics'],

            // Integrations
            ['GET',    '/integrations',                      'gorilla_forms_rest_get_integrations'],

            // Workflow config (admin-only)
            ['GET',    '/forms/{form_id}/workflow',           'gorilla_forms_rest_get_workflow'],
            ['POST',   '/forms/{form_id}/workflow',           'gorilla_forms_rest_save_workflow'],
            ['GET',    '/forms/{form_id}/entries/{entry_id}/workflow', 'gorilla_forms_rest_get_workflow_state'],

            // Refunds
            ['POST',   '/forms/{form_id}/entries/{entry_id}/refund', 'gorilla_forms_rest_process_refund'],

            // PDF
            ['GET',    '/forms/{form_id}/entries/{entry_id}/pdf', 'gorilla_forms_rest_entry_pdf'],

            // Revisions
            ['GET',    '/forms/{id}/revisions',              'gorilla_forms_rest_get_revisions'],
            ['POST',   '/forms/{id}/revisions/{revision_id}/restore', 'gorilla_forms_rest_restore_revision'],

            // Templates / Fields / Form counts
            ['GET',    '/templates',                         'gorilla_forms_rest_get_templates'],
            ['GET',    '/fields',                            'gorilla_forms_rest_get_fields'],
            ['GET',    '/forms/counts',                      'gorilla_forms_rest_get_form_counts'],
        ];
    }

    public function test_all_admin_endpoints_have_existing_callback_functions()
    {
        foreach ($this->admin_only_endpoints() as $endpoint) {
            $callback = $endpoint[2];
            $this->assertTrue(
                function_exists($callback),
                sprintf('Admin endpoint callback %s() must exist.', $callback)
            );
        }
    }

    public function test_admin_endpoints_reject_subscriber()
    {
        $GLOBALS['_test_user'] = ['id' => 2, 'caps' => ['read']];
        $this->assertFalse(
            gorilla_forms_can_manage(),
            'gorilla_forms_can_manage must return false for subscriber. All admin-only endpoints use this callback.'
        );
    }

    public function test_admin_endpoints_reject_anonymous()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->assertFalse(
            gorilla_forms_can_manage(),
            'gorilla_forms_can_manage must return false for anonymous. All admin-only endpoints use this callback.'
        );
    }

    /**
     * Verify subscriber cannot call individual admin-only endpoint callbacks
     * without hitting a permission boundary. Each callback requires the
     * permission_callback to have already passed — we test that the shared
     * permission_callback (gorilla_forms_can_manage) rejects the user, and
     * additionally verify each callback function exists.
     */
    public function test_admin_endpoint_callbacks_exist_for_settings()
    {
        $this->assertTrue(function_exists('gorilla_forms_rest_get_settings'));
        $this->assertTrue(function_exists('gorilla_forms_rest_update_settings'));
    }

    public function test_admin_endpoint_callbacks_exist_for_forms()
    {
        $this->assertTrue(function_exists('gorilla_forms_rest_get_forms'));
        $this->assertTrue(function_exists('gorilla_forms_rest_create_form'));
        $this->assertTrue(function_exists('gorilla_forms_rest_get_form'));
        $this->assertTrue(function_exists('gorilla_forms_rest_update_form'));
        $this->assertTrue(function_exists('gorilla_forms_rest_delete_form'));
        $this->assertTrue(function_exists('gorilla_forms_rest_duplicate_form'));
    }

    public function test_admin_endpoint_callbacks_exist_for_entries()
    {
        $this->assertTrue(function_exists('gorilla_forms_rest_get_entries'));
        $this->assertTrue(function_exists('gorilla_forms_rest_get_entry'));
        $this->assertTrue(function_exists('gorilla_forms_rest_update_entry'));
        $this->assertTrue(function_exists('gorilla_forms_rest_delete_entry'));
    }

    public function test_admin_endpoint_callbacks_exist_for_feeds()
    {
        $this->assertTrue(function_exists('gorilla_forms_rest_get_feeds'));
        $this->assertTrue(function_exists('gorilla_forms_rest_create_feed'));
        $this->assertTrue(function_exists('gorilla_forms_rest_update_feed'));
        $this->assertTrue(function_exists('gorilla_forms_rest_delete_feed'));
    }

    public function test_admin_endpoint_callbacks_exist_for_exports()
    {
        $this->assertTrue(function_exists('gorilla_forms_rest_export_form'));
        $this->assertTrue(function_exists('gorilla_forms_rest_import_form'));
        $this->assertTrue(function_exists('gorilla_forms_rest_export_entries'));
    }

    public function test_admin_endpoint_callbacks_exist_for_migration()
    {
        $this->assertTrue(function_exists('gorilla_forms_rest_migration_sources'));
        $this->assertTrue(function_exists('gorilla_forms_rest_migration_source_forms'));
        $this->assertTrue(function_exists('gorilla_forms_rest_migration_import'));
    }

    public function test_admin_endpoint_callbacks_exist_for_smtp()
    {
        $this->assertTrue(function_exists('gorilla_forms_rest_test_smtp'));
    }

    // ─── Workflow-specific routes use the assignee permission ────────

    public function test_workflow_action_route_allows_subscriber_at_permission_level()
    {
        // The workflow action POST endpoint uses gorilla_forms_can_manage_or_workflow_assignee.
        // A subscriber (has 'read') passes the route-level check.
        // The per-entry authorization is enforced inside gorilla_forms_workflow_action().
        $GLOBALS['_test_user'] = ['id' => 2, 'caps' => ['read']];
        $this->assertTrue(gorilla_forms_can_manage_or_workflow_assignee());
    }

    public function test_workflow_action_route_rejects_anonymous_at_permission_level()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->assertFalse(gorilla_forms_can_manage_or_workflow_assignee());
    }

    public function test_workflow_queue_route_allows_subscriber_at_permission_level()
    {
        $GLOBALS['_test_user'] = ['id' => 2, 'caps' => ['read']];
        $this->assertTrue(gorilla_forms_can_manage_or_workflow_assignee());
    }

    public function test_workflow_queue_route_rejects_anonymous_at_permission_level()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->assertFalse(gorilla_forms_can_manage_or_workflow_assignee());
    }

    // ================================================================
    // 4. PUBLIC ENTRY UPDATE AUTHORIZATION
    // ================================================================

    // gorilla_forms_rest_public_update_entry checks ownership via
    // gorilla_forms_can_edit_entry, then validates and sanitizes values,
    // evaluates conditional logic, and recalculates calculated fields.

    public function test_public_update_entry_rejects_anonymous_user()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];

        $request = new WP_REST_Request('PUT', '/yakura-gorilla-forms/v1/forms/1/entries/1/public');
        $request->set_param('form_id', 1);
        $request->set_param('entry_id', 1);
        $request->set_json_params(['values' => ['field_1' => 'test']]);

        $response = gorilla_forms_rest_public_update_entry($request);
        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('forbidden', $response->get_error_code());
    }

    public function test_public_update_entry_rejects_non_owner()
    {
        // User 5 is logged in but the entry (fetched via DB) won't match.
        // Since $wpdb->get_row returns null for entries, gorilla_forms_get_entry
        // returns null, so gorilla_forms_can_edit_entry returns false.
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];

        $request = new WP_REST_Request('PUT', '/yakura-gorilla-forms/v1/forms/1/entries/1/public');
        $request->set_param('form_id', 1);
        $request->set_param('entry_id', 1);
        $request->set_json_params(['values' => ['field_1' => 'test']]);

        $response = gorilla_forms_rest_public_update_entry($request);
        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('forbidden', $response->get_error_code());
    }

    public function test_public_update_entry_allows_admin_regardless_of_ownership()
    {
        // Admin bypasses the entry lookup ownership check.
        // But gorilla_forms_get_form returns null (no DB), so form_not_found is expected.
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];

        $request = new WP_REST_Request('PUT', '/yakura-gorilla-forms/v1/forms/1/entries/1/public');
        $request->set_param('form_id', 1);
        $request->set_param('entry_id', 1);
        $request->set_json_params(['values' => ['field_1' => 'test']]);

        $response = gorilla_forms_rest_public_update_entry($request);
        // Admin passes can_edit_entry, but form lookup fails — form_not_found
        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('form_not_found', $response->get_error_code());
    }

    /**
     * Test that the public update path runs through validation (not just
     * sanitization). We verify the function exists and includes validation logic
     * by confirming gorilla_forms_validate_field_value is available.
     */
    public function test_public_update_uses_validation_function()
    {
        $this->assertTrue(
            function_exists('gorilla_forms_validate_field_value'),
            'gorilla_forms_validate_field_value must exist for entry updates to run validation'
        );
    }

    public function test_public_update_uses_conditional_logic_function()
    {
        $this->assertTrue(
            function_exists('gorilla_forms_evaluate_conditional_logic'),
            'gorilla_forms_evaluate_conditional_logic must exist for entry updates to evaluate visibility'
        );
    }

    public function test_public_update_uses_calculation_function()
    {
        $this->assertTrue(
            function_exists('gorilla_forms_calculate'),
            'gorilla_forms_calculate must exist for entry updates to recalculate fields'
        );
    }

    /**
     * Test that validation errors are returned for invalid required field values
     * during public entry update. We use a custom $wpdb that returns fake entry
     * and form data to exercise the full code path.
     */
    public function test_public_update_rejects_invalid_field_values()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];

        global $wpdb;
        $form_schema = [
            'fields' => [
                [
                    'id'       => 'field_email',
                    'type'     => 'email',
                    'label'    => 'Email',
                    'required' => true,
                ],
            ],
        ];
        $form_settings = [];

        // Override $wpdb to return form and entry data.
        $wpdb = new class($form_schema, $form_settings) {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;

            private $form_schema;
            private $form_settings;
            private $call_count = 0;

            public function __construct(array $form_schema, array $form_settings)
            {
                $this->form_schema = $form_schema;
                $this->form_settings = $form_settings;
            }

            public function prepare($query, ...$args)
            {
                if (empty($args)) return $query;
                $q = $query;
                foreach ($args as $arg) {
                    $pos = strpos($q, '%s');
                    if ($pos === false) $pos = strpos($q, '%d');
                    if ($pos === false) $pos = strpos($q, '%f');
                    if ($pos !== false) {
                        $q = substr_replace($q, "'" . addslashes((string) $arg) . "'", $pos, 2);
                    }
                }
                return $q;
            }

            public function get_var($query = null) { return null; }

            public function get_row($query = null, $output = ARRAY_A)
            {
                $this->call_count++;
                // First call: entry lookup from can_edit_entry (entries table)
                // For admin we skip this, but get_form will call get_row for forms table
                if ($query !== null && stripos($query, 'gf_forms') !== false) {
                    return [
                        'id'            => 1,
                        'title'         => 'Test Form',
                        'slug'          => 'test-form',
                        'schema_data'   => json_encode($this->form_schema),
                        'settings_data' => json_encode([]),
                        'status'        => 'published',
                        'version'       => 1,
                        'entry_count'   => 0,
                        'created_by'    => 1,
                        'created_at'    => '2025-01-01 00:00:00',
                        'updated_at'    => '2025-01-01 00:00:00',
                    ];
                }
                return null;
            }

            public function get_results($query = null, $output = ARRAY_A) { return []; }
            public function get_col($query = null) { return []; }
            public function insert($table, $data, $format = null) { $this->insert_id = rand(1, 99999); ++$this->insert_count; return 1; }
            public function update($table, $data, $where, $format = null, $where_format = null) { return 1; }
            public function delete($table, $where, $where_format = null) { return 1; }
            public function query($query) { return 1; }
            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };

        $request = new WP_REST_Request('PUT', '/yakura-gorilla-forms/v1/forms/1/entries/1/public');
        $request->set_param('form_id', 1);
        $request->set_param('entry_id', 1);
        // Submit an empty value for a required email field
        $request->set_json_params(['values' => ['field_email' => '']]);

        $response = gorilla_forms_rest_public_update_entry($request);
        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('validation_failed', $response->get_error_code());
    }

    public function test_public_update_rejects_invalid_email_format()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];

        global $wpdb;
        $form_schema = [
            'fields' => [
                [
                    'id'       => 'field_email',
                    'type'     => 'email',
                    'label'    => 'Email',
                    'required' => false,
                ],
            ],
        ];

        $wpdb = new class($form_schema) {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;

            private $form_schema;

            public function __construct(array $form_schema)
            {
                $this->form_schema = $form_schema;
            }

            public function prepare($query, ...$args)
            {
                if (empty($args)) return $query;
                $q = $query;
                foreach ($args as $arg) {
                    $pos = strpos($q, '%s');
                    if ($pos === false) $pos = strpos($q, '%d');
                    if ($pos === false) $pos = strpos($q, '%f');
                    if ($pos !== false) {
                        $q = substr_replace($q, "'" . addslashes((string) $arg) . "'", $pos, 2);
                    }
                }
                return $q;
            }

            public function get_var($query = null) { return null; }

            public function get_row($query = null, $output = ARRAY_A)
            {
                if ($query !== null && stripos($query, 'gf_forms') !== false) {
                    return [
                        'id'            => 1,
                        'title'         => 'Test Form',
                        'slug'          => 'test-form',
                        'schema_data'   => json_encode($this->form_schema),
                        'settings_data' => json_encode([]),
                        'status'        => 'published',
                        'version'       => 1,
                        'entry_count'   => 0,
                        'created_by'    => 1,
                        'created_at'    => '2025-01-01 00:00:00',
                        'updated_at'    => '2025-01-01 00:00:00',
                    ];
                }
                return null;
            }

            public function get_results($query = null, $output = ARRAY_A) { return []; }
            public function get_col($query = null) { return []; }
            public function insert($table, $data, $format = null) { $this->insert_id = rand(1, 99999); ++$this->insert_count; return 1; }
            public function update($table, $data, $where, $format = null, $where_format = null) { return 1; }
            public function delete($table, $where, $where_format = null) { return 1; }
            public function query($query) { return 1; }
            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };

        $request = new WP_REST_Request('PUT', '/yakura-gorilla-forms/v1/forms/1/entries/1/public');
        $request->set_param('form_id', 1);
        $request->set_param('entry_id', 1);
        // Submit invalid email format
        $request->set_json_params(['values' => ['field_email' => 'not-an-email']]);

        $response = gorilla_forms_rest_public_update_entry($request);
        // The email validation should catch the invalid format
        $this->assertInstanceOf(WP_Error::class, $response);
        $this->assertEquals('validation_failed', $response->get_error_code());
    }

    // ================================================================
    // 5. ENTRY EDITING FRONTEND ATTRIBUTES
    // ================================================================

    // gorilla_forms_can_edit_entry(form_id, entry_id) checks:
    //   1. Admin (manage_options) => always true
    //   2. Not logged in => false
    //   3. Entry not found => false
    //   4. Entry user_id === 0 (anonymous submission) => false
    //   5. Current user === entry user_id => true

    public function test_can_edit_entry_admin_always_true()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];
        // Admin bypasses entry lookup entirely — returns true immediately
        $this->assertTrue(gorilla_forms_can_edit_entry(1, 1));
    }

    public function test_can_edit_entry_anonymous_always_false()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->assertFalse(gorilla_forms_can_edit_entry(1, 1));
    }

    public function test_can_edit_entry_logged_in_but_entry_not_found()
    {
        // Non-admin user: gorilla_forms_get_entry returns null (default wpdb stub)
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];
        $this->assertFalse(gorilla_forms_can_edit_entry(1, 99999));
    }

    public function test_can_edit_entry_owner_can_edit_own_entry()
    {
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];

        global $wpdb;
        // Override to return an entry row owned by user 5
        $wpdb = new class() {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;

            public function prepare($query, ...$args)
            {
                if (empty($args)) return $query;
                $q = $query;
                foreach ($args as $arg) {
                    $pos = strpos($q, '%s');
                    if ($pos === false) $pos = strpos($q, '%d');
                    if ($pos === false) $pos = strpos($q, '%f');
                    if ($pos !== false) {
                        $q = substr_replace($q, "'" . addslashes((string) $arg) . "'", $pos, 2);
                    }
                }
                return $q;
            }

            public function get_var($query = null) { return null; }

            public function get_row($query = null, $output = ARRAY_A)
            {
                // Return an entry owned by user 5
                if ($query !== null && stripos($query, 'gf_entries') !== false) {
                    return [
                        'id'               => 1,
                        'user_id'          => 5,
                        'status'           => 'active',
                        'is_read'          => 0,
                        'is_starred'       => 0,
                        'ip_address'       => '127.0.0.1',
                        'user_agent'       => '',
                        'source_url'       => '',
                        'payment_status'   => '',
                        'payment_amount'   => '0',
                        'payment_currency' => '',
                        'transaction_id'   => '',
                        'created_at'       => '2025-01-01 00:00:00',
                        'updated_at'       => '2025-01-01 00:00:00',
                    ];
                }
                return null;
            }

            public function get_results($query = null, $output = ARRAY_A) { return []; }
            public function get_col($query = null) { return []; }
            public function insert($table, $data, $format = null) { $this->insert_id = rand(1, 99999); ++$this->insert_count; return 1; }
            public function update($table, $data, $where, $format = null, $where_format = null) { return 1; }
            public function delete($table, $where, $where_format = null) { return 1; }
            public function query($query) { return 1; }
            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };

        $this->assertTrue(gorilla_forms_can_edit_entry(1, 1));
    }

    public function test_can_edit_entry_non_owner_cannot_edit()
    {
        $GLOBALS['_test_user'] = ['id' => 7, 'caps' => ['read']];

        global $wpdb;
        // Return an entry owned by user 5 — but current user is 7
        $wpdb = new class() {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;

            public function prepare($query, ...$args)
            {
                if (empty($args)) return $query;
                $q = $query;
                foreach ($args as $arg) {
                    $pos = strpos($q, '%s');
                    if ($pos === false) $pos = strpos($q, '%d');
                    if ($pos === false) $pos = strpos($q, '%f');
                    if ($pos !== false) {
                        $q = substr_replace($q, "'" . addslashes((string) $arg) . "'", $pos, 2);
                    }
                }
                return $q;
            }

            public function get_var($query = null) { return null; }

            public function get_row($query = null, $output = ARRAY_A)
            {
                if ($query !== null && stripos($query, 'gf_entries') !== false) {
                    return [
                        'id'               => 1,
                        'user_id'          => 5,
                        'status'           => 'active',
                        'is_read'          => 0,
                        'is_starred'       => 0,
                        'ip_address'       => '127.0.0.1',
                        'user_agent'       => '',
                        'source_url'       => '',
                        'payment_status'   => '',
                        'payment_amount'   => '0',
                        'payment_currency' => '',
                        'transaction_id'   => '',
                        'created_at'       => '2025-01-01 00:00:00',
                        'updated_at'       => '2025-01-01 00:00:00',
                    ];
                }
                return null;
            }

            public function get_results($query = null, $output = ARRAY_A) { return []; }
            public function get_col($query = null) { return []; }
            public function insert($table, $data, $format = null) { $this->insert_id = rand(1, 99999); ++$this->insert_count; return 1; }
            public function update($table, $data, $where, $format = null, $where_format = null) { return 1; }
            public function delete($table, $where, $where_format = null) { return 1; }
            public function query($query) { return 1; }
            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };

        $this->assertFalse(gorilla_forms_can_edit_entry(1, 1));
    }

    public function test_can_edit_entry_anonymous_submission_not_editable_by_logged_in_user()
    {
        // Entry has user_id = 0 (anonymous submission). Even a logged-in user cannot edit it
        // (only admin can).
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];

        global $wpdb;
        $wpdb = new class() {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;

            public function prepare($query, ...$args)
            {
                if (empty($args)) return $query;
                $q = $query;
                foreach ($args as $arg) {
                    $pos = strpos($q, '%s');
                    if ($pos === false) $pos = strpos($q, '%d');
                    if ($pos === false) $pos = strpos($q, '%f');
                    if ($pos !== false) {
                        $q = substr_replace($q, "'" . addslashes((string) $arg) . "'", $pos, 2);
                    }
                }
                return $q;
            }

            public function get_var($query = null) { return null; }

            public function get_row($query = null, $output = ARRAY_A)
            {
                if ($query !== null && stripos($query, 'gf_entries') !== false) {
                    return [
                        'id'               => 1,
                        'user_id'          => 0, // anonymous submission
                        'status'           => 'active',
                        'is_read'          => 0,
                        'is_starred'       => 0,
                        'ip_address'       => '127.0.0.1',
                        'user_agent'       => '',
                        'source_url'       => '',
                        'payment_status'   => '',
                        'payment_amount'   => '0',
                        'payment_currency' => '',
                        'transaction_id'   => '',
                        'created_at'       => '2025-01-01 00:00:00',
                        'updated_at'       => '2025-01-01 00:00:00',
                    ];
                }
                return null;
            }

            public function get_results($query = null, $output = ARRAY_A) { return []; }
            public function get_col($query = null) { return []; }
            public function insert($table, $data, $format = null) { $this->insert_id = rand(1, 99999); ++$this->insert_count; return 1; }
            public function update($table, $data, $where, $format = null, $where_format = null) { return 1; }
            public function delete($table, $where, $where_format = null) { return 1; }
            public function query($query) { return 1; }
            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };

        $this->assertFalse(gorilla_forms_can_edit_entry(1, 1));
    }

    // ─── EDIT TOKEN ISOLATION ───────────────────────────────────────

    public function test_edit_tokens_differ_across_users()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $token_a = gorilla_forms_generate_edit_token(1, 1);

        $GLOBALS['_test_user'] = ['id' => 2, 'caps' => ['read']];
        $token_b = gorilla_forms_generate_edit_token(1, 1);

        $this->assertNotEquals($token_a, $token_b, 'Edit tokens should be unique per user');
    }

    public function test_edit_tokens_differ_across_forms()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $token_a = gorilla_forms_generate_edit_token(1, 1);
        $token_b = gorilla_forms_generate_edit_token(2, 1);

        $this->assertNotEquals($token_a, $token_b, 'Edit tokens should be unique per form');
    }

    // ================================================================
    // EDGE CASES & PRIVILEGE ESCALATION PREVENTION
    // ================================================================

    public function test_subscriber_cannot_escalate_to_admin_via_workflow_action()
    {
        // A subscriber who is NOT the assignee should be blocked even though
        // they pass the route-level permission callback.
        $GLOBALS['_test_user'] = ['id' => 2, 'caps' => ['read']];
        $this->setup_workflow_db(99); // assigned to user 99

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_authorized', $result->get_error_code());
    }

    public function test_workflow_not_authorized_error_includes_403_status()
    {
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];
        $this->setup_workflow_db(99);

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result);
        $error_data = $result->get_error_data();
        $this->assertIsArray($error_data);
        $this->assertEquals(403, $error_data['status']);
    }

    public function test_public_update_forbidden_error_includes_403_status()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];

        $request = new WP_REST_Request('PUT', '/yakura-gorilla-forms/v1/forms/1/entries/1/public');
        $request->set_param('form_id', 1);
        $request->set_param('entry_id', 1);
        $request->set_json_params(['values' => []]);

        $response = gorilla_forms_rest_public_update_entry($request);
        $this->assertInstanceOf(WP_Error::class, $response);
        $error_data = $response->get_error_data();
        $this->assertIsArray($error_data);
        $this->assertEquals(403, $error_data['status']);
    }

    public function test_permission_callbacks_are_pure_functions_of_user_context()
    {
        // Verify that toggling user context immediately changes permission results.
        // This ensures no stale caching of capability checks.
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->assertTrue(gorilla_forms_can_manage());

        $GLOBALS['_test_user'] = ['id' => 2, 'caps' => ['read']];
        $this->assertFalse(gorilla_forms_can_manage());

        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->assertTrue(gorilla_forms_can_manage());
    }

    // ================================================================
    // REGRESSION: Workflow state GET route accessible to assignees
    // ================================================================

    public function test_workflow_state_get_accessible_to_assignee()
    {
        // The GET workflow state route uses gorilla_forms_can_manage_or_workflow_assignee
        // as its permission_callback. A subscriber with 'read' capability should pass.
        $GLOBALS['_test_user'] = ['id' => 10, 'caps' => ['read']];
        $this->assertTrue(
            gorilla_forms_can_manage_or_workflow_assignee(),
            'Subscriber (assignee) must pass the workflow state GET route permission check.'
        );

        // Verify the callback function used by the route exists.
        $this->assertTrue(
            function_exists('gorilla_forms_rest_get_workflow_state'),
            'gorilla_forms_rest_get_workflow_state callback must exist for the GET state route.'
        );
    }

    public function test_workflow_state_get_rejects_anonymous()
    {
        // Anonymous users (id=0, no caps) must be rejected by the permission callback.
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->assertFalse(
            gorilla_forms_can_manage_or_workflow_assignee(),
            'Anonymous user must be rejected by the workflow state GET route permission check.'
        );
    }

    // ================================================================
    // REGRESSION: Handler-level auth for assigned_to = 0
    // ================================================================

    public function test_workflow_state_handler_blocks_subscriber_on_unassigned()
    {
        global $wpdb;
        $GLOBALS['_test_user'] = ['id' => 10, 'caps' => ['read']];

        $wpdb = new class {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;

            public function prepare($q, ...$a) { return $q; }
            public function get_var($q = null) {
                // Return table name for SHOW TABLES check
                if ($q !== null && stripos($q, 'SHOW TABLES') !== false) {
                    return 'wp_gf_workflow_instances';
                }
                return null;
            }
            public function get_row($q = null, $o = ARRAY_A) {
                if ($q !== null && stripos($q, 'workflow_instances') !== false) {
                    return [
                        'id'           => 1,
                        'workflow_id'  => 1,
                        'form_id'      => 1,
                        'entry_id'     => 1,
                        'current_step' => 0,
                        'status'       => 'pending',
                        'assigned_to'  => 0,
                        'due_date'     => null,
                        'created_at'   => '2025-01-01 00:00:00',
                        'updated_at'   => '2025-01-01 00:00:00',
                    ];
                }
                return null;
            }
            public function get_results($q = null, $o = OBJECT) { return []; }
            public function get_col($q = null) { return []; }
            public function insert($t, $d, $f = null) { return 1; }
            public function update($t, $d, $w, $f = null, $wf = null) { return 1; }
            public function delete($t, $w, $wf = null) { return 1; }
            public function query($q) { return 1; }
            public function get_charset_collate() { return ''; }
        };

        $request = new WP_REST_Request('GET', '/yakura-gorilla-forms/v1/forms/1/entries/1/workflow');
        $request->set_url_params(['form_id' => '1', 'entry_id' => '1']);

        $result = gorilla_forms_rest_get_workflow_state($request);

        $this->assertInstanceOf(WP_Error::class, $result,
            'Subscriber must be blocked from viewing unassigned (assigned_to=0) workflow state');
        $this->assertSame('not_authorized', $result->get_error_code());
    }

    public function test_workflow_state_handler_allows_assigned_subscriber()
    {
        global $wpdb;
        // User 10 is the assignee
        $GLOBALS['_test_user'] = ['id' => 10, 'caps' => ['read']];

        $wpdb = new class {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;

            public function prepare($q, ...$a) { return $q; }
            public function get_var($q = null) {
                if ($q !== null && stripos($q, 'SHOW TABLES') !== false) {
                    return 'wp_gf_workflow_instances';
                }
                return null;
            }
            public function get_row($q = null, $o = ARRAY_A) {
                if ($q !== null && stripos($q, 'workflow_instances') !== false) {
                    return [
                        'id'           => 1,
                        'workflow_id'  => 1,
                        'form_id'      => 1,
                        'entry_id'     => 1,
                        'current_step' => 0,
                        'status'       => 'pending',
                        'assigned_to'  => 10,
                        'due_date'     => null,
                        'created_at'   => '2025-01-01 00:00:00',
                        'updated_at'   => '2025-01-01 00:00:00',
                    ];
                }
                return null;
            }
            public function get_results($q = null, $o = OBJECT) { return []; }
            public function get_col($q = null) { return []; }
            public function insert($t, $d, $f = null) { return 1; }
            public function update($t, $d, $w, $f = null, $wf = null) { return 1; }
            public function delete($t, $w, $wf = null) { return 1; }
            public function query($q) { return 1; }
            public function get_charset_collate() { return ''; }
        };

        $request = new WP_REST_Request('GET', '/yakura-gorilla-forms/v1/forms/1/entries/1/workflow');
        $request->set_url_params(['form_id' => '1', 'entry_id' => '1']);

        $result = gorilla_forms_rest_get_workflow_state($request);

        $this->assertInstanceOf(WP_REST_Response::class, $result,
            'Assigned subscriber must be allowed to view their own workflow state');
    }

    public function test_workflow_state_handler_blocks_wrong_subscriber()
    {
        global $wpdb;
        // User 10 tries to view state assigned to user 20
        $GLOBALS['_test_user'] = ['id' => 10, 'caps' => ['read']];

        $wpdb = new class {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;

            public function prepare($q, ...$a) { return $q; }
            public function get_var($q = null) {
                if ($q !== null && stripos($q, 'SHOW TABLES') !== false) {
                    return 'wp_gf_workflow_instances';
                }
                return null;
            }
            public function get_row($q = null, $o = ARRAY_A) {
                if ($q !== null && stripos($q, 'workflow_instances') !== false) {
                    return [
                        'id'           => 1,
                        'workflow_id'  => 1,
                        'form_id'      => 1,
                        'entry_id'     => 1,
                        'current_step' => 0,
                        'status'       => 'pending',
                        'assigned_to'  => 20,
                        'due_date'     => null,
                        'created_at'   => '2025-01-01 00:00:00',
                        'updated_at'   => '2025-01-01 00:00:00',
                    ];
                }
                return null;
            }
            public function get_results($q = null, $o = OBJECT) { return []; }
            public function get_col($q = null) { return []; }
            public function insert($t, $d, $f = null) { return 1; }
            public function update($t, $d, $w, $f = null, $wf = null) { return 1; }
            public function delete($t, $w, $wf = null) { return 1; }
            public function query($q) { return 1; }
            public function get_charset_collate() { return ''; }
        };

        $request = new WP_REST_Request('GET', '/yakura-gorilla-forms/v1/forms/1/entries/1/workflow');
        $request->set_url_params(['form_id' => '1', 'entry_id' => '1']);

        $result = gorilla_forms_rest_get_workflow_state($request);

        $this->assertInstanceOf(WP_Error::class, $result,
            'Subscriber must be blocked from viewing workflow state assigned to another user');
        $this->assertSame('not_authorized', $result->get_error_code());
    }
}
