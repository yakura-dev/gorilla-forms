<?php
/**
 * Tests for includes/validation.php
 *
 * Covers gorilla_forms_validate_field_value(), gorilla_forms_sanitize_field_value(),
 * and gorilla_forms_sanitize_array_recursive().
 */
class ValidationTest extends Plugin_Unit_TestCase
{
    // ─── REQUIRED FIELD CHECKS ─────────────────────────────────────

    public function test_required_field_rejects_empty_string()
    {
        $field = ['type' => 'text', 'label' => 'Name', 'required' => true];
        $result = gorilla_forms_validate_field_value('', $field);
        $this->assertIsString($result);
        $this->assertStringContainsString('Name', $result);
        $this->assertStringContainsString('required', $result);
    }

    public function test_required_field_rejects_null()
    {
        $field = ['type' => 'text', 'label' => 'Name', 'required' => true];
        $this->assertIsString(gorilla_forms_validate_field_value(null, $field));
    }

    public function test_required_field_rejects_empty_array()
    {
        $field = ['type' => 'checkbox', 'label' => 'Options', 'required' => true];
        $this->assertIsString(gorilla_forms_validate_field_value([], $field));
    }

    public function test_required_field_accepts_zero()
    {
        $field = ['type' => 'number', 'label' => 'Qty', 'required' => true];
        // 0 is a valid value, not empty — but it comes as string "0" or int 0
        // The string "0" is not === '' and not === null, so it should pass required check
        $this->assertTrue(gorilla_forms_validate_field_value('0', $field));
    }

    public function test_optional_field_accepts_empty_string()
    {
        $field = ['type' => 'text', 'label' => 'Name', 'required' => false];
        $this->assertTrue(gorilla_forms_validate_field_value('', $field));
    }

    public function test_optional_field_accepts_null()
    {
        $field = ['type' => 'email', 'label' => 'Email'];
        $this->assertTrue(gorilla_forms_validate_field_value(null, $field));
    }

    // ─── EMAIL VALIDATION ──────────────────────────────────────────

    public function test_email_accepts_valid()
    {
        $field = ['type' => 'email', 'label' => 'Email'];
        $this->assertTrue(gorilla_forms_validate_field_value('user@example.com', $field));
    }

    public function test_email_rejects_invalid()
    {
        $field = ['type' => 'email', 'label' => 'Email'];
        $this->assertIsString(gorilla_forms_validate_field_value('notanemail', $field));
    }

    public function test_email_rejects_missing_domain()
    {
        $field = ['type' => 'email', 'label' => 'Email'];
        $this->assertIsString(gorilla_forms_validate_field_value('user@', $field));
    }

    // ─── URL VALIDATION ────────────────────────────────────────────

    public function test_url_accepts_valid_https()
    {
        $field = ['type' => 'url', 'label' => 'Website'];
        $this->assertTrue(gorilla_forms_validate_field_value('https://example.com', $field));
    }

    public function test_url_rejects_invalid()
    {
        $field = ['type' => 'url', 'label' => 'Website'];
        $this->assertIsString(gorilla_forms_validate_field_value('not a url', $field));
    }

    // ─── NUMBER VALIDATION ─────────────────────────────────────────

    public function test_number_accepts_integer()
    {
        $field = ['type' => 'number', 'label' => 'Age'];
        $this->assertTrue(gorilla_forms_validate_field_value('25', $field));
    }

    public function test_number_accepts_float()
    {
        $field = ['type' => 'number', 'label' => 'Price'];
        $this->assertTrue(gorilla_forms_validate_field_value('19.99', $field));
    }

    public function test_number_accepts_negative()
    {
        $field = ['type' => 'number', 'label' => 'Temp'];
        $this->assertTrue(gorilla_forms_validate_field_value('-5', $field));
    }

    public function test_number_rejects_non_numeric()
    {
        $field = ['type' => 'number', 'label' => 'Count'];
        $this->assertIsString(gorilla_forms_validate_field_value('abc', $field));
    }

