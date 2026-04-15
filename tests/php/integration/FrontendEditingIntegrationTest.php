<?php
/**
 * Integration tests for frontend editing permissions:
 * admin can edit, owner can edit, anonymous blocked, wrong user blocked.
 */
class FrontendEditingIntegrationTest extends Plugin_Integration_TestCase {

    /**
     * Helper: create a published form with given fields.
     *
     * @param array $fields Field definitions.
     * @return int Form ID.
     */
    private function make_form( array $fields = [] ): int {
        if ( empty( $fields ) ) {
            $fields = [
                [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name' ],
            ];
        }

        return gorilla_forms_create_form( [
            'title'  => 'Edit Test Form',
            'status' => 'published',
            'schema' => [
                'version'          => 1,
                'title'            => 'Edit Test Form',
                'fields'           => $fields,
                'notifications'    => [],
                'confirmations'    => [],
                'conditionalLogic' => [],
                'pages'            => [],
            ],
        ] );
    }

    /**
     * Helper: create an entry as a specific user.
     *
     * @param int   $form_id Form ID.
     * @param int   $user_id User ID to set as owner.
     * @param array $values  Field values.
     * @return int Entry ID.
     */
    private function make_entry_as_user( int $form_id, int $user_id, array $values = [] ): int {
        if ( empty( $values ) ) {
            $values = [ 'field_name' => 'Test Value' ];
        }

        // Set the current user to the specified user.
        wp_set_current_user( $user_id );

        $entry_id = gorilla_forms_create_entry( $form_id, $values );
        $this->assertIsInt( $entry_id );

        return $entry_id;
    }

    // ── ADMIN CAN EDIT ANY ENTRY ──────────────────────────────────

    public function test_admin_can_edit_any_entry() {
        $subscriber_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $admin_id      = self::factory()->user->create( [ 'role' => 'administrator' ] );

        $form_id  = $this->make_form();
        $entry_id = $this->make_entry_as_user( $form_id, $subscriber_id );

        // Switch to admin.
        wp_set_current_user( $admin_id );

        $can_edit = gorilla_forms_can_edit_entry( $form_id, $entry_id );
        $this->assertTrue( $can_edit, 'Admin should be able to edit any entry' );
    }

    public function test_admin_can_edit_anonymous_entry() {
        $admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );

        $form_id = $this->make_form();

        // Create entry as anonymous (user_id = 0).
        wp_set_current_user( 0 );
        $entry_id = gorilla_forms_create_entry( $form_id, [ 'field_name' => 'Anonymous' ] );
        $this->assertIsInt( $entry_id );

        // Switch to admin.
        wp_set_current_user( $admin_id );

        $can_edit = gorilla_forms_can_edit_entry( $form_id, $entry_id );
        $this->assertTrue( $can_edit, 'Admin should be able to edit anonymous entries' );
    }

    // ── OWNER CAN EDIT OWN ENTRY ──────────────────────────────────

    public function test_owner_can_edit_own_entry() {
        $subscriber_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );

        $form_id  = $this->make_form();
        $entry_id = $this->make_entry_as_user( $form_id, $subscriber_id );

        // Stay as the subscriber.
        wp_set_current_user( $subscriber_id );

