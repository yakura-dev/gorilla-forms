<?php
/**
 * Integration tests for the full approval workflow lifecycle.
 */
class WorkflowLifecycleTest extends Plugin_Integration_TestCase {

    private int $form_id = 0;

    public function set_up(): void {
        parent::set_up();
        $this->form_id = gorilla_forms_create_form( [
            'title'  => 'Workflow Test Form',
            'status' => 'published',
            'schema' => [
                'version' => 1, 'title' => 'Workflow Test',
                'fields' => [ [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name' ] ],
                'notifications' => [], 'confirmations' => [
                    [ 'id' => 'c1', 'name' => 'Default', 'type' => 'message', 'message' => 'Thanks!', 'isDefault' => true ],
                ], 'conditionalLogic' => [], 'pages' => [],
            ],
        ] );
    }

    /** @var int */
    private int $approver2_id = 0;

    private function create_workflow( array $steps = [] ): int {
        if ( empty( $steps ) ) {
            // Create a second admin user for step 2
            if ( ! $this->approver2_id ) {
                $this->approver2_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
            }
            $steps = [
                [ 'name' => 'Manager Review', 'assigneeType' => 'user', 'assigneeValue' => 1, 'actions' => [ 'approve', 'reject', 'request_changes' ] ],
                [ 'name' => 'Director Review', 'assigneeType' => 'user', 'assigneeValue' => $this->approver2_id, 'actions' => [ 'approve', 'reject' ] ],
            ];
        }
        $result = gorilla_forms_save_workflow( $this->form_id, [
            'name'  => 'Approval Workflow',
            'steps' => $steps,
        ] );
        $this->assertIsInt( $result );
        return $result;
    }

    private function submit_entry(): int {
        $result = gorilla_forms_process_submission( $this->form_id, [
            'values' => [ 'field_name' => 'Test User' ],
            '_ff_hp' => '',
            '_ff_t'  => ( microtime( true ) * 1000 ) - 5000,
        ] );
        $this->assertIsArray( $result );
        return $result['entry_id'];
    }

    // ─── WORKFLOW SAVE/GET ─────────────────────────────────────────

    public function test_save_workflow_creates_record() {
        $wf_id = $this->create_workflow();
        $workflow = gorilla_forms_get_workflow( $this->form_id );

        $this->assertNotNull( $workflow );
        $this->assertEquals( $wf_id, $workflow['id'] );
        $this->assertCount( 2, $workflow['steps'] );
    }

    public function test_save_workflow_deactivates_previous() {
        $this->create_workflow();
        $this->create_workflow( [
            [ 'name' => 'New Flow', 'assigneeType' => 'user', 'assigneeValue' => 1, 'actions' => [ 'approve' ] ],
        ] );

        $workflow = gorilla_forms_get_workflow( $this->form_id );
        $this->assertCount( 1, $workflow['steps'] );
        $this->assertEquals( 'New Flow', $workflow['steps'][0]['name'] );
    }

    // ─── WORKFLOW START ON SUBMISSION ───────────────────────────────

    public function test_workflow_starts_on_entry_creation() {
        $this->create_workflow();
        $entry_id = $this->submit_entry();

        $state = gorilla_forms_get_workflow_state( $this->form_id, $entry_id );
        $this->assertNotNull( $state );
        $this->assertEquals( 'pending', $state['status'] );
        $this->assertEquals( 0, $state['current_step'] );
        $this->assertEquals( 1, $state['assigned_to'] );

        // Entry should be pending_approval
        $entry = gorilla_forms_get_entry( $this->form_id, $entry_id );
        $this->assertEquals( 'pending_approval', $entry['status'] );
    }

    // ─── APPROVE THROUGH ALL STEPS ─────────────────────────────────

    public function test_approve_step_1_advances_to_step_2() {
        $this->create_workflow();
        $entry_id = $this->submit_entry();

        wp_set_current_user( 1 ); // Assigned approver for step 1
        $result = gorilla_forms_workflow_action( $this->form_id, $entry_id, 'approve' );
        $this->assertTrue( $result );

        $state = gorilla_forms_get_workflow_state( $this->form_id, $entry_id );
        $this->assertEquals( 'pending', $state['status'] );
        $this->assertEquals( 1, $state['current_step'] );
        $this->assertEquals( $this->approver2_id, $state['assigned_to'] );
    }

    public function test_approve_final_step_completes_workflow() {
        $this->create_workflow();
        $entry_id = $this->submit_entry();

        // Approve step 1
        wp_set_current_user( 1 );
        gorilla_forms_workflow_action( $this->form_id, $entry_id, 'approve' );

        // Approve step 2 (final)
        wp_set_current_user( $this->approver2_id );
        $result = gorilla_forms_workflow_action( $this->form_id, $entry_id, 'approve' );
        $this->assertTrue( $result );

        $state = gorilla_forms_get_workflow_state( $this->form_id, $entry_id );
        $this->assertEquals( 'approved', $state['status'] );

        $entry = gorilla_forms_get_entry( $this->form_id, $entry_id );
        $this->assertEquals( 'approved', $entry['status'] );
    }

    // ─── REJECT ────────────────────────────────────────────────────

    public function test_reject_stops_workflow() {
        $this->create_workflow();
        $entry_id = $this->submit_entry();

        wp_set_current_user( 1 );
        $result = gorilla_forms_workflow_action( $this->form_id, $entry_id, 'reject' );
        $this->assertTrue( $result );

        $state = gorilla_forms_get_workflow_state( $this->form_id, $entry_id );
        $this->assertEquals( 'rejected', $state['status'] );

        $entry = gorilla_forms_get_entry( $this->form_id, $entry_id );
        $this->assertEquals( 'rejected', $entry['status'] );
    }

    // ─── REQUEST CHANGES ───────────────────────────────────────────

    public function test_request_changes() {
        $this->create_workflow();
        $entry_id = $this->submit_entry();

        wp_set_current_user( 1 );
        $result = gorilla_forms_workflow_action( $this->form_id, $entry_id, 'request_changes', [
            'notes' => 'Please fix the name field.',
        ] );
        $this->assertTrue( $result );

        $state = gorilla_forms_get_workflow_state( $this->form_id, $entry_id );
        $this->assertEquals( 'changes_requested', $state['status'] );
    }

    // ─── INVALID ACTION ────────────────────────────────────────────

    public function test_invalid_action_rejected() {
        $this->create_workflow();
        $entry_id = $this->submit_entry();

        wp_set_current_user( 1 );
        $result = gorilla_forms_workflow_action( $this->form_id, $entry_id, 'delete' );
        $this->assertInstanceOf( WP_Error::class, $result );
    }

    // ─── AUTHORIZATION ─────────────────────────────────────────────

    public function test_non_assigned_user_blocked() {
        $this->create_workflow();
        $entry_id = $this->submit_entry();

        // Create a subscriber user (no manage_options)
        $subscriber_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        wp_set_current_user( $subscriber_id );

        $result = gorilla_forms_workflow_action( $this->form_id, $entry_id, 'approve' );
        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertEquals( 'not_authorized', $result->get_error_code() );
    }

    // ─── NO WORKFLOW ───────────────────────────────────────────────

    public function test_action_without_workflow_returns_error() {
        $entry_id = $this->submit_entry(); // No workflow configured

        wp_set_current_user( 1 );
        $result = gorilla_forms_workflow_action( $this->form_id, $entry_id, 'approve' );
        $this->assertInstanceOf( WP_Error::class, $result );
    }

    // ─── PENDING APPROVALS ─────────────────────────────────────────

    public function test_pending_approvals_for_user() {
        $this->create_workflow();
        $this->submit_entry();
        $this->submit_entry();

        $approvals = gorilla_forms_get_pending_approvals( 1 );
        $this->assertGreaterThanOrEqual( 2, count( $approvals ) );
        $this->assertEquals( $this->form_id, $approvals[0]['form_id'] );
    }
}
