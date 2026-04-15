<?php
/**
 * Tests for schema.php — validation, sanitization, utilities.
 */
class SchemaTest extends Plugin_Unit_TestCase
{
    public function test_generate_field_id_format()
    {
        $id = gorilla_forms_generate_field_id();
        $this->assertStringStartsWith('field_', $id);
        $this->assertEquals(14, strlen($id)); // field_ + 8 hex chars
    }

    public function test_generate_field_id_unique()
    {
        $ids = [];
        for ($i = 0; $i < 100; $i++) {
            $ids[] = gorilla_forms_generate_field_id();
        }
        $this->assertCount(100, array_unique($ids));
    }

    public function test_validate_schema_valid()
    {
        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name'],
                ['id' => 'field_2', 'type' => 'email', 'label' => 'Email'],
            ],
        ];
        $this->assertTrue(gorilla_forms_validate_schema($schema));
    }

    public function test_validate_schema_missing_fields()
    {
        $result = gorilla_forms_validate_schema([]);
        $this->assertInstanceOf(WP_Error::class, $result);
    }

    public function test_validate_schema_missing_field_id()
    {
        $schema = [
            'fields' => [
                ['type' => 'text', 'label' => 'Name'],
            ],
        ];
        $result = gorilla_forms_validate_schema($schema);
        $this->assertInstanceOf(WP_Error::class, $result);
    }

    public function test_validate_schema_duplicate_field_id()
    {
        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text'],
                ['id' => 'field_1', 'type' => 'email'],
            ],
        ];
        $result = gorilla_forms_validate_schema($schema);
        $this->assertInstanceOf(WP_Error::class, $result);
    }

    public function test_sanitize_schema_basic()
    {
        $schema = [
            'version' => 1,
            'title' => '  My Form  ',
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name', 'required' => true],
            ],
        ];
        $result = gorilla_forms_sanitize_schema($schema);

        $this->assertEquals(1, $result['version']);
        $this->assertEquals('My Form', $result['title']);
        $this->assertCount(1, $result['fields']);
        $this->assertEquals('field_1', $result['fields'][0]['id']);
        $this->assertTrue($result['fields'][0]['required']);
    }

    public function test_sanitize_schema_fills_defaults()
    {
        $result = gorilla_forms_sanitize_schema([]);

        $this->assertEquals(1, $result['version']);
        $this->assertEquals('', $result['title']);
        $this->assertIsArray($result['fields']);
        $this->assertIsArray($result['pages']);
        $this->assertIsArray($result['conditionalLogic']);
        $this->assertIsArray($result['notifications']);
        $this->assertIsArray($result['confirmations']);
    }

    public function test_sanitize_field_generates_id_if_missing()
    {
        $field = gorilla_forms_sanitize_field(['type' => 'text', 'label' => 'Test']);
        $this->assertStringStartsWith('field_', $field['id']);
    }

    public function test_schema_to_columns_skips_layout()
    {
        $schema = [
            'fields' => [
                ['id' => 'field_name', 'type' => 'text'],
                ['id' => 'field_section', 'type' => 'section'],
                ['id' => 'field_email', 'type' => 'email'],
                ['id' => 'field_break', 'type' => 'page_break'],
            ],
        ];

        $columns = gorilla_forms_schema_to_columns($schema);
        $this->assertCount(2, $columns);
        $this->assertEquals('field_name', $columns[0]['id']);
        $this->assertEquals('field_email', $columns[1]['id']);
    }
}
