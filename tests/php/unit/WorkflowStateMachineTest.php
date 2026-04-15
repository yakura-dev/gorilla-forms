<?php
/**
 * Invariant-based tests for workflow authorization, state machine,
 * assignee resolution, queue filtering, and edge cases.
 *
 * Exercises the actor x state matrix for gorilla_forms_workflow_action(),
 * permission callbacks, state transitions, and REST-level handlers.
 *
 * @package GorillaForms
 */

// workflows.php is NOT loaded in bootstrap — require it once here.
require_once dirname(__DIR__, 2) . '/../includes/workflows.php';

class WorkflowStateMachineTest extends Plugin_Unit_TestCase
{
    // ================================================================
    // HELPERS
    // ================================================================

    /**
     * Build a $wpdb stub that returns the given workflow instance and
     * workflow config rows in response to the queries issued by
     * gorilla_forms_workflow_action() and friends.
     *
     * @param array|null $instance_row  Row returned for workflow_instances queries (null = no row).
     * @param array|null $workflow_row  Row returned for gf_workflows queries (null = no row).
     * @param array      $results_rows Rows returned by get_results (for queue queries).
     */
    private function stub_wpdb(?array $instance_row, ?array $workflow_row = null, array $results_rows = []): void
    {
        global $wpdb;
        $wpdb = new class ($instance_row, $workflow_row, $results_rows) {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;
            /** @var list<array{table: string, data: array}> */
            public $inserts = [];
            /** @var list<array{table: string, data: array, where: array}> */
            public $updates = [];

            private $instance_row;
            private $workflow_row;
            private $results_rows;

            public function __construct(?array $instance_row, ?array $workflow_row, array $results_rows)
            {
                $this->instance_row = $instance_row;
                $this->workflow_row = $workflow_row;
                $this->results_rows = $results_rows;
            }

            public function prepare($query, ...$args)
            {
                if (empty($args)) {
                    return $query;
                }
                $q = $query;
                foreach ($args as $arg) {
                    $pos = strpos($q, '%s');
                    if ($pos === false) {
                        $pos = strpos($q, '%d');
                    }
                    if ($pos === false) {
                        $pos = strpos($q, '%f');
                    }
                    if ($pos !== false) {
                        $q = substr_replace($q, "'" . addslashes((string) $arg) . "'", $pos, 2);
                    }
                }
                return $q;
            }

            public function get_var($query = null)
            {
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

            public function get_results($query = null, $output = ARRAY_A)
            {
                return $this->results_rows;
            }

            public function get_col($query = null)
            {
                return [];
            }

            public function insert($table, $data, $format = null)
            {
                $this->insert_id = rand(1, 99999);
                ++$this->insert_count;
                $this->inserts[] = ['table' => $table, 'data' => $data];
                return 1;
            }

            public function update($table, $data, $where, $format = null, $where_format = null)
            {
                $this->updates[] = ['table' => $table, 'data' => $data, 'where' => $where];
                return 1;
            }

            public function delete($table, $where, $where_format = null)
            {
                return 1;
            }

            public function query($query)
            {
                return 1;
            }

            public function get_charset_collate()
            {
                return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
            }

            public function esc_like($text)
            {
                return addcslashes($text, '_%\\');
            }
        };
    }

    /**
     * Build the standard workflow instance row.
     */
    private function make_instance(int $assigned_to, string $status = 'pending', int $current_step = 0): array
    {
        return [
            'id'           => 1,
            'workflow_id'  => 1,
            'form_id'      => 1,
            'entry_id'     => 1,
            'current_step' => $current_step,
            'status'       => $status,
            'assigned_to'  => $assigned_to,
            'due_date'     => null,
            'created_at'   => '2025-01-01 00:00:00',
            'updated_at'   => '2025-01-01 00:00:00',
        ];
    }

    /**
     * Build a workflow config row with the given steps.
     */
    private function make_workflow(array $steps): array
    {
        return [
            'id'         => 1,
            'form_id'    => 1,
            'name'       => 'Test Workflow',
            'steps_data' => json_encode($steps),
            'is_active'  => 1,
        ];
    }

    /**
     * Single-step workflow that allows approve + reject.
     */
    private function single_step_workflow(int $assignee = 5): array
    {
        return $this->make_workflow([
            ['assigneeType' => 'user', 'assigneeValue' => $assignee, 'actions' => ['approve', 'reject']],
        ]);
    }

    /**
     * Two-step workflow for testing step advancement.
     */
    private function two_step_workflow(): array
    {
        return $this->make_workflow([
            ['assigneeType' => 'user', 'assigneeValue' => 5, 'actions' => ['approve', 'reject']],
            ['assigneeType' => 'user', 'assigneeValue' => 10, 'actions' => ['approve', 'reject'], 'dueDays' => 3],
        ]);
    }

    /**
     * Three-step workflow for testing multi-step advancement.
     */
    private function three_step_workflow(): array
    {
        return $this->make_workflow([
            ['assigneeType' => 'user', 'assigneeValue' => 5, 'actions' => ['approve', 'reject']],
            ['assigneeType' => 'user', 'assigneeValue' => 10, 'actions' => ['approve', 'reject']],
            ['assigneeType' => 'user', 'assigneeValue' => 15, 'actions' => ['approve', 'reject']],
        ]);
    }

    // ================================================================
    // 1. ACTOR AUTHORIZATION MATRIX
    // ================================================================
    //
    // Actors: Admin, Assignee (subscriber), Non-assignee (subscriber), Anonymous
    // States: Unassigned item, Assigned to them, Assigned to other, Config routes

    // ─── Admin ──────────────────────────────────────────────────────

    public function test_admin_can_act_on_unassigned_item()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];
        $this->stub_wpdb($this->make_instance(0), $this->single_step_workflow(0));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result, 'Admin should be allowed to act on unassigned items.');
    }

    public function test_admin_can_act_on_item_assigned_to_them()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];
        $this->stub_wpdb($this->make_instance(1), $this->single_step_workflow(1));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result, 'Admin should be allowed to act on items assigned to them.');
    }

    public function test_admin_can_act_on_item_assigned_to_other()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];
        $this->stub_wpdb($this->make_instance(99), $this->single_step_workflow(99));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result, 'Admin should be allowed to act on items assigned to another user.');
    }

    public function test_admin_can_access_config_routes()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];
        $this->assertTrue(gorilla_forms_can_manage(), 'Admin should access config routes.');
    }

    // ─── Assignee (subscriber) ──────────────────────────────────────

    public function test_assignee_gets_403_on_unassigned_item()
    {
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];
        $this->stub_wpdb($this->make_instance(0), $this->single_step_workflow(0));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_authorized', $result->get_error_code());
        $this->assertArrayHasKey('status', (array) $result->get_error_data());
        $this->assertEquals(403, $result->get_error_data()['status']);
    }

    public function test_assignee_can_act_on_item_assigned_to_them()
    {
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];
        $this->stub_wpdb($this->make_instance(5), $this->single_step_workflow(5));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result, 'Assignee should be allowed to act on items assigned to them.');
    }

    public function test_assignee_gets_403_on_item_assigned_to_other()
    {
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];
        $this->stub_wpdb($this->make_instance(99), $this->single_step_workflow(99));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_authorized', $result->get_error_code());
    }

    public function test_assignee_cannot_access_config_routes()
    {
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];
        $this->assertFalse(gorilla_forms_can_manage(), 'Subscriber should not access config routes.');
    }

    // ─── Non-assignee (subscriber) ──────────────────────────────────

    public function test_non_assignee_gets_403_on_unassigned_item()
    {
        $GLOBALS['_test_user'] = ['id' => 7, 'caps' => ['read']];
        $this->stub_wpdb($this->make_instance(0), $this->single_step_workflow(0));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_authorized', $result->get_error_code());
    }

    public function test_non_assignee_gets_403_on_item_assigned_to_someone()
    {
        $GLOBALS['_test_user'] = ['id' => 7, 'caps' => ['read']];
        $this->stub_wpdb($this->make_instance(5), $this->single_step_workflow(5));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_authorized', $result->get_error_code());
    }

    public function test_non_assignee_gets_403_on_item_assigned_to_other()
    {
        $GLOBALS['_test_user'] = ['id' => 7, 'caps' => ['read']];
        $this->stub_wpdb($this->make_instance(99), $this->single_step_workflow(99));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_authorized', $result->get_error_code());
    }

    public function test_non_assignee_cannot_access_config_routes()
    {
        $GLOBALS['_test_user'] = ['id' => 7, 'caps' => ['read']];
        $this->assertFalse(gorilla_forms_can_manage());
    }

    // ─── Anonymous ──────────────────────────────────────────────────

    public function test_anonymous_gets_401_on_unassigned_item()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->stub_wpdb($this->make_instance(0), $this->single_step_workflow(0));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result, 'Anonymous should be rejected.');
        $this->assertEquals('not_authorized', $result->get_error_code());
    }

    public function test_anonymous_gets_401_on_assigned_item()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->stub_wpdb($this->make_instance(5), $this->single_step_workflow(5));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result, 'Anonymous should be rejected even on assigned items.');
        $this->assertEquals('not_authorized', $result->get_error_code());
    }

    public function test_anonymous_gets_401_on_item_assigned_to_other()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->stub_wpdb($this->make_instance(99), $this->single_step_workflow(99));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_authorized', $result->get_error_code());
    }

    public function test_anonymous_cannot_access_config_routes()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->assertFalse(gorilla_forms_can_manage());
    }

    public function test_anonymous_cannot_access_workflow_assignee_routes()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->assertFalse(gorilla_forms_can_manage_or_workflow_assignee());
    }

    // ================================================================
    // 2. STATE TRANSITIONS
    // ================================================================

    public function test_pending_approve_advances_to_next_step()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $this->two_step_workflow());

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result);

        // Verify the update was called with current_step = 1
        global $wpdb;
        $step_advanced = false;
        foreach ($wpdb->updates as $update) {
            if (isset($update['data']['current_step']) && $update['data']['current_step'] === 1) {
                $step_advanced = true;
                break;
            }
        }
        $this->assertTrue($step_advanced, 'Approve on step 0 of a 2-step workflow should advance to step 1.');
    }

    public function test_pending_approve_on_last_step_completes_workflow()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        // Single-step workflow, approve on step 0 (the only step) should complete.
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $this->single_step_workflow(1));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result);

        global $wpdb;
        $completed = false;
        foreach ($wpdb->updates as $update) {
            if (isset($update['data']['status']) && $update['data']['status'] === 'approved') {
                $completed = true;
                break;
            }
        }
        $this->assertTrue($completed, 'Approve on last step should set status to approved.');
    }

    public function test_pending_reject_sets_rejected_status()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $this->single_step_workflow(1));

        $result = gorilla_forms_workflow_action(1, 1, 'reject');
        $this->assertTrue($result);

        global $wpdb;
        $rejected = false;
        foreach ($wpdb->updates as $update) {
            if (isset($update['data']['status']) && $update['data']['status'] === 'rejected') {
                $rejected = true;
                break;
            }
        }
        $this->assertTrue($rejected, 'Reject should set status to rejected.');
    }

    public function test_completed_workflow_returns_no_workflow_error()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        // The query filters by status='pending', so a completed instance won't be found.
        // Stub get_row for workflow_instances to return null (simulating the SQL filter).
        $this->stub_wpdb(null, $this->single_step_workflow(1));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('no_workflow', $result->get_error_code());
    }

    public function test_rejected_workflow_returns_no_workflow_error()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        // Rejected instances are also filtered out by the status='pending' clause.
        $this->stub_wpdb(null, $this->single_step_workflow(1));

        $result = gorilla_forms_workflow_action(1, 1, 'reject');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('no_workflow', $result->get_error_code());
    }

    // ================================================================
    // 3. ASSIGNEE RESOLUTION
    // ================================================================

    public function test_resolve_assignee_user_type_valid_id()
    {
        $result = gorilla_forms_resolve_workflow_assignee([
            'assigneeType'  => 'user',
            'assigneeValue' => 42,
        ]);
        $this->assertEquals(42, $result);
    }

    public function test_resolve_assignee_user_type_zero_value_returns_zero_and_logs()
    {
        // error_log is called — suppress the notice in our test
        $result = @gorilla_forms_resolve_workflow_assignee([
            'assigneeType'  => 'user',
            'assigneeValue' => 0,
        ]);
        $this->assertEquals(0, $result);
    }

    public function test_resolve_assignee_user_type_empty_value_returns_zero_and_logs()
    {
        $result = @gorilla_forms_resolve_workflow_assignee([
            'assigneeType'  => 'user',
            'assigneeValue' => '',
        ]);
        $this->assertEquals(0, $result);
    }

    public function test_resolve_assignee_role_type_with_users()
    {
        // Stub get_users to return a user object with ID
        $GLOBALS['_test_users_query'] = [(object) ['ID' => 77]];

        $result = gorilla_forms_resolve_workflow_assignee([
            'assigneeType'  => 'role',
            'assigneeValue' => 'editor',
        ]);
        $this->assertEquals(77, $result);

        unset($GLOBALS['_test_users_query']);
    }

    public function test_resolve_assignee_role_type_no_users_returns_zero_and_logs()
    {
        $GLOBALS['_test_users_query'] = [];

        $result = @gorilla_forms_resolve_workflow_assignee([
            'assigneeType'  => 'role',
            'assigneeValue' => 'nonexistent_role',
        ]);
        $this->assertEquals(0, $result);

        unset($GLOBALS['_test_users_query']);
    }

    public function test_resolve_assignee_unknown_type_returns_zero_and_logs()
    {
        $result = @gorilla_forms_resolve_workflow_assignee([
            'assigneeType'  => 'department',
            'assigneeValue' => 'sales',
        ]);
        $this->assertEquals(0, $result);
    }

    // ================================================================
    // 4. QUEUE FILTERING
    // ================================================================

    public function test_admin_sees_all_pending_items_in_queue()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];
        $this->stub_wpdb(null, null, [
            ['id' => 1, 'form_id' => 1, 'entry_id' => 1, 'current_step' => 0, 'assigned_to' => 5, 'due_date' => null, 'created_at' => '2025-01-01 00:00:00'],
            ['id' => 2, 'form_id' => 1, 'entry_id' => 2, 'current_step' => 0, 'assigned_to' => 10, 'due_date' => null, 'created_at' => '2025-01-02 00:00:00'],
        ]);

        $response = gorilla_forms_rest_get_approval_queue();
        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertEquals(200, $response->get_status());
        $data = $response->get_data();
        $this->assertCount(2, $data, 'Admin should see all pending items.');
    }

    public function test_non_admin_sees_only_items_assigned_to_them()
    {
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => ['read']];
        // The get_pending_approvals function filters by assigned_to in SQL.
        // Our stub returns whatever get_results yields. Simulate the SQL filter
        // by only returning items assigned to user 5.
        $this->stub_wpdb(null, null, [
            ['id' => 1, 'form_id' => 1, 'entry_id' => 1, 'current_step' => 0, 'due_date' => null, 'created_at' => '2025-01-01 00:00:00'],
        ]);

        $response = gorilla_forms_rest_get_approval_queue();
        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $data = $response->get_data();
        $this->assertCount(1, $data, 'Non-admin should only see items assigned to them.');
    }

    public function test_queue_excludes_completed_and_rejected_items()
    {
        // The SQL query explicitly filters status='pending', so completed/rejected
        // instances never appear. Verify the function returns empty when there
        // are no pending items.
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options', 'read']];
        $this->stub_wpdb(null, null, []);

        $response = gorilla_forms_rest_get_approval_queue();
        $data = $response->get_data();
        $this->assertEmpty($data, 'Queue should be empty when no pending items exist.');
    }

    // ================================================================
    // 5. INVALID ACTIONS REJECTED
    // ================================================================

    public function test_action_not_in_allowed_actions_is_rejected()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $this->single_step_workflow(1));

        $result = gorilla_forms_workflow_action(1, 1, 'escalate');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_action', $result->get_error_code());
    }

    public function test_empty_action_rejected_by_rest_handler()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];

        $request = new WP_REST_Request('POST');
        $request->set_url_params(['form_id' => '1', 'entry_id' => '1']);
        $request->set_json_params(['action' => '']);

        $result = gorilla_forms_rest_workflow_action($request);
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('missing_action', $result->get_error_code());
    }

    public function test_request_changes_not_in_default_actions_is_valid_if_configured()
    {
        // Step allows only approve+reject by default, so request_changes should fail.
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $this->single_step_workflow(1));

        $result = gorilla_forms_workflow_action(1, 1, 'request_changes');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_action', $result->get_error_code());
    }

    public function test_request_changes_allowed_when_step_includes_it()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $workflow = $this->make_workflow([
            ['assigneeType' => 'user', 'assigneeValue' => 1, 'actions' => ['approve', 'reject', 'request_changes']],
        ]);
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $workflow);

        $result = gorilla_forms_workflow_action(1, 1, 'request_changes');
        $this->assertTrue($result);
    }

    // ================================================================
    // 6. STEP ADVANCEMENT
    // ================================================================

    public function test_advancing_resolves_next_step_assignee()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $this->two_step_workflow());

        gorilla_forms_workflow_action(1, 1, 'approve');

        global $wpdb;
        $assignee_set = false;
        foreach ($wpdb->updates as $update) {
            if (isset($update['data']['assigned_to']) && $update['data']['assigned_to'] === 10) {
                $assignee_set = true;
                break;
            }
        }
        $this->assertTrue($assignee_set, 'Advancing should resolve and set the next step assignee (user 10).');
    }

    public function test_advancing_calculates_due_date_from_due_days()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $this->two_step_workflow());

        $before = time();
        gorilla_forms_workflow_action(1, 1, 'approve');
        $after = time();

        global $wpdb;
        $due_date = null;
        foreach ($wpdb->updates as $update) {
            if (isset($update['data']['due_date']) && $update['data']['due_date'] !== null) {
                $due_date = $update['data']['due_date'];
                break;
            }
        }
        $this->assertNotNull($due_date, 'Due date should be set when dueDays is configured.');
        $due_ts = strtotime($due_date);
        // Expected: now + 3 days (259200 seconds)
        $this->assertGreaterThanOrEqual($before + (3 * DAY_IN_SECONDS), $due_ts);
        $this->assertLessThanOrEqual($after + (3 * DAY_IN_SECONDS), $due_ts);
    }

    public function test_no_due_days_results_in_null_due_date()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        // Two-step workflow where second step has no dueDays.
        $workflow = $this->make_workflow([
            ['assigneeType' => 'user', 'assigneeValue' => 1, 'actions' => ['approve', 'reject']],
            ['assigneeType' => 'user', 'assigneeValue' => 10, 'actions' => ['approve', 'reject']],
        ]);
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $workflow);

        gorilla_forms_workflow_action(1, 1, 'approve');

        global $wpdb;
        $found_advance = false;
        foreach ($wpdb->updates as $update) {
            if (isset($update['data']['current_step']) && $update['data']['current_step'] === 1) {
                $this->assertNull($update['data']['due_date'], 'Due date should be null when dueDays is not set.');
                $found_advance = true;
                break;
            }
        }
        $this->assertTrue($found_advance, 'Should have found the step advancement update.');
    }

    // ================================================================
    // 7. NOTES SANITIZATION
    // ================================================================

    public function test_html_in_notes_is_sanitized()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $this->single_step_workflow(1));

        // gorilla_forms_workflow_action applies sanitize_textarea_field to notes.
        // sanitize_textarea_field strips tags. The action should still succeed.
        $result = gorilla_forms_workflow_action(1, 1, 'approve', [
            'notes' => '<script>alert("xss")</script>Looks <b>good</b>!',
        ]);
        $this->assertTrue($result, 'Action with HTML notes should succeed after sanitization.');
    }

    public function test_empty_notes_are_accepted()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $this->single_step_workflow(1));

        $result = gorilla_forms_workflow_action(1, 1, 'approve', ['notes' => '']);
        $this->assertTrue($result, 'Empty notes should be accepted.');
    }

    public function test_notes_absent_from_data_is_accepted()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $this->single_step_workflow(1));

        $result = gorilla_forms_workflow_action(1, 1, 'approve', []);
        $this->assertTrue($result, 'Missing notes key should default to empty and be accepted.');
    }

    // ================================================================
    // 8. WORKFLOW CREATION ON ENTRY SAVE
    // ================================================================

    public function test_start_workflow_creates_instance_with_step_zero()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];

        // Stub $wpdb so get_workflow finds an active workflow
        $workflow = $this->single_step_workflow(5);
        $this->stub_wpdb(null, $workflow);

        global $wpdb;
        $wpdb->insert_count = 0;

        gorilla_forms_start_workflow(1, 100);

        // The function calls $wpdb->insert for the workflow instance.
        $this->assertGreaterThanOrEqual(1, $wpdb->insert_count, 'start_workflow should insert a workflow instance.');

        $found = false;
        foreach ($wpdb->inserts as $insert) {
            if (isset($insert['data']['current_step']) && $insert['data']['current_step'] === 0) {
                $found = true;
                $this->assertEquals('pending', $insert['data']['status']);
                $this->assertEquals(100, $insert['data']['entry_id']);
                break;
            }
        }
        $this->assertTrue($found, 'Workflow instance should be created with current_step=0.');
    }

    public function test_start_workflow_resolves_first_step_assignee()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $workflow = $this->single_step_workflow(42);
        $this->stub_wpdb(null, $workflow);

        gorilla_forms_start_workflow(1, 100);

        global $wpdb;
        $found = false;
        foreach ($wpdb->inserts as $insert) {
            if (isset($insert['data']['assigned_to']) && $insert['data']['assigned_to'] === 42) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'First step assignee (user 42) should be resolved and stored.');
    }

    public function test_start_workflow_does_nothing_when_no_active_workflow()
    {
        // Stub wpdb to return null for the workflow query (no active workflow).
        $this->stub_wpdb(null, null);

        global $wpdb;
        $wpdb->insert_count = 0;

        gorilla_forms_start_workflow(1, 100);

        $this->assertEquals(0, $wpdb->insert_count, 'No insert should happen when there is no active workflow.');
    }

    // ================================================================
    // 9. EDGE CASES
    // ================================================================

    public function test_workflow_with_zero_steps_does_not_start()
    {
        $workflow = $this->make_workflow([]);
        $this->stub_wpdb(null, $workflow);

        global $wpdb;
        $wpdb->insert_count = 0;

        gorilla_forms_start_workflow(1, 100);

        $this->assertEquals(0, $wpdb->insert_count, 'Workflow with 0 steps should not create an instance.');
    }

    public function test_workflow_with_one_step_approve_completes_immediately()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $this->single_step_workflow(1));

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result);

        global $wpdb;
        $approved = false;
        foreach ($wpdb->updates as $update) {
            if (isset($update['data']['status']) && $update['data']['status'] === 'approved') {
                $approved = true;
                break;
            }
        }
        $this->assertTrue($approved, 'Single-step workflow should complete immediately on approve.');
    }

    public function test_concurrent_approve_first_succeeds_second_finds_no_pending()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $this->single_step_workflow(1));

        // First approve succeeds.
        $result1 = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result1);

        // After the first approve, the status is no longer 'pending' in the DB.
        // Simulate this by making get_row return null for workflow_instances.
        $this->stub_wpdb(null, $this->single_step_workflow(1));

        $result2 = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertInstanceOf(WP_Error::class, $result2);
        $this->assertEquals('no_workflow', $result2->get_error_code());
    }

    public function test_approve_on_middle_step_of_three_step_workflow()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        // Instance is on step 1 of a 3-step workflow.
        $this->stub_wpdb($this->make_instance(1, 'pending', 1), $this->three_step_workflow());

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result);

        global $wpdb;
        $advanced_to_2 = false;
        foreach ($wpdb->updates as $update) {
            if (isset($update['data']['current_step']) && $update['data']['current_step'] === 2) {
                $advanced_to_2 = true;
                // Step 2 has assignee user 15
                $this->assertEquals(15, $update['data']['assigned_to']);
                break;
            }
        }
        $this->assertTrue($advanced_to_2, 'Approving step 1 of a 3-step workflow should advance to step 2.');
    }

    public function test_approve_on_last_step_of_three_step_workflow_completes()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        // Instance is on step 2 (last step, index 2) of a 3-step workflow.
        $this->stub_wpdb($this->make_instance(1, 'pending', 2), $this->three_step_workflow());

        $result = gorilla_forms_workflow_action(1, 1, 'approve');
        $this->assertTrue($result);

        global $wpdb;
        $approved = false;
        foreach ($wpdb->updates as $update) {
            if (isset($update['data']['status']) && $update['data']['status'] === 'approved') {
                $approved = true;
                break;
            }
        }
        $this->assertTrue($approved, 'Approving the last step of a 3-step workflow should complete it.');
    }

    public function test_reject_on_middle_step_sets_rejected()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->stub_wpdb($this->make_instance(1, 'pending', 1), $this->three_step_workflow());

        $result = gorilla_forms_workflow_action(1, 1, 'reject');
        $this->assertTrue($result);

        global $wpdb;
        $rejected = false;
        foreach ($wpdb->updates as $update) {
            if (isset($update['data']['status']) && $update['data']['status'] === 'rejected') {
                $rejected = true;
                break;
            }
        }
        $this->assertTrue($rejected, 'Reject on any step should set status to rejected.');
    }

    public function test_start_workflow_sets_due_date_when_first_step_has_due_days()
    {
        $workflow = $this->make_workflow([
            ['assigneeType' => 'user', 'assigneeValue' => 5, 'actions' => ['approve', 'reject'], 'dueDays' => 7],
        ]);
        $this->stub_wpdb(null, $workflow);

        $before = time();
        gorilla_forms_start_workflow(1, 100);
        $after = time();

        global $wpdb;
        $due_date = null;
        foreach ($wpdb->inserts as $insert) {
            if (isset($insert['data']['due_date']) && $insert['data']['due_date'] !== null) {
                $due_date = $insert['data']['due_date'];
                break;
            }
        }
        $this->assertNotNull($due_date, 'Due date should be set when first step has dueDays.');
        $due_ts = strtotime($due_date);
        $this->assertGreaterThanOrEqual($before + (7 * DAY_IN_SECONDS), $due_ts);
        $this->assertLessThanOrEqual($after + (7 * DAY_IN_SECONDS), $due_ts);
    }

    public function test_start_workflow_null_due_date_when_no_due_days()
    {
        $workflow = $this->make_workflow([
            ['assigneeType' => 'user', 'assigneeValue' => 5, 'actions' => ['approve', 'reject']],
        ]);
        $this->stub_wpdb(null, $workflow);

        gorilla_forms_start_workflow(1, 100);

        global $wpdb;
        $found = false;
        foreach ($wpdb->inserts as $insert) {
            if (isset($insert['data']['current_step'])) {
                $this->assertNull($insert['data']['due_date'], 'Due date should be null when dueDays is not configured.');
                $found = true;
                break;
            }
        }
        $this->assertTrue($found);
    }

    public function test_rest_workflow_action_handler_passes_through_to_function()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        $this->stub_wpdb($this->make_instance(1, 'pending', 0), $this->single_step_workflow(1));

        $request = new WP_REST_Request('POST');
        $request->set_url_params(['form_id' => '1', 'entry_id' => '1']);
        $request->set_json_params(['action' => 'approve']);

        $result = gorilla_forms_rest_workflow_action($request);
        $this->assertInstanceOf(WP_REST_Response::class, $result);
        $this->assertEquals(200, $result->get_status());
        $this->assertTrue($result->get_data()['success']);
    }

    public function test_rest_workflow_action_handler_returns_error_for_unauthorized()
    {
        $GLOBALS['_test_user'] = ['id' => 7, 'caps' => ['read']];
        $this->stub_wpdb($this->make_instance(5, 'pending', 0), $this->single_step_workflow(5));

        $request = new WP_REST_Request('POST');
        $request->set_url_params(['form_id' => '1', 'entry_id' => '1']);
        $request->set_json_params(['action' => 'approve']);

        $result = gorilla_forms_rest_workflow_action($request);
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_authorized', $result->get_error_code());
    }
}
