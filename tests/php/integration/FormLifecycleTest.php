<?php
/**
 * Integration tests for form CRUD operations with a real database.
 */
class FormLifecycleTest extends Plugin_Integration_TestCase {

    public function test_create_form_returns_id() {
        $id = gorilla_forms_create_form( [ 'title' => 'Test Form' ] );
        $this->assertIsInt( $id );
        $this->assertGreaterThan( 0, $id );
    }

    public function test_create_form_stores_correct_data() {
        $id = gorilla_forms_create_form( [
            'title'  => 'Contact Us',
            'status' => 'published',
        ] );
        $form = gorilla_forms_get_form( $id );

        $this->assertNotNull( $form );
        $this->assertEquals( 'Contact Us', $form['title'] );
        $this->assertEquals( 'published', $form['status'] );
        $this->assertEquals( 1, $form['version'] );
        $this->assertEquals( 0, $form['entry_count'] );
    }

    public function test_create_form_generates_schema_with_defaults() {
        $id = gorilla_forms_create_form( [ 'title' => 'My Form' ] );
        $form = gorilla_forms_get_form( $id );

        $this->assertIsArray( $form['schema'] );
        $this->assertArrayHasKey( 'fields', $form['schema'] );
        $this->assertArrayHasKey( 'notifications', $form['schema'] );
        $this->assertArrayHasKey( 'confirmations', $form['schema'] );
    }

    public function test_create_form_sanitizes_title() {
        $id = gorilla_forms_create_form( [ 'title' => '  <script>alert(1)</script>My Form  ' ] );
        $form = gorilla_forms_get_form( $id );

        $this->assertStringNotContainsString( '<script>', $form['title'] );
    }

    public function test_create_form_rejects_invalid_status() {
        $id = gorilla_forms_create_form( [ 'title' => 'Test', 'status' => 'hacked' ] );
        $form = gorilla_forms_get_form( $id );

        $this->assertEquals( 'draft', $form['status'] );
    }

    public function test_get_form_returns_null_for_missing() {
        $this->assertNull( gorilla_forms_get_form( 999999 ) );
    }

    public function test_update_form_changes_title() {
        $id = gorilla_forms_create_form( [ 'title' => 'Original' ] );
        gorilla_forms_update_form( $id, [ 'title' => 'Updated' ] );
        $form = gorilla_forms_get_form( $id );

        $this->assertEquals( 'Updated', $form['title'] );
    }

    public function test_update_form_schema_increments_version() {
        $id = gorilla_forms_create_form( [ 'title' => 'Test' ] );
        $form = gorilla_forms_get_form( $id );
        $this->assertEquals( 1, $form['version'] );

        gorilla_forms_update_form( $id, [
            'schema' => [
                'fields' => [ [ 'id' => 'field_abc', 'type' => 'text', 'label' => 'Name' ] ],
            ],
        ] );
        $form = gorilla_forms_get_form( $id );

        $this->assertEquals( 2, $form['version'] );
    }

    public function test_update_form_schema_creates_revision() {
        $id = gorilla_forms_create_form( [ 'title' => 'Test' ] );
        gorilla_forms_update_form( $id, [ 'schema' => [ 'fields' => [] ] ] );

        $revisions = gorilla_forms_get_revisions( $id );
        $this->assertNotEmpty( $revisions );
        $this->assertEquals( 1, $revisions[0]['version'] );
    }

    public function test_delete_form_soft_archives() {
        $id = gorilla_forms_create_form( [ 'title' => 'To Archive' ] );
        $result = gorilla_forms_delete_form( $id, false );

        $this->assertTrue( $result );
        $form = gorilla_forms_get_form( $id );
        $this->assertEquals( 'archived', $form['status'] );
    }

    public function test_delete_form_force_removes_completely() {
        $id = gorilla_forms_create_form( [ 'title' => 'To Delete' ] );
        $result = gorilla_forms_delete_form( $id, true );

        $this->assertTrue( $result );
        $this->assertNull( gorilla_forms_get_form( $id ) );
    }

    public function test_duplicate_form_creates_copy() {
        $id = gorilla_forms_create_form( [
            'title'  => 'Original',
            'status' => 'published',
        ] );

        $copy_id = gorilla_forms_duplicate_form( $id );
        $this->assertIsInt( $copy_id );
        $this->assertNotEquals( $id, $copy_id );

        $copy = gorilla_forms_get_form( $copy_id );
        $this->assertStringContainsString( 'Copy', $copy['title'] );
        $this->assertEquals( 'draft', $copy['status'] );
    }

    public function test_get_forms_pagination() {
        for ( $i = 0; $i < 5; $i++ ) {
            gorilla_forms_create_form( [ 'title' => "Form {$i}" ] );
        }

        $result = gorilla_forms_get_forms( [ 'per_page' => 2, 'page' => 1 ] );
        $this->assertCount( 2, $result['items'] );
        $this->assertEquals( 5, $result['total'] );
        $this->assertEquals( 3, $result['total_pages'] );
    }

    public function test_get_forms_search() {
        gorilla_forms_create_form( [ 'title' => 'Contact Form' ] );
        gorilla_forms_create_form( [ 'title' => 'Payment Form' ] );
        gorilla_forms_create_form( [ 'title' => 'Survey' ] );

        $result = gorilla_forms_get_forms( [ 'search' => 'Form' ] );
        $this->assertEquals( 2, $result['total'] );
    }

    public function test_get_forms_status_filter() {
        gorilla_forms_create_form( [ 'title' => 'Draft', 'status' => 'draft' ] );
        gorilla_forms_create_form( [ 'title' => 'Published', 'status' => 'published' ] );

        $result = gorilla_forms_get_forms( [ 'status' => 'published' ] );
        $this->assertEquals( 1, $result['total'] );
        $this->assertEquals( 'Published', $result['items'][0]['title'] );
    }

    public function test_get_form_counts() {
        gorilla_forms_create_form( [ 'title' => 'D1', 'status' => 'draft' ] );
        gorilla_forms_create_form( [ 'title' => 'D2', 'status' => 'draft' ] );
        gorilla_forms_create_form( [ 'title' => 'P1', 'status' => 'published' ] );

        $counts = gorilla_forms_get_form_counts();
        $this->assertEquals( 2, $counts['draft'] );
        $this->assertEquals( 1, $counts['published'] );
        $this->assertEquals( 3, $counts['all'] );
    }

    public function test_restore_revision() {
        $id = gorilla_forms_create_form( [ 'title' => 'Test' ] );
        $original_schema = gorilla_forms_get_form( $id )['schema'];

        // Update schema twice to create revisions
        gorilla_forms_update_form( $id, [ 'schema' => [ 'fields' => [ [ 'id' => 'f1', 'type' => 'text', 'label' => 'V2' ] ] ] ] );
        gorilla_forms_update_form( $id, [ 'schema' => [ 'fields' => [ [ 'id' => 'f1', 'type' => 'text', 'label' => 'V3' ] ] ] ] );

        $revisions = gorilla_forms_get_revisions( $id );
        $this->assertGreaterThanOrEqual( 2, count( $revisions ) );

        // Restore the first revision (version 1)
        $first_revision = end( $revisions );
        gorilla_forms_restore_revision( $id, $first_revision['id'] );

        $form = gorilla_forms_get_form( $id );
        $this->assertEquals( $original_schema, $form['schema'] );
    }
}
