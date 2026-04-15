<?php
/**
 * Integration tests for schema operations:
 * alter entry table when fields change, validate schema, and sanitize schema.
 */
class SchemaOperationsTest extends Plugin_Integration_TestCase {

    /**
     * Helper: create a published form with given fields.
     *
     * @param array $fields Field definitions.
     * @return int Form ID.
     */
    private function make_form( array $fields ): int {
        return gorilla_forms_create_form( [
            'title'  => 'Schema Ops Test',
            'status' => 'published',
            'schema' => [
                'version'          => 1,
                'title'            => 'Schema Ops Test',
                'fields'           => $fields,
                'notifications'    => [],
                'confirmations'    => [],
                'conditionalLogic' => [],
                'pages'            => [],
            ],
        ] );
    }

    // ── ALTER ENTRY TABLE WHEN FIELDS CHANGE ──────────────────────

    public function test_new_field_column_added_after_schema_update() {
        global $wpdb;

        // Create form with one field.
        $form_id = $this->make_form( [
            [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name' ],
        ] );

        // Submit an entry to verify table works.
        $entry_id = gorilla_forms_create_entry( $form_id, [ 'field_name' => 'Alice' ] );
        $this->assertIsInt( $entry_id );

        // Update schema to add a new field.
        gorilla_forms_update_form( $form_id, [
            'schema' => [
                'version' => 2,
                'title'   => 'Schema Ops Test',
                'fields'  => [
                    [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name' ],
                    [ 'id' => 'field_email', 'type' => 'email', 'label' => 'Email' ],
                ],
                'notifications'    => [],
                'confirmations'    => [],
                'conditionalLogic' => [],
                'pages'            => [],
            ],
        ] );

        // Verify the new column exists in the entry table.
        $table = gorilla_forms_entry_table( $form_id );
        $columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );

        $this->assertContains( 'field_name', $columns );
        $this->assertContains( 'field_email', $columns );

        // Insert entry with the new field.
        $entry_id_2 = gorilla_forms_create_entry( $form_id, [
            'field_name'  => 'Bob',
            'field_email' => 'bob@example.com',
        ] );
        $this->assertIsInt( $entry_id_2 );

        $entry = gorilla_forms_get_entry( $form_id, $entry_id_2 );
        $this->assertEquals( 'Bob', $entry['fields']['field_name'] );
        $this->assertEquals( 'bob@example.com', $entry['fields']['field_email'] );
    }

    public function test_existing_columns_not_duplicated() {
        global $wpdb;

        $form_id = $this->make_form( [
            [ 'id' => 'field_x', 'type' => 'text', 'label' => 'X' ],
        ] );

        // Update with the same field — should not error.
        gorilla_forms_update_form( $form_id, [
            'schema' => [
                'version' => 2,
                'title'   => 'Schema Ops Test',
                'fields'  => [
                    [ 'id' => 'field_x', 'type' => 'text', 'label' => 'X' ],
                ],
                'notifications'    => [],
                'confirmations'    => [],
                'conditionalLogic' => [],
                'pages'            => [],
            ],
        ] );

        $table = gorilla_forms_entry_table( $form_id );
        $columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );

        // Count occurrences of field_x.
        $count = count( array_filter( $columns, function ( $c ) {
            return $c === 'field_x';
        } ) );
        $this->assertEquals( 1, $count, 'Column should appear exactly once' );
    }

    public function test_layout_fields_not_added_as_columns() {
        global $wpdb;

        $form_id = $this->make_form( [
            [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name' ],
            [ 'id' => 'field_section', 'type' => 'section', 'label' => 'Section' ],
            [ 'id' => 'field_html', 'type' => 'html', 'label' => 'HTML Block' ],
        ] );

        $table = gorilla_forms_entry_table( $form_id );
        $columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );

        $this->assertContains( 'field_name', $columns );
        $this->assertNotContains( 'field_section', $columns );
        $this->assertNotContains( 'field_html', $columns );
    }

