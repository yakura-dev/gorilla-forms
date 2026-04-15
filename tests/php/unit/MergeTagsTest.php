<?php
/**
 * Tests for includes/merge-tags.php
 */
class MergeTagsTest extends Plugin_Unit_TestCase
{
    private function makeEntry(array $fields = [], array $overrides = []): array
    {
        return array_merge([
            'id'         => 42,
            'created_at' => '2024-06-15 10:00:00',
            'ip_address' => '192.168.1.1',
            'fields'     => $fields,
        ], $overrides);
    }

    private function makeForm(array $fields = [], array $overrides = []): array
    {
        return array_merge([
            'id'     => 1,
            'title'  => 'Contact Form',
            'schema' => ['fields' => $fields],
        ], $overrides);
    }

    // ─── SYSTEM TAGS ───────────────────────────────────────────────

    public function test_admin_email_tag()
    {
        $GLOBALS['_test_options']['admin_email'] = 'admin@test.com';
        $result = gorilla_forms_process_merge_tags('{admin_email}', $this->makeEntry(), $this->makeForm());
        $this->assertEquals('admin@test.com', $result);
    }

    public function test_site_name_tag()
    {
        $result = gorilla_forms_process_merge_tags('{site_name}', $this->makeEntry(), $this->makeForm());
        $this->assertEquals('Test Site', $result);
    }

    public function test_site_url_tag()
    {
        $result = gorilla_forms_process_merge_tags('{site_url}', $this->makeEntry(), $this->makeForm());
        $this->assertEquals('http://localhost', $result);
    }

    // ─── ENTRY TAGS ────────────────────────────────────────────────

    public function test_entry_id_tag()
    {
        $result = gorilla_forms_process_merge_tags('{entry:id}', $this->makeEntry(), $this->makeForm());
        $this->assertEquals('42', $result);
    }

    public function test_entry_created_at_tag()
    {
        $result = gorilla_forms_process_merge_tags('{entry:created_at}', $this->makeEntry(), $this->makeForm());
        $this->assertEquals('2024-06-15 10:00:00', $result);
    }

    public function test_entry_ip_tag()
    {
        $result = gorilla_forms_process_merge_tags('{entry:ip}', $this->makeEntry(), $this->makeForm());
        $this->assertEquals('192.168.1.1', $result);
    }

    // ─── FORM TAGS ─────────────────────────────────────────────────

    public function test_form_title_tag()
    {
        $result = gorilla_forms_process_merge_tags('{form:title}', $this->makeEntry(), $this->makeForm());
        $this->assertEquals('Contact Form', $result);
    }

    public function test_form_id_tag()
    {
        $result = gorilla_forms_process_merge_tags('{form:id}', $this->makeEntry(), $this->makeForm());
        $this->assertEquals('1', $result);
    }

    // ─── FIELD TAGS ────────────────────────────────────────────────

    public function test_field_value_tag()
    {
        $entry = $this->makeEntry(['field_name' => 'John']);
        $result = gorilla_forms_process_merge_tags('Hello {field_name}!', $entry, $this->makeForm());
        $this->assertEquals('Hello John!', $result);
    }

    public function test_field_sub_part_tag()
    {
        $entry = $this->makeEntry(['field_name' => ['first' => 'John', 'last' => 'Doe']]);
        $result = gorilla_forms_process_merge_tags('{field_name:first} {field_name:last}', $entry, $this->makeForm());
        $this->assertEquals('John Doe', $result);
    }

    public function test_array_field_joined()
    {
        $entry = $this->makeEntry(['field_colors' => ['red', 'blue', 'green']]);
        $result = gorilla_forms_process_merge_tags('{field_colors}', $entry, $this->makeForm());
        $this->assertEquals('red, blue, green', $result);
    }

    public function test_unknown_tag_left_as_is()
    {
        $result = gorilla_forms_process_merge_tags('{unknown_tag}', $this->makeEntry(), $this->makeForm());
        $this->assertEquals('{unknown_tag}', $result);
    }

