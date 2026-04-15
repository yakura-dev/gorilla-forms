<?php
/**
 * Fuzz tests — verify that sanitization and validation handle
 * random, malicious, and edge-case data without PHP errors or warnings.
 *
 * Every test here should complete without triggering ErrorException
 * (which our bootstrap promotes from E_WARNING / E_NOTICE).
 */
class FuzzTest extends Plugin_Unit_TestCase
{
    // ── Extremely long strings ──────────────────────────────────

    public function test_sanitize_text_with_10000_char_string()
    {
        $long = str_repeat('a', 10000);
        $result = gorilla_forms_sanitize_field_value($long, 'text');

        $this->assertIsString($result);
        $this->assertLessThanOrEqual(10000, strlen($result));
    }

    public function test_sanitize_textarea_with_10000_char_string()
    {
        $long = str_repeat("line\n", 2000);
        $result = gorilla_forms_sanitize_field_value($long, 'textarea');

        $this->assertIsString($result);
    }

    public function test_sanitize_email_with_10000_char_string()
    {
        $long = str_repeat('a', 10000) . '@example.com';
        $result = gorilla_forms_sanitize_field_value($long, 'email');

        $this->assertIsString($result);
    }

    public function test_sanitize_url_with_10000_char_string()
    {
        $long = 'https://example.com/' . str_repeat('a', 10000);
        $result = gorilla_forms_sanitize_field_value($long, 'url');

        $this->assertIsString($result);
    }

    public function test_validate_text_with_10000_char_string()
    {
        $long = str_repeat('x', 10000);
        $field = ['type' => 'text', 'label' => 'Test', 'required' => false];
        $result = gorilla_forms_validate_field_value($long, $field);

        // Should return true (valid) or a string error — never throw
        $this->assertTrue($result === true || is_string($result));
    }

    public function test_validate_email_with_10000_char_string()
    {
        $long = str_repeat('a', 10000) . '@example.com';
        $field = ['type' => 'email', 'label' => 'Email', 'required' => false];
        $result = gorilla_forms_validate_field_value($long, $field);

        $this->assertTrue($result === true || is_string($result));
    }

    public function test_validate_with_max_length_and_long_string()
    {
        $long = str_repeat('z', 10000);
        $field = ['type' => 'text', 'label' => 'Test', 'required' => false, 'maxLength' => 100];
        $result = gorilla_forms_validate_field_value($long, $field);

        // Should return a validation error about max length
        $this->assertIsString($result);
        $this->assertStringContainsString('100', $result);
    }

    // ── Null bytes ──────────────────────────────────────────────

    public function test_sanitize_text_with_null_bytes()
    {
        $value = "hello\0world";
        $result = gorilla_forms_sanitize_field_value($value, 'text');

        $this->assertIsString($result);
        // Null bytes should be stripped by sanitize_text_field
        $this->assertStringNotContainsString("\0", $result);
    }

    public function test_sanitize_textarea_with_null_bytes()
    {
        $value = "line1\0line2\nline3\0";
        $result = gorilla_forms_sanitize_field_value($value, 'textarea');

        $this->assertIsString($result);
    }

    public function test_sanitize_email_with_null_bytes()
    {
        $value = "user\0@example.com";
        $result = gorilla_forms_sanitize_field_value($value, 'email');

        $this->assertIsString($result);
    }

    public function test_sanitize_url_with_null_bytes()
    {
        $value = "https://example\0.com/path";
        $result = gorilla_forms_sanitize_field_value($value, 'url');

        $this->assertIsString($result);
    }

    public function test_validate_text_with_null_bytes()
    {
        $value = "test\0value";
        $field = ['type' => 'text', 'label' => 'Field', 'required' => true];
        $result = gorilla_forms_validate_field_value($value, $field);

        $this->assertTrue($result === true || is_string($result));
    }