    public function test_number_enforces_min()
    {
        $field = ['type' => 'number', 'label' => 'Score', 'min' => 0];
        $this->assertIsString(gorilla_forms_validate_field_value('-1', $field));
        $this->assertTrue(gorilla_forms_validate_field_value('0', $field));
    }

    public function test_number_enforces_max()
    {
        $field = ['type' => 'number', 'label' => 'Score', 'max' => 100];
        $this->assertIsString(gorilla_forms_validate_field_value('101', $field));
        $this->assertTrue(gorilla_forms_validate_field_value('100', $field));
    }

    public function test_number_min_and_max_together()
    {
        $field = ['type' => 'number', 'label' => 'Val', 'min' => 1, 'max' => 10];
        $this->assertIsString(gorilla_forms_validate_field_value('0', $field));
        $this->assertTrue(gorilla_forms_validate_field_value('5', $field));
        $this->assertIsString(gorilla_forms_validate_field_value('11', $field));
    }

    // ─── PHONE VALIDATION ──────────────────────────────────────────

    public function test_phone_accepts_valid()
    {
        $field = ['type' => 'phone', 'label' => 'Phone'];
        $this->assertTrue(gorilla_forms_validate_field_value('+1 (555) 123-4567', $field));
    }

    public function test_phone_rejects_too_short()
    {
        $field = ['type' => 'phone', 'label' => 'Phone'];
        $this->assertIsString(gorilla_forms_validate_field_value('12345', $field));
    }

    public function test_phone_rejects_letters()
    {
        $field = ['type' => 'phone', 'label' => 'Phone'];
        $this->assertIsString(gorilla_forms_validate_field_value('555-CALL-ME', $field));
    }

    // ─── RATING VALIDATION ─────────────────────────────────────────

    public function test_rating_accepts_valid()
    {
        $field = ['type' => 'rating', 'label' => 'Rating', 'count' => 5];
        $this->assertTrue(gorilla_forms_validate_field_value(3, $field));
        $this->assertTrue(gorilla_forms_validate_field_value(0, $field));
        $this->assertTrue(gorilla_forms_validate_field_value(5, $field));
    }

    public function test_rating_rejects_out_of_range()
    {
        $field = ['type' => 'rating', 'label' => 'Rating', 'count' => 5];
        $this->assertIsString(gorilla_forms_validate_field_value(6, $field));
        $this->assertIsString(gorilla_forms_validate_field_value(-1, $field));
    }

    public function test_rating_rejects_non_numeric()
    {
        $field = ['type' => 'rating', 'label' => 'Rating'];
        $this->assertIsString(gorilla_forms_validate_field_value('abc', $field));
    }

    // ─── NPS VALIDATION ────────────────────────────────────────────

    public function test_nps_accepts_valid_range()
    {
        $field = ['type' => 'nps', 'label' => 'NPS'];
        $this->assertTrue(gorilla_forms_validate_field_value(0, $field));
        $this->assertTrue(gorilla_forms_validate_field_value(10, $field));
        $this->assertTrue(gorilla_forms_validate_field_value(5, $field));
    }

    public function test_nps_rejects_out_of_range()
    {
        $field = ['type' => 'nps', 'label' => 'NPS'];
        $this->assertIsString(gorilla_forms_validate_field_value(11, $field));
        $this->assertIsString(gorilla_forms_validate_field_value(-1, $field));
    }

    // ─── SLIDER VALIDATION ─────────────────────────────────────────

    public function test_slider_accepts_in_range()
    {
        $field = ['type' => 'slider', 'label' => 'Slider', 'min' => 0, 'max' => 100];
        $this->assertTrue(gorilla_forms_validate_field_value(50, $field));
    }

    public function test_slider_rejects_out_of_range()
    {
        $field = ['type' => 'slider', 'label' => 'Slider', 'min' => 0, 'max' => 100];
        $this->assertIsString(gorilla_forms_validate_field_value(101, $field));
    }

    public function test_slider_uses_defaults_when_no_min_max()
    {
        $field = ['type' => 'slider', 'label' => 'Slider'];
        $this->assertTrue(gorilla_forms_validate_field_value(50, $field)); // default 0-100
        $this->assertIsString(gorilla_forms_validate_field_value(101, $field));
    }

