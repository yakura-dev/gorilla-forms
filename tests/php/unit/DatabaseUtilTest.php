<?php
/**
 * Tests for includes/database.php — utility functions (no actual DB required).
 */
class DatabaseUtilTest extends Plugin_Unit_TestCase
{
    // ─── TABLE NAMES ───────────────────────────────────────────────

    public function test_table_name_uses_prefix()
    {
        $table = gorilla_forms_table('forms');
        $this->assertEquals('wp_gf_forms', $table);
    }

    public function test_entry_table_name_includes_form_id()
    {
        $table = gorilla_forms_entry_table(42);
        $this->assertEquals('wp_gf_entries_42', $table);
    }

    public function test_entry_table_name_absints_form_id()
    {
        $table = gorilla_forms_entry_table(-5);
        $this->assertEquals('wp_gf_entries_5', $table);
    }

    // ─── LAYOUT FIELD DETECTION ────────────────────────────────────

    public function test_layout_fields_detected()
    {
        $layout_types = ['section', 'page_break', 'group', 'columns', 'html', 'spacer'];
        foreach ($layout_types as $type) {
            $this->assertTrue(
                gorilla_forms_is_layout_field($type),
                "Expected '{$type}' to be a layout field"
            );
        }
    }

    public function test_non_layout_fields_not_detected()
    {
        $data_types = ['text', 'email', 'number', 'checkbox', 'file_upload', 'rating', 'repeater'];
        foreach ($data_types as $type) {
            $this->assertFalse(
                gorilla_forms_is_layout_field($type),
                "Expected '{$type}' NOT to be a layout field"
            );
        }
    }

    // ─── SQL TYPE MAPPING ──────────────────────────────────────────

    public function test_sql_type_for_known_types()
    {
        $this->assertEquals('varchar(255)', gorilla_forms_get_sql_type('text'));
        $this->assertEquals('varchar(255)', gorilla_forms_get_sql_type('email'));
        $this->assertEquals('decimal(19,4)', gorilla_forms_get_sql_type('number'));
        $this->assertEquals('text', gorilla_forms_get_sql_type('textarea'));
        $this->assertEquals('tinyint(1)', gorilla_forms_get_sql_type('toggle'));
        $this->assertEquals('date', gorilla_forms_get_sql_type('date'));
        $this->assertEquals('time', gorilla_forms_get_sql_type('time'));
        $this->assertEquals('longtext', gorilla_forms_get_sql_type('file_upload'));
        $this->assertEquals('int(10)', gorilla_forms_get_sql_type('rating'));
    }

    public function test_sql_type_unknown_defaults_to_longtext()
    {
        $this->assertEquals('longtext', gorilla_forms_get_sql_type('unknown_type'));
    }

    // ─── BUILD FIELD COLUMNS ───────────────────────────────────────

    public function test_build_field_columns_skips_layout()
    {
        $fields = [
            ['id' => 'field_1', 'type' => 'text'],
            ['id' => 'field_break', 'type' => 'page_break'],
            ['id' => 'field_2', 'type' => 'email'],
        ];
        $result = gorilla_forms_build_field_columns($fields);
        $this->assertStringContainsString('field_1', $result);
        $this->assertStringContainsString('field_2', $result);
        $this->assertStringNotContainsString('field_break', $result);
    }

    public function test_build_field_columns_empty_array()
    {
        $result = gorilla_forms_build_field_columns([]);
        $this->assertEquals('', $result);
    }

    public function test_build_field_columns_skips_fields_without_id()
    {
        $fields = [
            ['type' => 'text'], // no id
            ['id' => 'field_1', 'type' => 'text'],
        ];
        $result = gorilla_forms_build_field_columns($fields);
        $this->assertStringContainsString('field_1', $result);
    }

    // ─── FORMAT ENTRY ROW ─────────────────────────────────────────