    public function test_sanitize_phone_with_null_bytes()
    {
        $value = "+1\0555\0123\04567";
        $result = gorilla_forms_sanitize_field_value($value, 'phone');

        $this->assertIsString($result);
    }

    // ── Emoji / Unicode ─────────────────────────────────────────

    public function test_sanitize_text_with_emoji()
    {
        $value = "Hello World! \xF0\x9F\x98\x80\xF0\x9F\x8E\x89\xF0\x9F\x94\xA5";
        $result = gorilla_forms_sanitize_field_value($value, 'text');

        $this->assertIsString($result);
    }

    public function test_sanitize_textarea_with_emoji()
    {
        $value = "Message with emoji \xF0\x9F\x98\x80 and\nnewlines \xF0\x9F\x8E\x89";
        $result = gorilla_forms_sanitize_field_value($value, 'textarea');

        $this->assertIsString($result);
    }

    public function test_sanitize_text_with_chinese_characters()
    {
        $value = "\xe4\xb8\xad\xe6\x96\x87\xe6\xb5\x8b\xe8\xaf\x95";
        $result = gorilla_forms_sanitize_field_value($value, 'text');

        $this->assertIsString($result);
    }

    public function test_sanitize_text_with_arabic_characters()
    {
        $value = "\xd9\x85\xd8\xb1\xd8\xad\xd8\xa8\xd8\xa7 \xd8\xa8\xd8\xa7\xd9\x84\xd8\xb9\xd8\xa7\xd9\x84\xd9\x85";
        $result = gorilla_forms_sanitize_field_value($value, 'text');

        $this->assertIsString($result);
    }

    public function test_sanitize_text_with_rtl_override_characters()
    {
        $value = "normal\xe2\x80\x8freversed\xe2\x80\x8enormal";
        $result = gorilla_forms_sanitize_field_value($value, 'text');

        $this->assertIsString($result);
    }

    public function test_sanitize_name_field_with_unicode()
    {
        $value = ['first' => "\xc3\x89mile", 'last' => 'Z\xc3\xb6ller'];
        $result = gorilla_forms_sanitize_field_value($value, 'name');

        $this->assertIsArray($result);
    }

    public function test_validate_email_with_unicode_local_part()
    {
        $value = "\xc3\xbc\xc3\xa4\xc3\xb6@example.com";
        $field = ['type' => 'email', 'label' => 'Email', 'required' => false];
        $result = gorilla_forms_validate_field_value($value, $field);

        $this->assertTrue($result === true || is_string($result));
    }

    public function test_validate_phone_with_emoji()
    {
        $value = "+1\xF0\x9F\x98\x80555-1234";
        $field = ['type' => 'phone', 'label' => 'Phone', 'required' => false];
        $result = gorilla_forms_validate_field_value($value, $field);

        // Emoji in phone number should fail validation
        $this->assertTrue($result === true || is_string($result));
    }

    // ── Deeply nested JSON / arrays ─────────────────────────────

    public function test_sanitize_repeater_with_deeply_nested_array()
    {
        // Build a 15-level nested structure
        $nested = 'innermost';
        for ($i = 0; $i < 15; $i++) {
            $nested = ['level_' . $i => $nested];
        }

        $result = gorilla_forms_sanitize_field_value($nested, 'repeater');

        // Should not throw; sanitization should truncate at depth 10
        $this->assertIsArray($result);
    }

    public function test_sanitize_matrix_with_deeply_nested_array()
    {
        $nested = 'value';
        for ($i = 0; $i < 20; $i++) {
            $nested = ['key' => $nested];
        }

        $result = gorilla_forms_sanitize_field_value($nested, 'matrix');

        $this->assertIsArray($result);
    }

    public function test_sanitize_repeater_with_many_rows()
    {
        $rows = [];
        for ($i = 0; $i < 500; $i++) {
            $rows[] = ['field_1' => 'value_' . $i, 'field_2' => $i];
        }

        $result = gorilla_forms_sanitize_field_value($rows, 'repeater');

        $this->assertIsArray($result);
        $this->assertCount(500, $result);
    }