    public function test_various_field_types_get_correct_sql_types() {
        global $wpdb;

        $form_id = $this->make_form( [
            [ 'id' => 'field_text', 'type' => 'text', 'label' => 'Text' ],
            [ 'id' => 'field_num', 'type' => 'number', 'label' => 'Number' ],
            [ 'id' => 'field_check', 'type' => 'checkbox', 'label' => 'Checkbox' ],
            [ 'id' => 'field_toggle', 'type' => 'toggle', 'label' => 'Toggle' ],
            [ 'id' => 'field_date', 'type' => 'date', 'label' => 'Date' ],
        ] );

        $table = gorilla_forms_entry_table( $form_id );
        $columns_info = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`", ARRAY_A );

        $col_types = [];
        foreach ( $columns_info as $col ) {
            $col_types[ $col['Field'] ] = $col['Type'];
        }

        $this->assertArrayHasKey( 'field_text', $col_types );
        $this->assertArrayHasKey( 'field_num', $col_types );
        $this->assertArrayHasKey( 'field_check', $col_types );
        $this->assertArrayHasKey( 'field_toggle', $col_types );
        $this->assertArrayHasKey( 'field_date', $col_types );

        // Verify correct SQL types.
        $this->assertStringContainsString( 'varchar', $col_types['field_text'] );
        $this->assertStringContainsString( 'decimal', $col_types['field_num'] );
        $this->assertStringContainsString( 'longtext', $col_types['field_check'] );
        $this->assertStringContainsString( 'tinyint', $col_types['field_toggle'] );
        $this->assertStringContainsString( 'date', $col_types['field_date'] );
    }

    // ── VALIDATE SCHEMA ───────────────────────────────────────────

    public function test_validate_schema_accepts_valid_schema() {
        $schema = [
            'fields' => [
                [ 'id' => 'field_1', 'type' => 'text', 'label' => 'Name' ],
                [ 'id' => 'field_2', 'type' => 'email', 'label' => 'Email' ],
            ],
        ];
        $this->assertTrue( gorilla_forms_validate_schema( $schema ) );
    }

    public function test_validate_schema_rejects_missing_fields_key() {
        $result = gorilla_forms_validate_schema( [] );
        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertEquals( 'invalid_schema', $result->get_error_code() );
    }

    public function test_validate_schema_rejects_field_without_id() {
        $result = gorilla_forms_validate_schema( [
            'fields' => [
                [ 'type' => 'text', 'label' => 'No ID' ],
            ],
        ] );
        $this->assertInstanceOf( WP_Error::class, $result );
    }

    public function test_validate_schema_rejects_field_without_type() {
        $result = gorilla_forms_validate_schema( [
            'fields' => [
                [ 'id' => 'f1', 'label' => 'No Type' ],
            ],
        ] );
        $this->assertInstanceOf( WP_Error::class, $result );
    }

    public function test_validate_schema_rejects_duplicate_ids() {
        $result = gorilla_forms_validate_schema( [
            'fields' => [
                [ 'id' => 'field_dup', 'type' => 'text' ],
                [ 'id' => 'field_dup', 'type' => 'email' ],
            ],
        ] );
        $this->assertInstanceOf( WP_Error::class, $result );
    }

    public function test_validate_schema_collects_multiple_errors() {
        $result = gorilla_forms_validate_schema( [
            'fields' => [
                [ 'type' => 'text' ],         // missing id
                [ 'id' => 'f1' ],             // missing type
                [ 'id' => 'f2', 'type' => 'email' ],
                [ 'id' => 'f2', 'type' => 'text' ], // duplicate
            ],
        ] );

        $this->assertInstanceOf( WP_Error::class, $result );
        $messages = $result->get_error_messages();
        $this->assertGreaterThanOrEqual( 3, count( $messages ), 'Should report all errors' );
    }

    // ── SANITIZE SCHEMA ───────────────────────────────────────────

    public function test_sanitize_schema_strips_html_from_title() {
        $result = gorilla_forms_sanitize_schema( [
            'title'  => '<b>Bold</b> Title',
            'fields' => [],
        ] );
        $this->assertEquals( 'Bold Title', $result['title'] );
    }

    public function test_sanitize_schema_generates_field_id_if_missing() {
        $result = gorilla_forms_sanitize_schema( [
            'fields' => [
                [ 'type' => 'text', 'label' => 'Test' ],
            ],
        ] );
        $this->assertStringStartsWith( 'field_', $result['fields'][0]['id'] );
    }

    public function test_sanitize_schema_preserves_notifications_and_confirmations() {
        $schema = [
            'fields'        => [],
            'notifications' => [ [ 'id' => 'n1', 'to' => 'a@b.com' ] ],
            'confirmations' => [ [ 'id' => 'c1', 'message' => 'Done' ] ],
        ];
        $result = gorilla_forms_sanitize_schema( $schema );

        $this->assertCount( 1, $result['notifications'] );
        $this->assertCount( 1, $result['confirmations'] );
    }

    public function test_sanitize_schema_fills_empty_arrays_for_missing_keys() {
        $result = gorilla_forms_sanitize_schema( [ 'fields' => [] ] );

        $this->assertIsArray( $result['pages'] );
        $this->assertIsArray( $result['conditionalLogic'] );
        $this->assertIsArray( $result['notifications'] );
        $this->assertIsArray( $result['confirmations'] );
    }

    public function test_sanitize_field_preserves_passthrough_keys() {
        $field = gorilla_forms_sanitize_field( [
            'id'       => 'field_sel',
            'type'     => 'select',
            'label'    => 'Color',
            'required' => true,
            'options'  => [
                [ 'label' => 'Red', 'value' => 'red' ],
                [ 'label' => 'Blue', 'value' => 'blue' ],
            ],
        ] );

        $this->assertEquals( 'field_sel', $field['id'] );
        $this->assertTrue( $field['required'] );
        $this->assertCount( 2, $field['options'] );
    }

    // ── ENTRY TABLE CREATION WITH REAL SCHEMA ─────────────────────

    public function test_create_form_creates_entry_table_automatically() {
        global $wpdb;

        $form_id = $this->make_form( [
            [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name' ],
        ] );

        $table = gorilla_forms_entry_table( $form_id );
        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

        $this->assertEquals( $table, $exists, 'Entry table should be created on form creation' );
    }

    public function test_alter_entry_table_creates_table_if_missing() {
        global $wpdb;

        // Create a form then drop its entry table.
        $form_id = $this->make_form( [
            [ 'id' => 'field_a', 'type' => 'text', 'label' => 'A' ],
        ] );
        $table = gorilla_forms_entry_table( $form_id );
        $wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );

        // alter_entry_table should recreate it.
        $result = gorilla_forms_alter_entry_table( $form_id, [
            [ 'id' => 'field_a', 'type' => 'text', 'label' => 'A' ],
            [ 'id' => 'field_b', 'type' => 'email', 'label' => 'B' ],
        ] );

        $this->assertTrue( $result );

        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        $this->assertEquals( $table, $exists );
    }

    public function test_schema_update_increments_version() {
        $form_id = $this->make_form( [
            [ 'id' => 'f1', 'type' => 'text', 'label' => 'F1' ],
        ] );

        $form = gorilla_forms_get_form( $form_id );
        $this->assertEquals( 1, $form['version'] );

        gorilla_forms_update_form( $form_id, [
            'schema' => [
                'version' => 2,
                'title'   => 'V2',
                'fields'  => [
                    [ 'id' => 'f1', 'type' => 'text', 'label' => 'F1' ],
                    [ 'id' => 'f2', 'type' => 'text', 'label' => 'F2' ],
                ],
                'notifications'    => [],
                'confirmations'    => [],
                'conditionalLogic' => [],
                'pages'            => [],
            ],
        ] );

        $updated = gorilla_forms_get_form( $form_id );
        $this->assertEquals( 2, $updated['version'] );
    }

    public function test_schema_update_creates_revision() {
        $form_id = $this->make_form( [
            [ 'id' => 'f1', 'type' => 'text', 'label' => 'F1' ],
        ] );

        gorilla_forms_update_form( $form_id, [
            'schema' => [
                'fields' => [ [ 'id' => 'f1', 'type' => 'text', 'label' => 'Updated' ] ],
            ],
        ] );

        $revisions = gorilla_forms_get_revisions( $form_id );
        $this->assertNotEmpty( $revisions, 'Revision should be created when schema changes' );
    }
}