    public function test_multiple_tags_in_one_string()
    {
        $entry = $this->makeEntry(['field_name' => 'John', 'field_email' => 'john@test.com']);
        $result = gorilla_forms_process_merge_tags(
            'Name: {field_name}, Email: {field_email}',
            $entry,
            $this->makeForm()
        );
        $this->assertEquals('Name: John, Email: john@test.com', $result);
    }

    // ─── ALL FIELDS TABLE ──────────────────────────────────────────

    public function test_all_fields_generates_html_table()
    {
        $entry = $this->makeEntry(['field_name' => 'John']);
        $form = $this->makeForm([['id' => 'field_name', 'type' => 'text', 'label' => 'Name']]);
        $result = gorilla_forms_process_merge_tags('{all_fields}', $entry, $form);
        $this->assertStringContainsString('<table', $result);
        $this->assertStringContainsString('Name', $result);
        $this->assertStringContainsString('John', $result);
    }

    public function test_all_fields_escapes_html_values()
    {
        $entry = $this->makeEntry(['field_xss' => '<script>alert(1)</script>']);
        $form = $this->makeForm([['id' => 'field_xss', 'type' => 'text', 'label' => 'Input']]);
        $result = gorilla_forms_process_merge_tags('{all_fields}', $entry, $form);
        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    public function test_all_fields_skips_layout_fields()
    {
        $form = $this->makeForm([
            ['id' => 'field_name', 'type' => 'text', 'label' => 'Name'],
            ['id' => 'field_break', 'type' => 'page_break', 'label' => 'Break'],
            ['id' => 'field_section', 'type' => 'section', 'label' => 'Section'],
        ]);
        $entry = $this->makeEntry(['field_name' => 'John']);
        $result = gorilla_forms_process_merge_tags('{all_fields}', $entry, $form);
        $this->assertStringContainsString('Name', $result);
        $this->assertStringNotContainsString('Break', $result);
        $this->assertStringNotContainsString('Section', $result);
    }

    // ─── EDGE CASES ────────────────────────────────────────────────

    public function test_empty_string_returns_empty()
    {
        $result = gorilla_forms_process_merge_tags('', $this->makeEntry(), $this->makeForm());
        $this->assertEquals('', $result);
    }

    public function test_no_tags_returns_same_string()
    {
        $result = gorilla_forms_process_merge_tags('Hello World', $this->makeEntry(), $this->makeForm());
        $this->assertEquals('Hello World', $result);
    }

    public function test_missing_sub_part_returns_empty()
    {
        $entry = $this->makeEntry(['field_name' => ['first' => 'John']]);
        $result = gorilla_forms_process_merge_tags('{field_name:middle}', $entry, $this->makeForm());
        $this->assertEquals('', $result);
    }

    // ─── ALL_FIELDS HIDDEN FIELD EXCLUSION ────────────────────────

    public function test_all_fields_excludes_hidden_type()
    {
        $entry = $this->makeEntry([
            'field_name'   => 'John',
            'field_hidden' => 'secret_tracking_value',
        ]);
        $form = $this->makeForm();
        $form['schema']['fields'] = [
            ['id' => 'field_name', 'type' => 'text', 'label' => 'Name'],
            ['id' => 'field_hidden', 'type' => 'hidden', 'label' => 'Tracker'],
        ];
        $result = gorilla_forms_process_merge_tags('{all_fields}', $entry, $form);
        $this->assertStringContainsString('John', $result);
        $this->assertStringNotContainsString('secret_tracking_value', $result);
        $this->assertStringNotContainsString('Tracker', $result);
    }

    public function test_all_fields_includes_visible_fields()
    {
        $entry = $this->makeEntry([
            'field_email' => 'test@example.com',
            'field_text'  => 'Hello',
        ]);
        $form = $this->makeForm();
        $form['schema']['fields'] = [
            ['id' => 'field_email', 'type' => 'email', 'label' => 'Email'],
            ['id' => 'field_text', 'type' => 'text', 'label' => 'Message'],
        ];
        $result = gorilla_forms_process_merge_tags('{all_fields}', $entry, $form);
        $this->assertStringContainsString('test@example.com', $result);
        $this->assertStringContainsString('Hello', $result);
    }
}
