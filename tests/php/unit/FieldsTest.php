<?php
/**
 * Tests for fields.php — field type registry.
 */
class FieldsTest extends Plugin_Unit_TestCase
{
    public function test_get_field_types_returns_array()
    {
        $types = gorilla_forms_get_field_types();
        $this->assertIsArray($types);
        $this->assertNotEmpty($types);
    }

    public function test_all_field_types_have_required_keys()
    {
        $types = gorilla_forms_get_field_types();
        foreach ($types as $slug => $type) {
            $this->assertArrayHasKey('type', $type, "Field {$slug} missing 'type'");
            $this->assertArrayHasKey('label', $type, "Field {$slug} missing 'label'");
            $this->assertArrayHasKey('category', $type, "Field {$slug} missing 'category'");
            $this->assertArrayHasKey('icon', $type, "Field {$slug} missing 'icon'");
            $this->assertArrayHasKey('defaults', $type, "Field {$slug} missing 'defaults'");
            $this->assertEquals($slug, $type['type'], "Field slug '{$slug}' doesn't match type '{$type['type']}'");
        }
    }

    public function test_standard_fields_exist()
    {
        $types = gorilla_forms_get_field_types();
        $standard = ['text', 'textarea', 'number', 'email', 'select', 'radio', 'checkbox', 'hidden', 'phone', 'url', 'toggle'];
        foreach ($standard as $type) {
            $this->assertArrayHasKey($type, $types, "Standard field '{$type}' not registered");
            $this->assertEquals('standard', $types[$type]['category']);
        }
    }

    public function test_advanced_fields_exist()
    {
        $types = gorilla_forms_get_field_types();
        $advanced = ['name', 'address', 'date', 'time', 'file_upload'];
        foreach ($advanced as $type) {
            $this->assertArrayHasKey($type, $types, "Advanced field '{$type}' not registered");
            $this->assertEquals('advanced', $types[$type]['category']);
        }
    }

    public function test_layout_fields_exist()
    {
        $types = gorilla_forms_get_field_types();
        $layout = ['section', 'page_break', 'html', 'spacer'];
        foreach ($layout as $type) {
            $this->assertArrayHasKey($type, $types, "Layout field '{$type}' not registered");
            $this->assertEquals('layout', $types[$type]['category']);
        }
    }

    public function test_get_field_type_returns_type()
    {
        $type = gorilla_forms_get_field_type('text');
        $this->assertIsArray($type);
        $this->assertEquals('text', $type['type']);
    }

    public function test_get_field_type_returns_null_for_unknown()
    {
        $this->assertNull(gorilla_forms_get_field_type('nonexistent'));
    }

    public function test_get_field_types_by_category_groups_correctly()
    {
        $grouped = gorilla_forms_get_field_types_by_category();
        $this->assertArrayHasKey('standard', $grouped);
        $this->assertArrayHasKey('advanced', $grouped);
        $this->assertArrayHasKey('layout', $grouped);
        $this->assertNotEmpty($grouped['standard']);
        $this->assertNotEmpty($grouped['advanced']);
        $this->assertNotEmpty($grouped['layout']);
    }
}