    public function test_format_entry_row_preserves_numeric_string_fields()
    {
        // A text field storing "42" must NOT be converted to integer 42
        $row = [
            'id' => '1', 'status' => 'active', 'is_read' => '0', 'is_starred' => '0',
            'ip_address' => '127.0.0.1', 'user_agent' => 'Test', 'user_id' => '1',
            'source_url' => '', 'created_at' => '2024-01-01 00:00:00',
            'updated_at' => '2024-01-01 00:00:00',
            'field_text' => '42',
        ];
        $entry = gorilla_forms_format_entry_row($row, 1);
        $this->assertSame('42', $entry['fields']['field_text']);
    }

    public function test_format_entry_row_decodes_json_array_fields()
    {
        $row = [
            'id' => '1', 'status' => 'active', 'is_read' => '0', 'is_starred' => '0',
            'ip_address' => '', 'user_agent' => '', 'user_id' => '0',
            'source_url' => '', 'created_at' => '2024-01-01 00:00:00',
            'updated_at' => '2024-01-01 00:00:00',
            'field_checkbox' => '["opt1","opt2"]',
        ];
        $entry = gorilla_forms_format_entry_row($row, 1);
        $this->assertIsArray($entry['fields']['field_checkbox']);
        $this->assertEquals(['opt1', 'opt2'], $entry['fields']['field_checkbox']);
    }

    public function test_format_entry_row_decodes_json_object_fields()
    {
        $row = [
            'id' => '1', 'status' => 'active', 'is_read' => '0', 'is_starred' => '0',
            'ip_address' => '', 'user_agent' => '', 'user_id' => '0',
            'source_url' => '', 'created_at' => '2024-01-01 00:00:00',
            'updated_at' => '2024-01-01 00:00:00',
            'field_name' => '{"first":"John","last":"Doe"}',
        ];
        $entry = gorilla_forms_format_entry_row($row, 1);
        $this->assertIsArray($entry['fields']['field_name']);
        $this->assertEquals('John', $entry['fields']['field_name']['first']);
    }

    public function test_format_entry_row_preserves_plain_text_fields()
    {
        $row = [
            'id' => '1', 'status' => 'active', 'is_read' => '0', 'is_starred' => '0',
            'ip_address' => '', 'user_agent' => '', 'user_id' => '0',
            'source_url' => '', 'created_at' => '2024-01-01 00:00:00',
            'updated_at' => '2024-01-01 00:00:00',
            'field_text' => 'Hello World',
        ];
        $entry = gorilla_forms_format_entry_row($row, 1);
        $this->assertSame('Hello World', $entry['fields']['field_text']);
    }

    public function test_format_entry_row_preserves_json_boolean_string()
    {
        // "true" as a string should remain a string, not become boolean
        $row = [
            'id' => '1', 'status' => 'active', 'is_read' => '0', 'is_starred' => '0',
            'ip_address' => '', 'user_agent' => '', 'user_id' => '0',
            'source_url' => '', 'created_at' => '2024-01-01 00:00:00',
            'updated_at' => '2024-01-01 00:00:00',
            'field_text' => 'true',
        ];
        $entry = gorilla_forms_format_entry_row($row, 1);
        $this->assertSame('true', $entry['fields']['field_text']);
    }

    public function test_format_entry_row_preserves_json_null_string()
    {
        // "null" as a string should remain a string
        $row = [
            'id' => '1', 'status' => 'active', 'is_read' => '0', 'is_starred' => '0',
            'ip_address' => '', 'user_agent' => '', 'user_id' => '0',
            'source_url' => '', 'created_at' => '2024-01-01 00:00:00',
            'updated_at' => '2024-01-01 00:00:00',
            'field_text' => 'null',
        ];
        $entry = gorilla_forms_format_entry_row($row, 1);
        $this->assertSame('null', $entry['fields']['field_text']);
    }

    public function test_format_entry_row_preserves_float_string()
    {
        $row = [
            'id' => '1', 'status' => 'active', 'is_read' => '0', 'is_starred' => '0',
            'ip_address' => '', 'user_agent' => '', 'user_id' => '0',
            'source_url' => '', 'created_at' => '2024-01-01 00:00:00',
            'updated_at' => '2024-01-01 00:00:00',
            'field_price' => '19.99',
        ];
        $entry = gorilla_forms_format_entry_row($row, 1);
        $this->assertSame('19.99', $entry['fields']['field_price']);
    }
}
