<?php
/**
 * Tests for forms.php — schema helpers and form data formatting.
 *
 * Note: form CRUD functions require $wpdb which is not available in unit tests.
 * These tests cover the pure functions that don't need database access.
 */
class FormsTest extends Plugin_Unit_TestCase
{
    /**
     * Test default schema has required structure.
     */
    public function test_default_schema_structure()
    {
        $schema = gorilla_forms_default_schema('Test Form');

        $this->assertIsArray($schema);
        $this->assertEquals(1, $schema['version']);
        $this->assertEquals('Test Form', $schema['title']);
        $this->assertIsArray($schema['fields']);
        $this->assertIsArray($schema['pages']);
        $this->assertIsArray($schema['conditionalLogic']);
        $this->assertIsArray($schema['notifications']);
        $this->assertIsArray($schema['confirmations']);
    }

    /**
     * Test default schema has admin notification.
     */
    public function test_default_schema_has_admin_notification()
    {
        $schema = gorilla_forms_default_schema('Contact');

        $this->assertCount(1, $schema['notifications']);

        $notif = $schema['notifications'][0];
        $this->assertEquals('notif_admin', $notif['id']);
        $this->assertEquals('email', $notif['channel']);
        $this->assertEquals('{admin_email}', $notif['to']);
        $this->assertTrue($notif['isActive']);
    }

    /**
     * Test default schema has default confirmation.
     */
    public function test_default_schema_has_default_confirmation()
    {
        $schema = gorilla_forms_default_schema('Signup');

        $this->assertCount(1, $schema['confirmations']);

        $confirm = $schema['confirmations'][0];
        $this->assertEquals('confirm_default', $confirm['id']);
        $this->assertEquals('message', $confirm['type']);
        $this->assertTrue($confirm['isDefault']);
    }

    /**
     * Test format_form_row decodes JSON fields.
     */
    public function test_format_form_row_decodes_json()
    {
        $schema = ['version' => 1, 'title' => 'Test', 'fields' => []];
        $settings = ['key' => 'value'];

        $row = [
            'id'           => '42',
            'title'        => 'My Form',
            'slug'         => 'my-form',
            'schema_data'  => json_encode($schema),
            'settings_data' => json_encode($settings),
            'status'       => 'published',
            'version'      => '3',
            'entry_count'  => '15',
            'created_by'   => '1',
            'created_at'   => '2026-01-01 00:00:00',
            'updated_at'   => '2026-01-02 00:00:00',
        ];

        $result = gorilla_forms_format_form_row($row);

        $this->assertSame(42, $result['id']);
        $this->assertEquals('My Form', $result['title']);
        $this->assertEquals('my-form', $result['slug']);
        $this->assertEquals($schema, $result['schema']);
        $this->assertEquals($settings, $result['settings']);
        $this->assertEquals('published', $result['status']);
        $this->assertSame(3, $result['version']);
        $this->assertSame(15, $result['entry_count']);
        $this->assertSame(1, $result['created_by']);
    }

    /**
     * Test format_form_row handles invalid JSON gracefully.
     */
    public function test_format_form_row_handles_invalid_json()
    {
        $row = [
            'id'           => '1',
            'title'        => 'Bad Form',
            'slug'         => 'bad-form',
            'schema_data'  => 'not valid json',
            'settings_data' => '',
            'status'       => 'draft',
            'version'      => '1',
            'entry_count'  => '0',
            'created_by'   => '1',
            'created_at'   => '2026-01-01 00:00:00',
            'updated_at'   => '2026-01-01 00:00:00',
        ];

        $result = gorilla_forms_format_form_row($row);

        $this->assertIsArray($result['schema']);
        $this->assertEmpty($result['schema']);
        $this->assertIsArray($result['settings']);
        $this->assertEmpty($result['settings']);
    }

    /**
     * Test REST GET forms endpoint function exists.
     */
    public function test_rest_get_forms_function_exists()
    {
        $this->assertTrue(function_exists('gorilla_forms_rest_get_forms'));
    }

    /**
     * Test REST create form function exists.
     */
    public function test_rest_create_form_function_exists()
    {
        $this->assertTrue(function_exists('gorilla_forms_rest_create_form'));
    }

    /**
     * Test REST update form function exists.
     */
    public function test_rest_update_form_function_exists()
    {
        $this->assertTrue(function_exists('gorilla_forms_rest_update_form'));
    }

    /**
     * Test REST delete form function exists.
     */
    public function test_rest_delete_form_function_exists()
    {
        $this->assertTrue(function_exists('gorilla_forms_rest_delete_form'));
    }

    /**
     * Test REST duplicate form function exists.
     */
    public function test_rest_duplicate_form_function_exists()
    {
        $this->assertTrue(function_exists('gorilla_forms_rest_duplicate_form'));
    }
}