    // ─── QUANTITY VALIDATION ───────────────────────────────────────

    public function test_quantity_accepts_valid()
    {
        $field = ['type' => 'quantity', 'label' => 'Qty', 'min' => 1, 'max' => 10];
        $this->assertTrue(gorilla_forms_validate_field_value(5, $field));
    }

    public function test_quantity_rejects_out_of_range()
    {
        $field = ['type' => 'quantity', 'label' => 'Qty', 'min' => 1, 'max' => 10];
        $this->assertIsString(gorilla_forms_validate_field_value(0, $field));
        $this->assertIsString(gorilla_forms_validate_field_value(11, $field));
    }

    // ─── REPEATER VALIDATION ───────────────────────────────────────

    public function test_repeater_enforces_min_rows()
    {
        $field = ['type' => 'repeater', 'label' => 'Items', 'minRows' => 2];
        $this->assertIsString(gorilla_forms_validate_field_value([['a']], $field));
        $this->assertTrue(gorilla_forms_validate_field_value([['a'], ['b']], $field));
    }

    public function test_repeater_enforces_max_rows()
    {
        $field = ['type' => 'repeater', 'label' => 'Items', 'maxRows' => 2];
        $this->assertIsString(gorilla_forms_validate_field_value([['a'], ['b'], ['c']], $field));
    }

    // ─── MAX LENGTH ────────────────────────────────────────────────

    public function test_max_length_enforced()
    {
        $field = ['type' => 'text', 'label' => 'Short', 'maxLength' => 5];
        $this->assertTrue(gorilla_forms_validate_field_value('hello', $field));
        $this->assertIsString(gorilla_forms_validate_field_value('toolong', $field));
    }

    public function test_max_length_handles_unicode()
    {
        $field = ['type' => 'text', 'label' => 'Name', 'maxLength' => 3];
        $this->assertTrue(gorilla_forms_validate_field_value('日本語', $field)); // 3 chars
        $this->assertIsString(gorilla_forms_validate_field_value('日本語字', $field)); // 4 chars
    }

    // ─── SANITIZE TEXT FIELDS ──────────────────────────────────────

    public function test_sanitize_text_strips_html()
    {
        $result = gorilla_forms_sanitize_field_value('<script>alert(1)</script>Hello', 'text');
        $this->assertEquals('alert(1)Hello', $result);
    }

    public function test_sanitize_text_trims()
    {
        $result = gorilla_forms_sanitize_field_value('  hello  ', 'text');
        $this->assertEquals('hello', $result);
    }

    public function test_sanitize_email()
    {
        $result = gorilla_forms_sanitize_field_value('USER@Example.COM', 'email');
        $this->assertStringContainsString('@', $result);
    }

    public function test_sanitize_url()
    {
        $result = gorilla_forms_sanitize_field_value('https://example.com/path?q=1', 'url');
        $this->assertStringStartsWith('http', $result);
    }

    public function test_sanitize_number_valid()
    {
        $this->assertSame(42.0, gorilla_forms_sanitize_field_value('42', 'number'));
        $this->assertSame(3.14, gorilla_forms_sanitize_field_value('3.14', 'number'));
    }

    public function test_sanitize_number_invalid_returns_empty()
    {
        $this->assertSame('', gorilla_forms_sanitize_field_value('abc', 'number'));
    }

    public function test_sanitize_toggle()
    {
        $this->assertTrue(gorilla_forms_sanitize_field_value(1, 'toggle'));
        $this->assertTrue(gorilla_forms_sanitize_field_value('true', 'toggle'));
        $this->assertFalse(gorilla_forms_sanitize_field_value(0, 'toggle'));
        $this->assertFalse(gorilla_forms_sanitize_field_value('', 'toggle'));
    }

    public function test_sanitize_checkbox_array()
    {
        $result = gorilla_forms_sanitize_field_value(['<b>A</b>', 'B'], 'checkbox');
        $this->assertIsArray($result);
        $this->assertEquals(['A', 'B'], $result);
    }

