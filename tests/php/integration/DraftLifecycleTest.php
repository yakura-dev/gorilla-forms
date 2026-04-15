<?php
/**
 * Integration tests for draft save/resume/delete lifecycle.
 */
class DraftLifecycleTest extends Plugin_Integration_TestCase {

    private int $form_id = 0;

    public function set_up(): void {
        parent::set_up();
        $this->form_id = gorilla_forms_create_form( [ 'title' => 'Draft Test Form' ] );
    }

    public function test_save_draft_creates_token() {
        $result = gorilla_forms_save_draft( $this->form_id, [
            'values'       => [ 'field_name' => 'John' ],
            'current_page' => 1,
        ] );

        $this->assertIsArray( $result );
        $this->assertArrayHasKey( 'token', $result );
        $this->assertNotEmpty( $result['token'] );
        $this->assertEquals( 64, strlen( $result['token'] ) );
    }

    public function test_retrieve_draft_by_token() {
        $saved = gorilla_forms_save_draft( $this->form_id, [
            'values'       => [ 'field_x' => 'hello' ],
            'current_page' => 2,
        ] );

        $draft = gorilla_forms_get_draft( $this->form_id, $saved['token'] );
        $this->assertNotNull( $draft );
        $this->assertEquals( 'hello', $draft['values']['field_x'] );
        $this->assertEquals( 2, $draft['current_page'] );
    }

    public function test_update_existing_draft() {
        $saved = gorilla_forms_save_draft( $this->form_id, [
            'values'       => [ 'field_x' => 'v1' ],
            'current_page' => 1,
        ] );

        // Update with same token
        gorilla_forms_save_draft( $this->form_id, [
            'token'        => $saved['token'],
            'values'       => [ 'field_x' => 'v2' ],
            'current_page' => 3,
        ] );

        $draft = gorilla_forms_get_draft( $this->form_id, $saved['token'] );
        $this->assertEquals( 'v2', $draft['values']['field_x'] );
        $this->assertEquals( 3, $draft['current_page'] );
    }

    public function test_draft_wrong_form_returns_null() {
        $saved = gorilla_forms_save_draft( $this->form_id, [ 'values' => [] ] );
        $other_form = gorilla_forms_create_form( [ 'title' => 'Other' ] );

        // Try to get the draft with a different form ID
        $draft = gorilla_forms_get_draft( $other_form, $saved['token'] );
        $this->assertNull( $draft );
    }

    public function test_delete_draft() {
        $saved = gorilla_forms_save_draft( $this->form_id, [ 'values' => [] ] );
        $deleted = gorilla_forms_delete_draft( $this->form_id, $saved['token'] );

        $this->assertTrue( $deleted );
        $this->assertNull( gorilla_forms_get_draft( $this->form_id, $saved['token'] ) );
    }

    public function test_expired_draft_not_returned() {
        global $wpdb;

        $saved = gorilla_forms_save_draft( $this->form_id, [ 'values' => [ 'x' => 1 ] ] );

        // Manually expire the draft
        $wpdb->update(
            gorilla_forms_table( 'drafts' ),
            [ 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 3600 ) ],
            [ 'token' => $saved['token'] ]
        );

        $draft = gorilla_forms_get_draft( $this->form_id, $saved['token'] );
        $this->assertNull( $draft );
    }

    public function test_cleanup_removes_expired_drafts() {
        global $wpdb;

        $saved = gorilla_forms_save_draft( $this->form_id, [ 'values' => [] ] );

        // Expire it
        $wpdb->update(
            gorilla_forms_table( 'drafts' ),
            [ 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 3600 ) ],
            [ 'token' => $saved['token'] ]
        );

        gorilla_forms_cleanup_expired_drafts();

        // Verify it's gone from DB (not just expired in query)
        $row = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM " . gorilla_forms_table( 'drafts' ) . " WHERE token = %s",
            $saved['token']
        ) );
        $this->assertEquals( 0, (int) $row );
    }
}