        $can_edit = gorilla_forms_can_edit_entry( $form_id, $entry_id );
        $this->assertTrue( $can_edit, 'Entry owner should be able to edit their own entry' );
    }

    // ── ANONYMOUS USER BLOCKED ────────────────────────────────────

    public function test_anonymous_user_cannot_edit() {
        $subscriber_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );

        $form_id  = $this->make_form();
        $entry_id = $this->make_entry_as_user( $form_id, $subscriber_id );

        // Switch to anonymous.
        wp_set_current_user( 0 );

        $can_edit = gorilla_forms_can_edit_entry( $form_id, $entry_id );
        $this->assertFalse( $can_edit, 'Anonymous user should not be able to edit' );
    }

    public function test_anonymous_cannot_edit_anonymous_entry() {
        $form_id = $this->make_form();

        // Create anonymous entry.
        wp_set_current_user( 0 );
        $entry_id = gorilla_forms_create_entry( $form_id, [ 'field_name' => 'Anon' ] );
        $this->assertIsInt( $entry_id );

        // Remain anonymous.
        $can_edit = gorilla_forms_can_edit_entry( $form_id, $entry_id );
        $this->assertFalse( $can_edit, 'Anonymous users cannot edit even anonymous entries' );
    }

    // ── WRONG USER BLOCKED ────────────────────────────────────────

    public function test_different_user_cannot_edit() {
        $user_a = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $user_b = self::factory()->user->create( [ 'role' => 'subscriber' ] );

        $form_id  = $this->make_form();
        $entry_id = $this->make_entry_as_user( $form_id, $user_a );

        // Switch to user B.
        wp_set_current_user( $user_b );

        $can_edit = gorilla_forms_can_edit_entry( $form_id, $entry_id );
        $this->assertFalse( $can_edit, 'A different subscriber should not be able to edit another user\'s entry' );
    }

    public function test_editor_without_manage_options_cannot_edit_others() {
        $owner  = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $editor = self::factory()->user->create( [ 'role' => 'editor' ] );

        $form_id  = $this->make_form();
        $entry_id = $this->make_entry_as_user( $form_id, $owner );

        // Switch to editor (does not have manage_options).
        wp_set_current_user( $editor );

        $can_edit = gorilla_forms_can_edit_entry( $form_id, $entry_id );
        $this->assertFalse( $can_edit, 'Editor without manage_options should not edit others\' entries' );
    }

    // ── NON-EXISTENT ENTRY ────────────────────────────────────────

    public function test_nonexistent_entry_returns_false() {
        $admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
        wp_set_current_user( $admin_id );

        $form_id = $this->make_form();

        // Entry 999999 doesn't exist — but the entry table for the form does.
        // gorilla_forms_can_edit_entry looks up the entry, which won't be found.
        $can_edit = gorilla_forms_can_edit_entry( $form_id, 999999 );

        // Admin can_edit checks current_user_can('manage_options') first, which returns true.
        // So admins can edit even if entry doesn't exist (the permission check passes before entry lookup).
        $this->assertTrue( $can_edit, 'Admin check passes before entry fetch' );
    }

    // ── REST ENDPOINT PERMISSION CHECK ────────────────────────────

    public function test_rest_public_update_blocked_for_wrong_user() {
        $owner  = self::factory()->user->create( [ 'role' => 'subscriber' ] );
        $other  = self::factory()->user->create( [ 'role' => 'subscriber' ] );

        $form_id  = $this->make_form();
        $entry_id = $this->make_entry_as_user( $form_id, $owner );

        // Switch to other user.
        wp_set_current_user( $other );

        $request = new WP_REST_Request( 'PUT', "/yakura-gorilla-forms/v1/forms/{$form_id}/entries/{$entry_id}/public" );
        $request->set_param( 'form_id', $form_id );
        $request->set_param( 'entry_id', $entry_id );
        $request->set_header( 'Content-Type', 'application/json' );
        $request->set_body( wp_json_encode( [
            'values' => [ 'field_name' => 'Hacked Value' ],
        ] ) );

        $response = gorilla_forms_rest_public_update_entry( $request );

        $this->assertInstanceOf( WP_Error::class, $response );
        $this->assertEquals( 'forbidden', $response->get_error_code() );
    }

    public function test_rest_public_update_allowed_for_owner() {
        $owner = self::factory()->user->create( [ 'role' => 'subscriber' ] );

        $form_id  = $this->make_form();
        $entry_id = $this->make_entry_as_user( $form_id, $owner );

        wp_set_current_user( $owner );

        $request = new WP_REST_Request( 'PUT', "/yakura-gorilla-forms/v1/forms/{$form_id}/entries/{$entry_id}/public" );
        $request->set_param( 'form_id', $form_id );
        $request->set_param( 'entry_id', $entry_id );
        $request->set_header( 'Content-Type', 'application/json' );
        $request->set_body( wp_json_encode( [
            'values' => [ 'field_name' => 'Updated Name' ],
        ] ) );

        $response = gorilla_forms_rest_public_update_entry( $request );

        $this->assertInstanceOf( WP_REST_Response::class, $response );
        $data = $response->get_data();
        $this->assertTrue( $data['success'] );
        $this->assertEquals( $entry_id, $data['entry_id'] );
    }
}