    public function test_sanitize_checkbox_non_array_returns_empty_array()
    {
        $this->assertEquals([], gorilla_forms_sanitize_field_value('not_array', 'checkbox'));
    }

    public function test_sanitize_date_valid()
    {
        $this->assertEquals('2024-01-15', gorilla_forms_sanitize_field_value('2024-01-15', 'date'));
    }

    public function test_sanitize_date_invalid()
    {
        $this->assertEquals('', gorilla_forms_sanitize_field_value('Jan 15', 'date'));
        $this->assertEquals('', gorilla_forms_sanitize_field_value('2024/01/15', 'date'));
    }

    public function test_sanitize_time_valid()
    {
        $this->assertEquals('14:30', gorilla_forms_sanitize_field_value('14:30', 'time'));
        $this->assertEquals('14:30:00', gorilla_forms_sanitize_field_value('14:30:00', 'time'));
    }

    public function test_sanitize_time_invalid()
    {
        $this->assertEquals('', gorilla_forms_sanitize_field_value('2:30 PM', 'time'));
    }

    public function test_sanitize_name_array()
    {
        $result = gorilla_forms_sanitize_field_value(['first' => '<b>John</b>', 'last' => 'Doe'], 'name');
        $this->assertEquals(['first' => 'John', 'last' => 'Doe'], $result);
    }

    public function test_sanitize_name_non_array()
    {
        $this->assertEquals([], gorilla_forms_sanitize_field_value('John Doe', 'name'));
    }

    public function test_sanitize_rating()
    {
        $this->assertSame(4, gorilla_forms_sanitize_field_value('4', 'rating'));
        $this->assertSame(0, gorilla_forms_sanitize_field_value('abc', 'rating'));
    }

    public function test_sanitize_quantity()
    {
        $this->assertSame(3, gorilla_forms_sanitize_field_value('3', 'quantity'));
        $this->assertSame(1, gorilla_forms_sanitize_field_value('abc', 'quantity'));
    }

    public function test_sanitize_signature_valid_png_data_url()
    {
        $val = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $this->assertEquals($val, gorilla_forms_sanitize_field_value($val, 'signature'));
    }

    public function test_sanitize_signature_valid_jpeg_data_url()
    {
        $val = 'data:image/jpeg;base64,/9j/4AAQSkZJRg==';
        $this->assertEquals($val, gorilla_forms_sanitize_field_value($val, 'signature'));
    }

    public function test_sanitize_signature_rejects_non_image()
    {
        $this->assertEquals('', gorilla_forms_sanitize_field_value('not-a-data-url', 'signature'));
    }

    public function test_sanitize_signature_rejects_svg_xss()
    {
        // SVG can contain embedded JavaScript — must be rejected
        $svg = 'data:image/svg+xml;base64,PHN2ZyBvbmxvYWQ9ImFsZXJ0KDEpIj48L3N2Zz4=';
        $this->assertEquals('', gorilla_forms_sanitize_field_value($svg, 'signature'));
    }

    public function test_sanitize_signature_rejects_missing_base64_marker()
    {
        $val = 'data:image/png;iVBORw0KGgo=';
        $this->assertEquals('', gorilla_forms_sanitize_field_value($val, 'signature'));
    }

    public function test_sanitize_signature_rejects_script_in_data_url()
    {
        $val = 'data:image/png;base64,<script>alert(1)</script>';
        $this->assertEquals('', gorilla_forms_sanitize_field_value($val, 'signature'));
    }

    public function test_sanitize_signature_rejects_text_mime_type()
    {
        $val = 'data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==';
        $this->assertEquals('', gorilla_forms_sanitize_field_value($val, 'signature'));
    }

    public function test_sanitize_rich_text_allows_safe_html()
    {
        $result = gorilla_forms_sanitize_field_value('<p>Hello <strong>World</strong></p>', 'rich_text');
        $this->assertStringContainsString('<p>', $result);
        $this->assertStringContainsString('<strong>', $result);
    }

    public function test_sanitize_rich_text_strips_script()
    {
        $result = gorilla_forms_sanitize_field_value('<script>alert(1)</script><p>Safe</p>', 'rich_text');
        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringContainsString('<p>Safe</p>', $result);
    }

