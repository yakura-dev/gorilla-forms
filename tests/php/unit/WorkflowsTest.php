<?php
/**
 * Tests for includes/workflows.php
 */

// Load workflows (needs to be loaded after bootstrap)
require_once dirname(__DIR__, 2) . '/../includes/workflows.php';

class WorkflowsTest extends Plugin_Unit_TestCase
{
    // ─── GET WORKFLOW ──────────────────────────────────────────────

    public function test_get_workflow_returns_null_when_no_table()
    {
        // $wpdb->get_var returns null (no table)
        $result = gorilla_forms_get_workflow(1);
        $this->assertNull($result);
    }

    // ─── SAVE WORKFLOW ─────────────────────────────────────────────

    public function test_save_workflow_returns_int_on_success()
    {
        $result = gorilla_forms_save_workflow(1, [
            'name'  => 'Approval Flow',
            'steps' => [
                ['assigneeType' => 'user', 'assigneeValue' => 5, 'actions' => ['approve', 'reject']],
            ],
        ]);
        // $wpdb->insert returns 1, insert_id is set by stub
        $this->assertIsInt($result);
    }

    // ─── RESOLVE ASSIGNEE ──────────────────────────────────────────

    public function test_resolve_assignee_user_type()
    {
        $step = ['assigneeType' => 'user', 'assigneeValue' => 42];
        $this->assertEquals(42, gorilla_forms_resolve_workflow_assignee($step));
    }

    public function test_resolve_assignee_unknown_type()
    {
        $step = ['assigneeType' => 'magic', 'assigneeValue' => 'something'];
        $this->assertEquals(0, gorilla_forms_resolve_workflow_assignee($step));
    }

    public function test_resolve_assignee_empty_step()
    {
        $this->assertEquals(0, gorilla_forms_resolve_workflow_assignee([]));
    }

    // ─── WORKFLOW STATE ────────────────────────────────────────────

    public function test_get_workflow_state_returns_null_when_no_table()
    {
        $result = gorilla_forms_get_workflow_state(1, 1);
        $this->assertNull($result);
    }

    // ─── PENDING APPROVALS ─────────────────────────────────────────

    public function test_get_pending_approvals_returns_empty_when_no_table()
    {
        $result = gorilla_forms_get_pending_approvals(1);
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }
}
