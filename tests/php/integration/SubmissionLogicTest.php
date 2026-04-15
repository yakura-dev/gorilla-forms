<?php
/**
 * Integration tests for form submission with conditional logic, spam checks, and validation.
 */
class SubmissionLogicTest extends Plugin_Integration_TestCase {

    /**
     * Create a published form with given fields and return its ID.
     *
     * @param array<int, array<string, mixed>> $fields
     * @return int
     */
    private function make_form( array $fields ): int {
        return gorilla_forms_create_form( [
            'title'  => 'Submission Test',
            'status' => 'published',
            'schema' => [
                'version'          => 1,
                'title'            => 'Submission Test',
                'fields'           => $fields,
                'notifications'    => [],
                'confirmations'    => [
                    [ 'id' => 'c1', 'name' => 'Default', 'type' => 'message', 'message' => 'Thanks!', 'isDefault' => true ],
                ],
                'conditionalLogic' => [],
                'pages'            => [],
            ],
        ] );
    }

    // ─── BASIC SUBMISSION ──────────────────────────────────────────

    public function test_submit_valid_data_creates_entry() {
        $form_id = $this->make_form( [
            [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name', 'required' => true ],
            [ 'id' => 'field_email', 'type' => 'email', 'label' => 'Email' ],
        ] );

        $result = gorilla_forms_process_submission( $form_id, [
            'values' => [ 'field_name' => 'John', 'field_email' => 'john@test.com' ],
            '_ff_hp' => '',
            '_ff_t'  => (microtime( true ) * 1000) - 5000,
        ] );

        $this->assertIsArray( $result );
        $this->assertTrue( $result['success'] );
        $this->assertGreaterThan( 0, $result['entry_id'] );

        // Verify entry exists
        $entry = gorilla_forms_get_entry( $form_id, $result['entry_id'] );
        $this->assertNotNull( $entry );
        $this->assertEquals( 'John', $entry['fields']['field_name'] );
    }

    public function test_submit_returns_confirmation() {
        $form_id = $this->make_form( [
            [ 'id' => 'f1', 'type' => 'text', 'label' => 'F1' ],
        ] );

        $result = gorilla_forms_process_submission( $form_id, [
            'values' => [ 'f1' => 'test' ],
            '_ff_hp' => '',
            '_ff_t'  => (microtime( true ) * 1000) - 5000,
        ] );

        $this->assertArrayHasKey( 'confirmation', $result );
        $this->assertEquals( 'message', $result['confirmation']['type'] );
        $this->assertStringContainsString( 'Thanks', $result['confirmation']['message'] );
    }

    // ─── VALIDATION ────────────────────────────────────────────────

    public function test_submit_missing_required_field_returns_error() {
        $form_id = $this->make_form( [
            [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name', 'required' => true ],
        ] );

        $result = gorilla_forms_process_submission( $form_id, [
            'values' => [ 'field_name' => '' ],
            '_ff_hp' => '',
            '_ff_t'  => (microtime( true ) * 1000) - 5000,
        ] );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertEquals( 'validation_failed', $result->get_error_code() );
        $data = $result->get_error_data();
        $this->assertArrayHasKey( 'validation_errors', $data );
        $this->assertArrayHasKey( 'field_name', $data['validation_errors'] );
    }

    public function test_submit_invalid_email_returns_error() {
        $form_id = $this->make_form( [
            [ 'id' => 'field_email', 'type' => 'email', 'label' => 'Email', 'required' => true ],
        ] );

        $result = gorilla_forms_process_submission( $form_id, [
            'values' => [ 'field_email' => 'not-an-email' ],
            '_ff_hp' => '',
            '_ff_t'  => (microtime( true ) * 1000) - 5000,
        ] );

        $this->assertInstanceOf( WP_Error::class, $result );
    }

    // ─── SPAM PROTECTION ───────────────────────────────────────────

    public function test_submit_with_honeypot_rejected() {
        $form_id = $this->make_form( [
            [ 'id' => 'f1', 'type' => 'text', 'label' => 'F1' ],
        ] );

        $result = gorilla_forms_process_submission( $form_id, [
            'values' => [ 'f1' => 'test' ],
            '_ff_hp' => 'bot-filled-this',
            '_ff_t'  => (microtime( true ) * 1000) - 5000,
        ] );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertEquals( 'spam_detected', $result->get_error_code() );
    }

    public function test_submit_too_fast_rejected() {
        $form_id = $this->make_form( [
            [ 'id' => 'f1', 'type' => 'text', 'label' => 'F1' ],
        ] );

        $result = gorilla_forms_process_submission( $form_id, [
            'values' => [ 'f1' => 'test' ],
            '_ff_hp' => '',
            '_ff_t'  => (microtime( true ) * 1000) - 100, // Only 100ms ago — too fast
        ] );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertEquals( 'spam_detected', $result->get_error_code() );
    }

    // ─── FORM STATUS ───────────────────────────────────────────────

    public function test_submit_to_draft_form_rejected() {
        $form_id = gorilla_forms_create_form( [
            'title'  => 'Draft Form',
            'status' => 'draft',
            'schema' => [
                'version' => 1, 'title' => 'Draft', 'fields' => [ [ 'id' => 'f1', 'type' => 'text', 'label' => 'F1' ] ],
                'notifications' => [], 'confirmations' => [], 'conditionalLogic' => [], 'pages' => [],
            ],
        ] );

        $result = gorilla_forms_process_submission( $form_id, [
            'values' => [ 'f1' => 'test' ],
            '_ff_hp' => '',
            '_ff_t'  => (microtime( true ) * 1000) - 5000,
        ] );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertEquals( 'form_not_active', $result->get_error_code() );
    }

    public function test_submit_to_nonexistent_form_rejected() {
        $result = gorilla_forms_process_submission( 999999, [
            'values' => [],
            '_ff_hp' => '',
            '_ff_t'  => (microtime( true ) * 1000) - 5000,
        ] );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertEquals( 'form_not_found', $result->get_error_code() );
    }

    // ─── CONDITIONAL LOGIC ─────────────────────────────────────────

    public function test_hidden_field_not_validated() {
        $form_id = $this->make_form( [
            [ 'id' => 'field_trigger', 'type' => 'select', 'label' => 'Show Extra?', 'options' => [ [ 'label' => 'Yes', 'value' => 'yes' ], [ 'label' => 'No', 'value' => 'no' ] ] ],
            [
                'id'       => 'field_extra',
                'type'     => 'text',
                'label'    => 'Extra Field',
                'required' => true,
                'conditionalLogic' => [
                    'type'    => 'all',
                    'rules'   => [ [ 'field' => 'field_trigger', 'operator' => 'is', 'value' => 'yes' ] ],
                    'actions' => [ [ 'type' => 'show', 'target' => 'field_extra' ] ],
                ],
            ],
        ] );

        // Submit with trigger = 'no' → extra field is HIDDEN → should NOT trigger required error
        $result = gorilla_forms_process_submission( $form_id, [
            'values' => [ 'field_trigger' => 'no', 'field_extra' => '' ],
            '_ff_hp' => '',
            '_ff_t'  => (microtime( true ) * 1000) - 5000,
        ] );

        $this->assertIsArray( $result );
        $this->assertTrue( $result['success'] );
    }

    public function test_visible_required_field_validated() {
        $form_id = $this->make_form( [
            [ 'id' => 'field_trigger', 'type' => 'select', 'label' => 'Show Extra?', 'options' => [] ],
            [
                'id'       => 'field_extra',
                'type'     => 'text',
                'label'    => 'Extra Field',
                'required' => true,
                'conditionalLogic' => [
                    'type'    => 'all',
                    'rules'   => [ [ 'field' => 'field_trigger', 'operator' => 'is', 'value' => 'yes' ] ],
                    'actions' => [ [ 'type' => 'show', 'target' => 'field_extra' ] ],
                ],
            ],
        ] );

        // Submit with trigger = 'yes' → extra field is VISIBLE → required check applies
        $result = gorilla_forms_process_submission( $form_id, [
            'values' => [ 'field_trigger' => 'yes', 'field_extra' => '' ],
            '_ff_hp' => '',
            '_ff_t'  => (microtime( true ) * 1000) - 5000,
        ] );

        $this->assertInstanceOf( WP_Error::class, $result );
        $data = $result->get_error_data();
        $this->assertArrayHasKey( 'field_extra', $data['validation_errors'] );
    }

    public function test_hidden_field_not_saved_in_entry() {
        $form_id = $this->make_form( [
            [ 'id' => 'field_trigger', 'type' => 'text', 'label' => 'Trigger' ],
            [
                'id'    => 'field_hidden',
                'type'  => 'text',
                'label' => 'Hidden',
                'conditionalLogic' => [
                    'type'    => 'all',
                    'rules'   => [ [ 'field' => 'field_trigger', 'operator' => 'is', 'value' => 'show' ] ],
                    'actions' => [ [ 'type' => 'show', 'target' => 'field_hidden' ] ],
                ],
            ],
        ] );

        $result = gorilla_forms_process_submission( $form_id, [
            'values' => [ 'field_trigger' => 'hide', 'field_hidden' => 'should-not-be-saved' ],
            '_ff_hp' => '',
            '_ff_t'  => (microtime( true ) * 1000) - 5000,
        ] );

        $this->assertIsArray( $result );
        $entry = gorilla_forms_get_entry( $form_id, $result['entry_id'] );
        // Hidden field value should be null/empty (column exists but was not populated)
        $hidden_value = $entry['fields']['field_hidden'] ?? null;
        $this->assertTrue(
            $hidden_value === null || $hidden_value === '',
            'Hidden field should not have a user-submitted value saved'
        );
    }

    // ─── SANITIZATION ──────────────────────────────────────────────

    public function test_xss_stripped_from_text_field() {
        $form_id = $this->make_form( [
            [ 'id' => 'f1', 'type' => 'text', 'label' => 'Name' ],
        ] );

        $result = gorilla_forms_process_submission( $form_id, [
            'values' => [ 'f1' => '<script>alert(1)</script>Hello' ],
            '_ff_hp' => '',
            '_ff_t'  => (microtime( true ) * 1000) - 5000,
        ] );

        $this->assertIsArray( $result );
        $entry = gorilla_forms_get_entry( $form_id, $result['entry_id'] );
        $this->assertStringNotContainsString( '<script>', $entry['fields']['f1'] );
    }
}