    // ─── ARRAY SANITIZATION ───────────────────────────────────────

    public function test_sanitize_matrix_array()
    {
        $input = ['row1' => 'A', 'row2' => '<script>x</script>B'];
        $result = gorilla_forms_sanitize_field_value($input, 'matrix');
        $this->assertEquals('A', $result['row1']);
        $this->assertEquals('xB', $result['row2']); // HTML stripped
    }

    public function test_sanitize_repeater_json_string()
    {
        $json = json_encode([['name' => '<b>Test</b>']]);
        $result = gorilla_forms_sanitize_field_value($json, 'repeater');
        $this->assertIsArray($result);
        $this->assertEquals('Test', $result[0]['name']);
    }

    public function test_sanitize_array_recursive_preserves_types()
    {
        $input = ['str' => 'hello', 'num' => 42, 'bool' => true, 'float' => 3.14];
        $result = gorilla_forms_sanitize_array_recursive($input);
        $this->assertEquals('hello', $result['str']);
        $this->assertSame(42, $result['num']);
        $this->assertTrue($result['bool']);
        $this->assertSame(3.14, $result['float']);
    }

    public function test_sanitize_array_recursive_strips_html_from_strings()
    {
        $input = ['key' => '<img src=x onerror=alert(1)>Hello'];
        $result = gorilla_forms_sanitize_array_recursive($input);
        $this->assertEquals('Hello', $result['key']);
    }

    public function test_sanitize_array_recursive_handles_nested()
    {
        $input = ['level1' => ['level2' => ['value' => 'OK']]];
        $result = gorilla_forms_sanitize_array_recursive($input);
        $this->assertEquals('OK', $result['level1']['level2']['value']);
    }

    public function test_sanitize_array_recursive_enforces_depth_limit()
    {
        // Build a 13-level deep array (limit triggers at depth > 10, i.e. depth 11)
        $input = 'leaf';
        for ($i = 0; $i < 13; $i++) {
            $input = ['nested' => $input];
        }
        $result = gorilla_forms_sanitize_array_recursive($input);
        // Navigate 11 levels deep — depth 0 through 10 are processed, depth 11 returns []
        $deep = $result;
        for ($i = 0; $i < 11; $i++) {
            $this->assertIsArray($deep, "Level $i should be array");
            $deep = $deep['nested'] ?? null;
        }
        // At depth 11, the function returns [] (depth > 10)
        $this->assertEquals([], $deep);
    }

    public function test_sanitize_array_recursive_sanitizes_keys()
    {
        $input = ['<script>key' => 'value'];
        $result = gorilla_forms_sanitize_array_recursive($input);
        $this->assertArrayNotHasKey('<script>key', $result);
        $this->assertArrayHasKey('key', $result); // HTML stripped from key
    }

    public function test_sanitize_array_recursive_preserves_int_keys()
    {
        $input = [0 => 'a', 1 => 'b', 2 => 'c'];
        $result = gorilla_forms_sanitize_array_recursive($input);
        $this->assertSame([0 => 'a', 1 => 'b', 2 => 'c'], $result);
    }

    // ─── UNKNOWN / DEFAULT TYPE ────────────────────────────────────

    public function test_sanitize_unknown_type_sanitizes_string()
    {
        $result = gorilla_forms_sanitize_field_value('<b>test</b>', 'unknown_type');
        $this->assertEquals('test', $result);
    }

    public function test_validate_unknown_type_passes()
    {
        $field = ['type' => 'custom_widget', 'label' => 'Widget'];
        $this->assertTrue(gorilla_forms_validate_field_value('anything', $field));
    }

    // ─── SECURITY-SPECIFIC TESTS ───────────────────────────────────

    public function test_xss_payload_stripped_from_text()
    {
        $xss = '<img src=x onerror=alert(document.cookie)>';
        $result = gorilla_forms_sanitize_field_value($xss, 'text');
        $this->assertStringNotContainsString('<img', $result);
        $this->assertStringNotContainsString('onerror', $result);
    }