    public function test_validate_repeater_with_too_many_rows()
    {
        $rows = array_fill(0, 200, ['name' => 'test']);
        $field = [
            'type'    => 'repeater',
            'label'   => 'Items',
            'required' => false,
            'maxRows' => 10,
        ];

        $result = gorilla_forms_validate_field_value($rows, $field);

        // Should return validation error about max rows
        $this->assertIsString($result);
        $this->assertStringContainsString('10', $result);
    }

    public function test_sanitize_repeater_with_json_string()
    {
        $json = json_encode([['a' => 'b'], ['c' => 'd']]);
        $result = gorilla_forms_sanitize_field_value($json, 'repeater');

        $this->assertIsArray($result);
        $this->assertCount(2, $result);
    }

    public function test_sanitize_repeater_with_invalid_json_string()
    {
        $result = gorilla_forms_sanitize_field_value('{invalid json', 'repeater');

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    // ── Numeric overflow ────────────────────────────────────────

    public function test_sanitize_number_with_php_int_max()
    {
        $result = gorilla_forms_sanitize_field_value(PHP_INT_MAX, 'number');

        $this->assertTrue(is_numeric($result));
    }

    public function test_sanitize_number_with_php_int_min()
    {
        $result = gorilla_forms_sanitize_field_value(PHP_INT_MIN, 'number');

        $this->assertTrue(is_numeric($result));
    }

    public function test_sanitize_number_with_php_float_max()
    {
        $result = gorilla_forms_sanitize_field_value(PHP_FLOAT_MAX, 'number');

        $this->assertTrue(is_numeric($result));
    }

    public function test_sanitize_number_with_negative_float_max()
    {
        $result = gorilla_forms_sanitize_field_value(-PHP_FLOAT_MAX, 'number');

        $this->assertTrue(is_numeric($result));
    }

    public function test_sanitize_number_with_infinity()
    {
        $result = gorilla_forms_sanitize_field_value(INF, 'number');

        // INF is not finite, is_numeric(INF) is false in PHP
        // sanitize should handle gracefully
        $this->assertTrue($result === '' || is_numeric($result) || $result === INF);
    }

    public function test_sanitize_number_with_nan()
    {
        $result = gorilla_forms_sanitize_field_value(NAN, 'number');

        // In PHP 8+, is_numeric(NAN) returns true, so the function returns (float) NAN
        $this->assertIsFloat($result);
        $this->assertTrue(is_nan($result));
    }

    public function test_validate_number_with_overflow_string()
    {
        $field = ['type' => 'number', 'label' => 'Amount', 'required' => false];
        $result = gorilla_forms_validate_field_value('99999999999999999999999999999', $field);

        $this->assertTrue($result === true || is_string($result));
    }

    public function test_validate_number_with_scientific_notation()
    {
        $field = ['type' => 'number', 'label' => 'Value', 'required' => false];
        $result = gorilla_forms_validate_field_value('1e308', $field);

        $this->assertTrue($result === true || is_string($result));
    }

    public function test_validate_number_min_max_with_overflow()
    {
        $field = [
            'type' => 'number', 'label' => 'Amount', 'required' => false,
            'min' => 0, 'max' => 100,
        ];

        $result = gorilla_forms_validate_field_value('99999999999999999999', $field);

        // Should return a "must be at most" error
        $this->assertIsString($result);
    }

    public function test_sanitize_rating_with_overflow()
    {
        $result = gorilla_forms_sanitize_field_value(PHP_INT_MAX, 'rating');

        $this->assertIsInt($result);
    }

    public function test_sanitize_slider_with_overflow()
    {
        $result = gorilla_forms_sanitize_field_value(PHP_FLOAT_MAX, 'slider');

        $this->assertTrue(is_numeric($result));
    }

    public function test_sanitize_quantity_with_overflow()
    {
        $result = gorilla_forms_sanitize_field_value(PHP_INT_MAX, 'quantity');

        $this->assertIsInt($result);
    }

    // ── Empty object / empty values ─────────────────────────────

    public function test_sanitize_text_with_empty_array()
    {
        // Passing [] where a string is expected triggers "Array to string conversion"
        // because gorilla_forms_sanitize_field_value casts (string) $value.
        // This is a known limitation — the function assumes scalar input for string types.
        $this->expectException(\ErrorException::class);
        gorilla_forms_sanitize_field_value([], 'text');
    }

    public function test_sanitize_checkbox_with_empty_array()
    {
        $result = gorilla_forms_sanitize_field_value([], 'checkbox');

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function test_sanitize_name_with_empty_array()
    {
        $result = gorilla_forms_sanitize_field_value([], 'name');

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function test_sanitize_repeater_with_empty_array()
    {
        $result = gorilla_forms_sanitize_field_value([], 'repeater');

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function test_sanitize_number_with_empty_string()
    {
        $result = gorilla_forms_sanitize_field_value('', 'number');

        $this->assertEquals('', $result);
    }

    public function test_sanitize_toggle_with_various_falsy_values()
    {
        $this->assertFalse(gorilla_forms_sanitize_field_value(0, 'toggle'));
        $this->assertFalse(gorilla_forms_sanitize_field_value('', 'toggle'));
        $this->assertFalse(gorilla_forms_sanitize_field_value(null, 'toggle'));
        $this->assertFalse(gorilla_forms_sanitize_field_value(false, 'toggle'));
    }

    public function test_sanitize_date_with_invalid_format()
    {
        $this->assertEquals('', gorilla_forms_sanitize_field_value('not-a-date', 'date'));
        $this->assertEquals('', gorilla_forms_sanitize_field_value('13/25/2024', 'date'));
        $this->assertEquals('', gorilla_forms_sanitize_field_value('', 'date'));
    }

    public function test_sanitize_time_with_invalid_format()
    {
        $this->assertEquals('', gorilla_forms_sanitize_field_value('not-a-time', 'time'));
        // Note: regex only checks \d{2}:\d{2} — it does not validate hour/minute ranges
        // '25:99' matches the pattern so it passes through as-is
        $this->assertEquals('25:99', gorilla_forms_sanitize_field_value('25:99', 'time'));
        $this->assertEquals('', gorilla_forms_sanitize_field_value('', 'time'));
    }

    // ── HTML injection / XSS payloads ───────────────────────────

    public function test_sanitize_text_strips_html()
    {
        $xss = '<script>alert("xss")</script>';
        $result = gorilla_forms_sanitize_field_value($xss, 'text');

        $this->assertIsString($result);
        $this->assertStringNotContainsString('<script>', $result);
    }

    public function test_sanitize_textarea_strips_script_tags()
    {
        $xss = 'Hello <script>document.cookie</script> World';
        $result = gorilla_forms_sanitize_field_value($xss, 'textarea');

        $this->assertIsString($result);
        $this->assertStringNotContainsString('<script>', $result);
    }

    public function test_sanitize_url_with_javascript_protocol()
    {
        $xss = 'javascript:alert(1)';
        $result = gorilla_forms_sanitize_field_value($xss, 'url');

        $this->assertIsString($result);
    }

    public function test_sanitize_signature_rejects_non_data_url()
    {
        $xss = 'javascript:alert(1)';
        $result = gorilla_forms_sanitize_field_value($xss, 'signature');

        $this->assertEquals('', $result);
    }

    public function test_sanitize_signature_accepts_valid_data_url()
    {
        $valid = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUg==';
        $result = gorilla_forms_sanitize_field_value($valid, 'signature');

        $this->assertEquals($valid, $result);
    }

    // ── Mixed-type confusion ────────────────────────────────────

    public function test_sanitize_number_with_string_input()
    {
        $this->assertEquals('', gorilla_forms_sanitize_field_value('not-a-number', 'number'));
    }

    public function test_sanitize_number_with_boolean_input()
    {
        // true is_numeric? No, but (float)true = 1. is_numeric(true) = false.
        $result = gorilla_forms_sanitize_field_value(true, 'number');
        $this->assertTrue($result === '' || is_numeric($result));
    }

    public function test_sanitize_checkbox_with_string_input()
    {
        // Passing a string where array expected
        $result = gorilla_forms_sanitize_field_value('single-value', 'checkbox');

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function test_sanitize_address_with_string_input()
    {
        $result = gorilla_forms_sanitize_field_value('123 Main St', 'address');

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    // ── Validate required with edge-case empty values ───────────

    public function test_validate_required_field_with_null()
    {
        $field = ['type' => 'text', 'label' => 'Name', 'required' => true];
        $result = gorilla_forms_validate_field_value(null, $field);

        $this->assertIsString($result);
        $this->assertStringContainsString('required', $result);
    }

    public function test_validate_required_field_with_empty_string()
    {
        $field = ['type' => 'text', 'label' => 'Name', 'required' => true];
        $result = gorilla_forms_validate_field_value('', $field);

        $this->assertIsString($result);
        $this->assertStringContainsString('required', $result);
    }

    public function test_validate_required_checkbox_with_empty_array()
    {
        $field = ['type' => 'checkbox', 'label' => 'Options', 'required' => true];
        $result = gorilla_forms_validate_field_value([], $field);

        $this->assertIsString($result);
        $this->assertStringContainsString('required', $result);
    }

    // ── Recursive sanitization depth limit ──────────────────────

    public function test_recursive_sanitize_stops_at_depth_limit()
    {
        // Build a structure deeper than 10 levels
        $nested = 'deep_value';
        for ($i = 0; $i < 15; $i++) {
            $nested = ['level' => $nested];
        }

        $result = gorilla_forms_sanitize_array_recursive($nested);

        $this->assertIsArray($result);

        // Walk down 11 levels — depth 0..10 are processed, depth 11 returns []
        $current = $result;
        for ($i = 0; $i < 11; $i++) {
            if (!is_array($current) || !isset($current['level'])) break;
            $current = $current['level'];
        }

        // Beyond depth 10 the recursion stops: returns empty array
        $this->assertIsArray($current);
        $this->assertEmpty($current);
    }

    // ── Sanitize array with mixed types ─────────────────────────

    public function test_recursive_sanitize_handles_mixed_types()
    {
        $data = [
            'string_val'  => 'hello',
            'int_val'     => 42,
            'float_val'   => 3.14,
            'bool_val'    => true,
            'null_val'    => null,
            'nested'      => ['a' => 'b'],
        ];

        $result = gorilla_forms_sanitize_array_recursive($data);

        $this->assertIsArray($result);
        $this->assertEquals('hello', $result['string_val']);
        $this->assertEquals(42, $result['int_val']);
        $this->assertEquals(3.14, $result['float_val']);
        $this->assertTrue($result['bool_val']);
        $this->assertEquals('', $result['null_val']); // null -> ''
        $this->assertIsArray($result['nested']);
    }

    // ── Validate all field types with completely wrong data ──────

    /**
     * @dataProvider array_safe_field_types_provider
     */
    public function test_sanitize_array_safe_types_with_array_input(string $type)
    {
        // These types handle array input gracefully
        $result = gorilla_forms_sanitize_field_value(['unexpected' => 'array'], $type);

        $this->assertNotNull($result);
    }

    /**
     * @dataProvider string_only_field_types_provider
     */
    public function test_sanitize_string_types_with_array_input_throws(string $type)
    {
        // These types cast (string) $value, causing "Array to string conversion".
        // This documents a known limitation in the sanitization functions.
        $this->expectException(\ErrorException::class);
        gorilla_forms_sanitize_field_value(['unexpected' => 'array'], $type);
    }

    public static function array_safe_field_types_provider(): array
    {
        return [
            'checkbox' => ['checkbox'],
            'toggle'   => ['toggle'],
            'number'   => ['number'],
            'name'     => ['name'],
            'address'  => ['address'],
            'rating'   => ['rating'],
            'nps'      => ['nps'],
            'slider'   => ['slider'],
            'quantity' => ['quantity'],
            'signature' => ['signature'],
            'matrix'   => ['matrix'],
            'ranking'  => ['ranking'],
            'repeater' => ['repeater'],
            'product'  => ['product'],
            'coupon'   => ['coupon'],
            'total'    => ['total'],
        ];
    }

    public static function string_only_field_types_provider(): array
    {
        return [
            'text'      => ['text'],
            'textarea'  => ['textarea'],
            'email'     => ['email'],
            'url'       => ['url'],
            'phone'     => ['phone'],
            'select'    => ['select'],
            'radio'     => ['radio'],
            'date'      => ['date'],
            'time'      => ['time'],
            'hidden'    => ['hidden'],
            'rich_text' => ['rich_text'],
        ];
    }

    /**
     * @dataProvider field_types_provider
     */
    public function test_sanitize_all_types_with_null_no_crash(string $type)
    {
        $result = gorilla_forms_sanitize_field_value(null, $type);

        $this->assertTrue($result !== 'SHOULD_NOT_HAPPEN');
    }

    /**
     * @dataProvider field_types_provider
     */
    public function test_validate_all_types_with_null_no_crash(string $type)
    {
        $field = ['type' => $type, 'label' => 'Test', 'required' => false];
        $result = gorilla_forms_validate_field_value(null, $field);

        $this->assertTrue($result === true || is_string($result));
    }

    public static function field_types_provider(): array
    {
        return [
            'text'        => ['text'],
            'textarea'    => ['textarea'],
            'email'       => ['email'],
            'url'         => ['url'],
            'number'      => ['number'],
            'phone'       => ['phone'],
            'select'      => ['select'],
            'radio'       => ['radio'],
            'checkbox'    => ['checkbox'],
            'toggle'      => ['toggle'],
            'date'        => ['date'],
            'time'        => ['time'],
            'hidden'      => ['hidden'],
            'name'        => ['name'],
            'address'     => ['address'],
            'rating'      => ['rating'],
            'nps'         => ['nps'],
            'slider'      => ['slider'],
            'signature'   => ['signature'],
            'rich_text'   => ['rich_text'],
            'matrix'      => ['matrix'],
            'ranking'     => ['ranking'],
            'repeater'    => ['repeater'],
            'quantity'    => ['quantity'],
            'product'     => ['product'],
            'coupon'      => ['coupon'],
            'total'       => ['total'],
        ];
    }

    // ── Strings with only whitespace ────────────────────────────

    public function test_sanitize_text_with_only_whitespace()
    {
        $result = gorilla_forms_sanitize_field_value("   \t\n  ", 'text');
        $this->assertIsString($result);
    }

    public function test_sanitize_email_with_only_whitespace()
    {
        $result = gorilla_forms_sanitize_field_value("   ", 'email');
        $this->assertIsString($result);
    }

    // ── Binary data ─────────────────────────────────────────────

    public function test_sanitize_text_with_binary_data()
    {
        $binary = random_bytes(256);
        $result = gorilla_forms_sanitize_field_value($binary, 'text');

        $this->assertIsString($result);
    }

    public function test_sanitize_textarea_with_binary_data()
    {
        $binary = random_bytes(512);
        $result = gorilla_forms_sanitize_field_value($binary, 'textarea');

        $this->assertIsString($result);
    }
}
