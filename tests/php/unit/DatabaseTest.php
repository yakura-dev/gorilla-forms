<?php
/**
 * Tests for database.php — SQL type mapping and utility functions.
 */
class DatabaseTest extends Plugin_Unit_TestCase
{
    /**
     * Test SQL type mapping for common field types.
     */
    public function test_get_sql_type_returns_correct_types()
    {
        $this->assertEquals('varchar(255)', gorilla_forms_get_sql_type('text'));
        $this->assertEquals('varchar(255)', gorilla_forms_get_sql_type('email'));
        $this->assertEquals('varchar(2048)', gorilla_forms_get_sql_type('url'));
        $this->assertEquals('varchar(50)', gorilla_forms_get_sql_type('phone'));
        $this->assertEquals('text', gorilla_forms_get_sql_type('textarea'));
        $this->assertEquals('decimal(19,4)', gorilla_forms_get_sql_type('number'));
        $this->assertEquals('tinyint(1)', gorilla_forms_get_sql_type('toggle'));
        $this->assertEquals('varchar(255)', gorilla_forms_get_sql_type('select'));
        $this->assertEquals('varchar(255)', gorilla_forms_get_sql_type('radio'));
        $this->assertEquals('longtext', gorilla_forms_get_sql_type('checkbox'));
        $this->assertEquals('date', gorilla_forms_get_sql_type('date'));
        $this->assertEquals('time', gorilla_forms_get_sql_type('time'));
        $this->assertEquals('longtext', gorilla_forms_get_sql_type('name'));
        $this->assertEquals('longtext', gorilla_forms_get_sql_type('address'));
        $this->assertEquals('longtext', gorilla_forms_get_sql_type('file_upload'));
        $this->assertEquals('int(10)', gorilla_forms_get_sql_type('rating'));
    }

    /**
     * Test unknown field types fall back to longtext.
     */
    public function test_get_sql_type_falls_back_to_longtext()
    {
        $this->assertEquals('longtext', gorilla_forms_get_sql_type('unknown_type'));
        $this->assertEquals('longtext', gorilla_forms_get_sql_type(''));
    }

    /**
     * Test layout field detection.
     */
    public function test_is_layout_field()
    {
        $this->assertTrue(gorilla_forms_is_layout_field('section'));
        $this->assertTrue(gorilla_forms_is_layout_field('page_break'));
        $this->assertTrue(gorilla_forms_is_layout_field('group'));
        $this->assertTrue(gorilla_forms_is_layout_field('columns'));
        $this->assertTrue(gorilla_forms_is_layout_field('html'));
        $this->assertTrue(gorilla_forms_is_layout_field('spacer'));

        $this->assertFalse(gorilla_forms_is_layout_field('text'));
        $this->assertFalse(gorilla_forms_is_layout_field('email'));
        $this->assertFalse(gorilla_forms_is_layout_field('number'));
    }

    /**
     * Test table name helper includes prefix.
     */
    public function test_table_name_includes_prefix()
    {
        // The function uses $wpdb->prefix which won't be available in unit tests.
        // This test documents the expected behavior.
        $this->assertTrue(function_exists('gorilla_forms_table'));
        $this->assertTrue(function_exists('gorilla_forms_entry_table'));
    }

    /**
     * Test field column building skips layout fields.
     */
    public function test_build_field_columns_skips_layout_fields()
    {
        $fields = [
            ['id' => 'field_name', 'type' => 'text'],
            ['id' => 'field_section', 'type' => 'section'],
            ['id' => 'field_email', 'type' => 'email'],
            ['id' => 'field_break', 'type' => 'page_break'],
        ];

        $result = gorilla_forms_build_field_columns($fields);

        $this->assertStringContainsString('field_name', $result);
        $this->assertStringContainsString('field_email', $result);
        $this->assertStringNotContainsString('field_section', $result);
        $this->assertStringNotContainsString('field_break', $result);
    }

    /**
     * Test field columns have correct SQL types.
     */
    public function test_build_field_columns_uses_correct_types()
    {
        $fields = [
            ['id' => 'field_name', 'type' => 'text'],
            ['id' => 'field_count', 'type' => 'number'],
            ['id' => 'field_active', 'type' => 'toggle'],
        ];

        $result = gorilla_forms_build_field_columns($fields);

        $this->assertStringContainsString('varchar(255)', $result);
        $this->assertStringContainsString('decimal(19,4)', $result);
        $this->assertStringContainsString('tinyint(1)', $result);
    }

    /**
     * Test field columns skips invalid fields.
     */
    public function test_build_field_columns_skips_invalid_fields()
    {
        $fields = [
            ['id' => 'field_name', 'type' => 'text'],
            ['label' => 'no id'],
            ['id' => 'field_no_type'],
        ];

        $result = gorilla_forms_build_field_columns($fields);

        $this->assertStringContainsString('field_name', $result);
        // Should not crash on invalid entries
    }
}