    public function test_sql_injection_harmless_in_text()
    {
        $sql = "'; DROP TABLE users; --";
        $result = gorilla_forms_sanitize_field_value($sql, 'text');
        // sanitize_text_field keeps the text but strips tags — SQL is just text
        $this->assertIsString($result);
    }

    public function test_merge_tag_in_value_not_expanded()
    {
        // A user submitting {admin_email} should not get it expanded
        $result = gorilla_forms_sanitize_field_value('{admin_email}', 'text');
        $this->assertStringContainsString('{admin_email}', $result);
    }

    public function test_sanitize_phone_strips_tags()
    {
        $result = gorilla_forms_sanitize_field_value('<script>5551234567</script>', 'phone');
        $this->assertStringNotContainsString('<script>', $result);
    }

    // ─── BOUNDARY VALUE TESTS ─────────────────────────────────────

    public function test_number_min_boundary_exact()
    {
        $field = ['type' => 'number', 'label' => 'Qty', 'min' => 5];
        $this->assertTrue(gorilla_forms_validate_field_value('5', $field));
    }

    public function test_number_max_boundary_exact()
    {
        $field = ['type' => 'number', 'label' => 'Qty', 'max' => 100];
        $this->assertTrue(gorilla_forms_validate_field_value('100', $field));
    }

    public function test_number_below_min_rejected()
    {
        $field = ['type' => 'number', 'label' => 'Qty', 'min' => 5];
        $this->assertIsString(gorilla_forms_validate_field_value('4', $field));
    }

    public function test_number_above_max_rejected()
    {
        $field = ['type' => 'number', 'label' => 'Qty', 'max' => 100];
        $this->assertIsString(gorilla_forms_validate_field_value('101', $field));
    }

    public function test_repeater_below_min_rows_rejected()
    {
        $field = ['type' => 'repeater', 'label' => 'Items', 'required' => true, 'minRows' => 2];
        $this->assertIsString(gorilla_forms_validate_field_value([['name' => 'a']], $field));
    }

    public function test_repeater_above_max_rows_rejected()
    {
        $field = ['type' => 'repeater', 'label' => 'Items', 'maxRows' => 2];
        $rows = [['a' => '1'], ['a' => '2'], ['a' => '3']];
        $this->assertIsString(gorilla_forms_validate_field_value($rows, $field));
    }

    public function test_slider_at_min_boundary()
    {
        $field = ['type' => 'slider', 'label' => 'Val', 'min' => 0, 'max' => 100];
        $this->assertTrue(gorilla_forms_validate_field_value('0', $field));
    }

    public function test_slider_at_max_boundary()
    {
        $field = ['type' => 'slider', 'label' => 'Val', 'min' => 0, 'max' => 100];
        $this->assertTrue(gorilla_forms_validate_field_value('100', $field));
    }

    public function test_nps_at_zero()
    {
        $field = ['type' => 'nps', 'label' => 'Score'];
        $this->assertTrue(gorilla_forms_validate_field_value('0', $field));
    }

    public function test_nps_at_ten()
    {
        $field = ['type' => 'nps', 'label' => 'Score'];
        $this->assertTrue(gorilla_forms_validate_field_value('10', $field));
    }

    public function test_nps_above_ten_rejected()
    {
        $field = ['type' => 'nps', 'label' => 'Score'];
        $this->assertIsString(gorilla_forms_validate_field_value('11', $field));
    }

    public function test_rating_negative_rejected()
    {
        $field = ['type' => 'rating', 'label' => 'Stars', 'count' => 5];
        $this->assertIsString(gorilla_forms_validate_field_value('-1', $field));
    }

    public function test_max_length_exact_boundary()
    {
        $field = ['type' => 'text', 'label' => 'Name', 'maxLength' => 5];
        $this->assertTrue(gorilla_forms_validate_field_value('abcde', $field));
    }

    public function test_max_length_exceeded()
    {
        $field = ['type' => 'text', 'label' => 'Name', 'maxLength' => 5];
        $this->assertIsString(gorilla_forms_validate_field_value('abcdef', $field));
    }
}
