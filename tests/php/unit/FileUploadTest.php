<?php
/**
 * Tests for file upload and signature field sanitization/validation.
 */
class FileUploadTest extends Plugin_Unit_TestCase
{
    // ── FILE UPLOAD SANITIZATION ────────────────────────────────

    public function test_sanitize_file_upload_array_returns_sanitized_array()
    {
        $input = [['name' => 'test.pdf', 'size' => 1024]];
        $result = gorilla_forms_sanitize_field_value($input, 'file_upload');
        $this->assertIsArray($result);
    }

    public function test_sanitize_file_upload_json_string_decoded()
    {
        $input = json_encode([['name' => 'doc.pdf']]);
        $result = gorilla_forms_sanitize_field_value($input, 'file_upload');
        // file_upload falls through to default which is longtext → sanitize_array_recursive or sanitize_text
        $this->assertNotNull($result);
    }

    public function test_sanitize_file_upload_empty_returns_empty()
    {
        // Empty string for file_upload should return empty
        $result = gorilla_forms_sanitize_field_value('', 'file_upload');
        $this->assertEmpty($result);
    }

    // ── FILE UPLOAD VALIDATION ──────────────────────────────────

    public function test_validate_file_upload_required_empty_fails()
    {
        $field = ['type' => 'file_upload', 'label' => 'File', 'required' => true];
        $result = gorilla_forms_validate_field_value('', $field);
        $this->assertIsString($result);
        $this->assertStringContainsString('required', $result);
    }

    public function test_validate_file_upload_required_with_value_passes()
    {
        $field = ['type' => 'file_upload', 'label' => 'File', 'required' => true];
        $result = gorilla_forms_validate_field_value('file.pdf', $field);
        $this->assertTrue($result);
    }

    public function test_validate_file_upload_optional_empty_passes()
    {
        $field = ['type' => 'file_upload', 'label' => 'File', 'required' => false];
        $this->assertTrue(gorilla_forms_validate_field_value('', $field));
    }

    public function test_validate_file_upload_required_empty_array_fails()
    {
        $field = ['type' => 'file_upload', 'label' => 'File', 'required' => true];
        $result = gorilla_forms_validate_field_value([], $field);
        $this->assertIsString($result);
    }

    // ── SIGNATURE SANITIZATION ──────────────────────────────────

    public function test_sanitize_signature_valid_png_preserved()
    {
        $val = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk';
        $this->assertEquals($val, gorilla_forms_sanitize_field_value($val, 'signature'));
    }

    public function test_sanitize_signature_invalid_string_empty()
    {
        $this->assertEquals('', gorilla_forms_sanitize_field_value('not-a-data-url', 'signature'));
    }

    public function test_sanitize_signature_regular_url_empty()
    {
        $this->assertEquals('', gorilla_forms_sanitize_field_value('https://example.com/image.png', 'signature'));
    }

    public function test_sanitize_signature_empty_string()
    {
        $this->assertEquals('', gorilla_forms_sanitize_field_value('', 'signature'));
    }

    public function test_sanitize_signature_javascript_protocol_rejected()
    {
        $this->assertEquals('', gorilla_forms_sanitize_field_value('javascript:alert(1)', 'signature'));
    }

    // ── SIGNATURE VALIDATION ────────────────────────────────────

    public function test_validate_signature_required_empty_fails()
    {
        $field = ['type' => 'signature', 'label' => 'Signature', 'required' => true];
        $result = gorilla_forms_validate_field_value('', $field);
        $this->assertIsString($result);
    }

    public function test_validate_signature_required_with_value_passes()
    {
        $field = ['type' => 'signature', 'label' => 'Signature', 'required' => true];
        $result = gorilla_forms_validate_field_value('data:image/png;base64,abc', $field);
        $this->assertTrue($result);
    }
}
