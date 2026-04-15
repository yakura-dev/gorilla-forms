<?php
/**
 * Integration tests for merge tag processing:
 * {all_fields} with real DB entries, XSS escaping, and multi-part fields.
 */
class MergeTagIntegrationTest extends Plugin_Integration_TestCase {

    /**
     * Helper: create a published form with given fields.
     *
     * @param array $fields Field definitions.
     * @return int Form ID.
     */
    private function make_form( array $fields ): int {
        return gorilla_forms_create_form( [
            'title'  => 'Merge Tag Test',
            'status' => 'published',
            'schema' => [
                'version'          => 1,
                'title'            => 'Merge Tag Test',
                'fields'           => $fields,
                'notifications'    => [],
                'confirmations'    => [],
                'conditionalLogic' => [],
                'pages'            => [],
            ],
        ] );
    }

    // ── {all_fields} WITH REAL DB ENTRIES ─────────────────────────

    public function test_all_fields_renders_html_table_for_real_entry() {
        $fields = [
            [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Full Name' ],
            [ 'id' => 'field_email', 'type' => 'email', 'label' => 'Email' ],
        ];
        $form_id = $this->make_form( $fields );

        $entry_id = gorilla_forms_create_entry( $form_id, [
            'field_name'  => 'Jane Doe',
            'field_email' => 'jane@example.com',
        ] );

        $form  = gorilla_forms_get_form( $form_id );
        $entry = gorilla_forms_get_entry( $form_id, $entry_id );

        $result = gorilla_forms_process_merge_tags( '{all_fields}', $entry, $form );

        $this->assertStringContainsString( '<table', $result );
        $this->assertStringContainsString( 'Full Name', $result );
        $this->assertStringContainsString( 'Jane Doe', $result );
        $this->assertStringContainsString( 'Email', $result );
        $this->assertStringContainsString( 'jane@example.com', $result );
    }

    public function test_all_fields_skips_layout_fields() {
        $fields = [
            [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name' ],
            [ 'id' => 'field_section', 'type' => 'section', 'label' => 'Section Header' ],
            [ 'id' => 'field_spacer', 'type' => 'spacer', 'label' => 'Spacer' ],
        ];
        $form_id = $this->make_form( $fields );

        $entry_id = gorilla_forms_create_entry( $form_id, [
            'field_name' => 'Bob',
        ] );

        $form  = gorilla_forms_get_form( $form_id );
        $entry = gorilla_forms_get_entry( $form_id, $entry_id );

        $result = gorilla_forms_process_merge_tags( '{all_fields}', $entry, $form );

        $this->assertStringContainsString( 'Name', $result );
        $this->assertStringNotContainsString( 'Section Header', $result );
        $this->assertStringNotContainsString( 'Spacer', $result );
    }

    public function test_all_fields_shows_mdash_for_empty_fields() {
        $fields = [
            [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name' ],
            [ 'id' => 'field_note', 'type' => 'textarea', 'label' => 'Notes' ],
        ];
        $form_id = $this->make_form( $fields );

        $entry_id = gorilla_forms_create_entry( $form_id, [
            'field_name' => 'Alice',
            'field_note' => '',
        ] );

        $form  = gorilla_forms_get_form( $form_id );
        $entry = gorilla_forms_get_entry( $form_id, $entry_id );

        $result = gorilla_forms_process_merge_tags( '{all_fields}', $entry, $form );

        $this->assertStringContainsString( '&mdash;', $result );
    }

    // ── XSS ESCAPING ──────────────────────────────────────────────

    public function test_all_fields_escapes_xss_in_values() {
        $fields = [
            [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name' ],
        ];
        $form_id = $this->make_form( $fields );

        $entry_id = gorilla_forms_create_entry( $form_id, [
            'field_name' => '<script>alert("xss")</script>',
        ] );

        $form  = gorilla_forms_get_form( $form_id );
        $entry = gorilla_forms_get_entry( $form_id, $entry_id );

        $result = gorilla_forms_process_merge_tags( '{all_fields}', $entry, $form );

        $this->assertStringNotContainsString( '<script>', $result );
        // The value should be HTML-escaped.
        $this->assertStringContainsString( '&lt;script&gt;', $result );
    }

    public function test_all_fields_escapes_xss_in_labels() {
        $fields = [
            [ 'id' => 'field_x', 'type' => 'text', 'label' => '<img onerror=alert(1) src=x>' ],
        ];
        $form_id = $this->make_form( $fields );

        $entry_id = gorilla_forms_create_entry( $form_id, [
            'field_x' => 'safe value',
        ] );

        $form  = gorilla_forms_get_form( $form_id );
        $entry = gorilla_forms_get_entry( $form_id, $entry_id );

        $result = gorilla_forms_process_merge_tags( '{all_fields}', $entry, $form );

        $this->assertStringNotContainsString( '<img', $result );
        $this->assertStringContainsString( '&lt;img', $result );
    }

    // ── MULTI-PART FIELDS ─────────────────────────────────────────

    public function test_merge_tag_resolves_name_subparts() {
        $fields = [
            [ 'id' => 'field_name', 'type' => 'name', 'label' => 'Name', 'parts' => [ 'first', 'last' ] ],
        ];
        $form_id = $this->make_form( $fields );

        $entry_id = gorilla_forms_create_entry( $form_id, [
            'field_name' => [ 'first' => 'John', 'last' => 'Smith' ],
        ] );

        $form  = gorilla_forms_get_form( $form_id );
        $entry = gorilla_forms_get_entry( $form_id, $entry_id );

        $first = gorilla_forms_process_merge_tags( '{field_name:first}', $entry, $form );
        $last  = gorilla_forms_process_merge_tags( '{field_name:last}', $entry, $form );
        $full  = gorilla_forms_process_merge_tags( '{field_name}', $entry, $form );

        $this->assertEquals( 'John', $first );
        $this->assertEquals( 'Smith', $last );
        // When accessed without part, multi-part field joins with space.
        $this->assertStringContainsString( 'John', $full );
        $this->assertStringContainsString( 'Smith', $full );
    }

    public function test_merge_tag_resolves_address_subparts() {
        $fields = [
            [ 'id' => 'field_addr', 'type' => 'address', 'label' => 'Address', 'parts' => [ 'street', 'city', 'state', 'zip' ] ],
        ];
        $form_id = $this->make_form( $fields );

        $entry_id = gorilla_forms_create_entry( $form_id, [
            'field_addr' => [ 'street' => '123 Main St', 'city' => 'Springfield', 'state' => 'IL', 'zip' => '62701' ],
        ] );

        $form  = gorilla_forms_get_form( $form_id );
        $entry = gorilla_forms_get_entry( $form_id, $entry_id );

        $city = gorilla_forms_process_merge_tags( '{field_addr:city}', $entry, $form );
        $this->assertEquals( 'Springfield', $city );

        $zip = gorilla_forms_process_merge_tags( '{field_addr:zip}', $entry, $form );
        $this->assertEquals( '62701', $zip );
    }

    public function test_merge_tag_missing_subpart_returns_empty() {
        $fields = [
            [ 'id' => 'field_name', 'type' => 'name', 'label' => 'Name', 'parts' => [ 'first', 'last' ] ],
        ];
        $form_id = $this->make_form( $fields );

        $entry_id = gorilla_forms_create_entry( $form_id, [
            'field_name' => [ 'first' => 'Solo' ],
        ] );

        $form  = gorilla_forms_get_form( $form_id );
        $entry = gorilla_forms_get_entry( $form_id, $entry_id );

        $last = gorilla_forms_process_merge_tags( '{field_name:last}', $entry, $form );
        $this->assertEquals( '', $last );
    }

    // ── CHECKBOX / ARRAY VALUES ───────────────────────────────────

    public function test_merge_tag_renders_checkbox_array_as_comma_list() {
        $fields = [
            [ 'id' => 'field_colors', 'type' => 'checkbox', 'label' => 'Colors' ],
        ];
        $form_id = $this->make_form( $fields );

        $entry_id = gorilla_forms_create_entry( $form_id, [
            'field_colors' => [ 'red', 'blue', 'green' ],
        ] );

        $form  = gorilla_forms_get_form( $form_id );
        $entry = gorilla_forms_get_entry( $form_id, $entry_id );

        $result = gorilla_forms_process_merge_tags( '{field_colors}', $entry, $form );
        $this->assertEquals( 'red, blue, green', $result );
    }

    // ── ALL_FIELDS WITH MULTI-PART DATA ───────────────────────────

    public function test_all_fields_renders_multipart_field_values() {
        $fields = [
            [ 'id' => 'field_name', 'type' => 'name', 'label' => 'Full Name', 'parts' => [ 'first', 'last' ] ],
        ];
        $form_id = $this->make_form( $fields );

        $entry_id = gorilla_forms_create_entry( $form_id, [
            'field_name' => [ 'first' => 'Jane', 'last' => 'Doe' ],
        ] );

        $form  = gorilla_forms_get_form( $form_id );
        $entry = gorilla_forms_get_entry( $form_id, $entry_id );

        $result = gorilla_forms_process_merge_tags( '{all_fields}', $entry, $form );

        $this->assertStringContainsString( 'Full Name', $result );
        $this->assertStringContainsString( 'Jane', $result );
        $this->assertStringContainsString( 'Doe', $result );
    }

    // ── SYSTEM TAGS ───────────────────────────────────────────────

    public function test_system_tags_resolved_with_real_entry() {
        $fields = [
            [ 'id' => 'f1', 'type' => 'text', 'label' => 'F1' ],
        ];
        $form_id = $this->make_form( $fields );

        $entry_id = gorilla_forms_create_entry( $form_id, [ 'f1' => 'x' ] );
        $form  = gorilla_forms_get_form( $form_id );
        $entry = gorilla_forms_get_entry( $form_id, $entry_id );

        $text = gorilla_forms_process_merge_tags(
            'Form: {form:title}, ID: {form:id}, Entry: {entry:id}',
            $entry,
            $form
        );

        $this->assertStringContainsString( 'Merge Tag Test', $text );
        $this->assertStringContainsString( (string) $form_id, $text );
        $this->assertStringContainsString( (string) $entry_id, $text );
    }

    // ── UNMATCHED TAGS LEFT AS-IS ─────────────────────────────────

    public function test_unmatched_merge_tag_left_intact() {
        $fields = [
            [ 'id' => 'f1', 'type' => 'text', 'label' => 'F1' ],
        ];
        $form_id = $this->make_form( $fields );

        $entry_id = gorilla_forms_create_entry( $form_id, [ 'f1' => 'hello' ] );
        $form  = gorilla_forms_get_form( $form_id );
        $entry = gorilla_forms_get_entry( $form_id, $entry_id );

        $result = gorilla_forms_process_merge_tags( '{nonexistent_field}', $entry, $form );
        $this->assertEquals( '{nonexistent_field}', $result );
    }
}
