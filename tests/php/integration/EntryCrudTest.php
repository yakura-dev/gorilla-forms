<?php
/**
 * Integration tests for entry CRUD operations with a real database.
 */
class EntryCrudTest extends Plugin_Integration_TestCase {

    private int $form_id = 0;

    public function set_up(): void {
        parent::set_up();
        // Create a form with fields for testing entries
        $this->form_id = gorilla_forms_create_form( [
            'title'  => 'Entry Test Form',
            'status' => 'published',
            'schema' => [
                'version' => 1,
                'title'   => 'Entry Test Form',
                'fields'  => [
                    [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name', 'required' => true ],
                    [ 'id' => 'field_email', 'type' => 'email', 'label' => 'Email' ],
                    [ 'id' => 'field_age', 'type' => 'number', 'label' => 'Age' ],
                ],
                'notifications'    => [],
                'confirmations'    => [],
                'conditionalLogic' => [],
                'pages'            => [],
            ],
        ] );
    }

    public function test_create_entry_returns_id() {
        $entry_id = gorilla_forms_create_entry( $this->form_id, [
            'field_name'  => 'John Doe',
            'field_email' => 'john@example.com',
        ] );

        $this->assertIsInt( $entry_id );
        $this->assertGreaterThan( 0, $entry_id );
    }

    public function test_create_entry_auto_creates_table() {
        // Create a new form — the entry table shouldn't exist yet
        $new_form_id = gorilla_forms_create_form( [
            'title'  => 'New Form',
            'schema' => [
                'version' => 1,
                'title'   => 'New Form',
                'fields'  => [ [ 'id' => 'field_x', 'type' => 'text', 'label' => 'X' ] ],
                'notifications' => [], 'confirmations' => [], 'conditionalLogic' => [], 'pages' => [],
            ],
        ] );

        // Creating an entry should auto-create the table
        $entry_id = gorilla_forms_create_entry( $new_form_id, [ 'field_x' => 'hello' ] );
        $this->assertIsInt( $entry_id );
    }

    public function test_get_entry_returns_correct_data() {
        $entry_id = gorilla_forms_create_entry( $this->form_id, [
            'field_name'  => 'Jane',
            'field_email' => 'jane@test.com',
            'field_age'   => 25,
        ] );

        $entry = gorilla_forms_get_entry( $this->form_id, $entry_id );
        $this->assertNotNull( $entry );
        $this->assertEquals( $entry_id, $entry['id'] );
        $this->assertEquals( 'Jane', $entry['fields']['field_name'] );
        $this->assertEquals( 'jane@test.com', $entry['fields']['field_email'] );
    }

    public function test_get_entry_returns_null_for_missing() {
        $this->assertNull( gorilla_forms_get_entry( $this->form_id, 999999 ) );
    }

    public function test_get_entries_pagination() {
        for ( $i = 0; $i < 5; $i++ ) {
            gorilla_forms_create_entry( $this->form_id, [ 'field_name' => "User {$i}" ] );
        }

        $result = gorilla_forms_get_entries( $this->form_id, [ 'per_page' => 2, 'page' => 1 ] );
        $this->assertCount( 2, $result['items'] );
        $this->assertEquals( 5, $result['total'] );
        $this->assertEquals( 3, $result['total_pages'] );
    }

    public function test_get_entries_status_filter() {
        gorilla_forms_create_entry( $this->form_id, [ 'field_name' => 'Active' ] );
        $trash_id = gorilla_forms_create_entry( $this->form_id, [ 'field_name' => 'Trashed' ] );
        gorilla_forms_update_entry( $this->form_id, $trash_id, [ 'status' => 'trash' ] );

        $result = gorilla_forms_get_entries( $this->form_id, [ 'status' => 'active' ] );
        $this->assertEquals( 1, $result['total'] );
        $this->assertEquals( 'Active', $result['items'][0]['fields']['field_name'] );
    }

    public function test_get_entries_user_id_filter() {
        // Create entries with different user IDs
        wp_set_current_user( 1 );
        gorilla_forms_create_entry( $this->form_id, [ 'field_name' => 'Admin Entry' ] );

        wp_set_current_user( 2 );
        gorilla_forms_create_entry( $this->form_id, [ 'field_name' => 'User 2 Entry' ] );

        $result = gorilla_forms_get_entries( $this->form_id, [ 'user_id' => 1 ] );
        $this->assertEquals( 1, $result['total'] );
        $this->assertEquals( 'Admin Entry', $result['items'][0]['fields']['field_name'] );
    }

    public function test_get_entries_orderby_whitelist() {
        gorilla_forms_create_entry( $this->form_id, [ 'field_name' => 'A' ] );
        gorilla_forms_create_entry( $this->form_id, [ 'field_name' => 'B' ] );

        // Valid orderby
        $result = gorilla_forms_get_entries( $this->form_id, [ 'orderby' => 'id', 'order' => 'ASC' ] );
        $this->assertEquals( 'A', $result['items'][0]['fields']['field_name'] );

        // Invalid orderby falls back to created_at
        $result = gorilla_forms_get_entries( $this->form_id, [ 'orderby' => 'DROP TABLE; --' ] );
        $this->assertNotEmpty( $result['items'] );
    }

    public function test_update_entry() {
        $entry_id = gorilla_forms_create_entry( $this->form_id, [ 'field_name' => 'Original' ] );
        gorilla_forms_update_entry( $this->form_id, $entry_id, [ 'field_name' => 'Updated' ] );

        $entry = gorilla_forms_get_entry( $this->form_id, $entry_id );
        $this->assertEquals( 'Updated', $entry['fields']['field_name'] );
    }

    public function test_delete_entry_soft() {
        $entry_id = gorilla_forms_create_entry( $this->form_id, [ 'field_name' => 'Trash Me' ] );
        gorilla_forms_delete_entry( $this->form_id, $entry_id, false );

        $entry = gorilla_forms_get_entry( $this->form_id, $entry_id );
        $this->assertEquals( 'trash', $entry['status'] );
    }

    public function test_delete_entry_force() {
        $entry_id = gorilla_forms_create_entry( $this->form_id, [ 'field_name' => 'Delete Me' ] );
        gorilla_forms_delete_entry( $this->form_id, $entry_id, true );

        $this->assertNull( gorilla_forms_get_entry( $this->form_id, $entry_id ) );
    }

    public function test_entry_count_incremented_on_create() {
        $form_before = gorilla_forms_get_form( $this->form_id );
        $count_before = $form_before['entry_count'];

        gorilla_forms_create_entry( $this->form_id, [ 'field_name' => 'Counted' ] );

        $form_after = gorilla_forms_get_form( $this->form_id );
        $this->assertEquals( $count_before + 1, $form_after['entry_count'] );
    }

    public function test_entry_count_decremented_on_force_delete() {
        gorilla_forms_create_entry( $this->form_id, [ 'field_name' => 'A' ] );
        $entry_id = gorilla_forms_create_entry( $this->form_id, [ 'field_name' => 'B' ] );

        $form_before = gorilla_forms_get_form( $this->form_id );
        gorilla_forms_delete_entry( $this->form_id, $entry_id, true );
        $form_after = gorilla_forms_get_form( $this->form_id );

        $this->assertEquals( $form_before['entry_count'] - 1, $form_after['entry_count'] );
    }

    public function test_entry_event_logged_on_create() {
        global $wpdb;
        $entry_id = gorilla_forms_create_entry( $this->form_id, [ 'field_name' => 'Logged' ] );

        $events = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM " . gorilla_forms_table( 'entry_events' ) . " WHERE entry_id = %d AND form_id = %d",
            $entry_id, $this->form_id
        ), ARRAY_A );

        $this->assertNotEmpty( $events );
        $this->assertEquals( 'created', $events[0]['event_type'] );
    }
}
