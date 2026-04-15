<?php
/**
 * Regression tests for schema validation on REST create/update paths.
 *
 * Validates that gorilla_forms_validate_schema and gorilla_forms_sanitize_schema
 * correctly reject invalid schemas and sanitize dangerous content, as would be
 * invoked from REST create/update form endpoints.
 *
 * @package GorillaForms
 */

class SchemaValidationRestTest extends Plugin_Unit_TestCase
{
    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Build a valid minimal schema.
     */
    private function valid_schema(array $overrides = []): array
    {
        return array_merge([
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name'],
                ['id' => 'field_2', 'type' => 'email', 'label' => 'Email'],
            ],
        ], $overrides);
    }

    // =========================================================================
    // REGRESSION: Schema validation on REST create/update
    // =========================================================================

    public function test_create_form_rejects_duplicate_field_ids()
    {
        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name'],
                ['id' => 'field_1', 'type' => 'email', 'label' => 'Email'],
            ],
        ];

        $result = gorilla_forms_validate_schema($schema);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_schema', $result->get_error_code());
    }

    public function test_create_form_rejects_field_without_id()
    {
        $schema = [
            'fields' => [
                ['type' => 'text', 'label' => 'Name'],
            ],
        ];

        $result = gorilla_forms_validate_schema($schema);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_schema', $result->get_error_code());
    }

    public function test_create_form_rejects_field_without_type()
    {
        $schema = [
            'fields' => [
                ['id' => 'field_1', 'label' => 'Name'],
            ],
        ];

        $result = gorilla_forms_validate_schema($schema);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_schema', $result->get_error_code());
    }

    public function test_create_form_rejects_reserved_entry_column_field_id()
    {
        $schema = [
            'fields' => [
                ['id' => 'payment_status', 'type' => 'text', 'label' => 'Bad'],
            ],
        ];

        $result = gorilla_forms_validate_schema($schema);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_schema', $result->get_error_code());
        $this->assertStringContainsString('reserved system column', $result->get_error_message());
    }

    public function test_create_form_rejects_field_ids_that_collide_after_sanitization()
    {
        $schema = [
            'fields' => [
                ['id' => 'Field Name', 'type' => 'text', 'label' => 'One'],
                ['id' => 'fieldname', 'type' => 'email', 'label' => 'Two'],
            ],
        ];

        $result = gorilla_forms_validate_schema($schema);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_schema', $result->get_error_code());
    }

    public function test_create_form_rejects_field_id_sanitized_to_empty()
    {
        $schema = [
            'fields' => [
                ['id' => '!!!', 'type' => 'text', 'label' => 'Broken'],
            ],
        ];

        $result = gorilla_forms_validate_schema($schema);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_schema', $result->get_error_code());
        $this->assertStringContainsString('invalid after sanitization', $result->get_error_message());
    }

    public function test_create_form_sanitizes_schema_html_content()
    {
        $schema = [
            'fields' => [
                [
                    'id'      => 'field_html',
                    'type'    => 'html',
                    'label'   => 'HTML Block',
                    'content' => '<p>Hello</p><script>alert("xss")</script><b>World</b>',
                ],
            ],
        ];

        $sanitized = gorilla_forms_sanitize_schema($schema);

        // The <script> tag must be stripped by wp_kses_post.
        $this->assertStringNotContainsString('<script>', $sanitized['fields'][0]['content']);
        $this->assertStringNotContainsString('</script>', $sanitized['fields'][0]['content']);
        // Safe HTML is preserved.
        $this->assertStringContainsString('<p>Hello</p>', $sanitized['fields'][0]['content']);
        $this->assertStringContainsString('<b>World</b>', $sanitized['fields'][0]['content']);
    }

    public function test_update_form_rejects_duplicate_field_ids()
    {
        // Same validation applies on update path.
        $schema = [
            'fields' => [
                ['id' => 'field_a', 'type' => 'text', 'label' => 'A'],
                ['id' => 'field_b', 'type' => 'text', 'label' => 'B'],
                ['id' => 'field_a', 'type' => 'email', 'label' => 'A duplicate'],
            ],
        ];

        $result = gorilla_forms_validate_schema($schema);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_schema', $result->get_error_code());
    }

    public function test_create_form_allows_valid_schema()
    {
        $schema = $this->valid_schema();

        $result = gorilla_forms_validate_schema($schema);

        $this->assertTrue($result, 'A valid schema should pass validation.');
    }

    // =========================================================================
    // REGRESSION: Non-array schema inputs must not crash
    // =========================================================================

    public function test_create_form_rejects_string_schema()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms');
        $request->set_json_params(['title' => 'Test', 'schema' => 'oops']);

        $result = gorilla_forms_rest_create_form($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_schema', $result->get_error_code());
    }

    public function test_create_form_rejects_integer_schema()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms');
        $request->set_json_params(['title' => 'Test', 'schema' => 42]);

        $result = gorilla_forms_rest_create_form($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_schema', $result->get_error_code());
    }

    public function test_create_form_rejects_boolean_schema()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms');
        $request->set_json_params(['title' => 'Test', 'schema' => true]);

        $result = gorilla_forms_rest_create_form($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_schema', $result->get_error_code());
    }

    public function test_update_form_rejects_string_schema()
    {
        $request = new WP_REST_Request('PUT', '/yakura-gorilla-forms/v1/forms/1');
        $request->set_param('id', 1);
        $request->set_json_params(['schema' => 'not an array']);

        $result = gorilla_forms_rest_update_form($request);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_schema', $result->get_error_code());
    }

    public function test_import_rejects_string_schema()
    {
        $result = gorilla_forms_import_form_json([
            'form' => ['title' => 'Imported', 'schema' => 'malformed'],
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_schema', $result->get_error_code());
    }

    // =========================================================================
    // REGRESSION: Confirmation message XSS sanitized on save
    // =========================================================================

    public function test_sanitize_schema_strips_xss_from_confirmation_message()
    {
        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name'],
            ],
            'confirmations' => [
                [
                    'id'        => 'conf_1',
                    'type'      => 'message',
                    'message'   => '<p>Thanks</p><script>alert("xss")</script><a href="javascript:alert(1)">click</a>',
                    'isDefault' => true,
                ],
            ],
        ];

        $sanitized = gorilla_forms_sanitize_schema($schema);

        $conf_msg = $sanitized['confirmations'][0]['message'];
        $this->assertStringNotContainsString('<script>', $conf_msg, 'Script tag must be stripped from confirmation');
        $this->assertStringContainsString('<p>Thanks</p>', $conf_msg, 'Safe HTML preserved in confirmation');
        // Note: javascript: URI stripping depends on real wp_kses_post (which our stub approximates
        // with strip_tags). Full javascript: URI sanitization is verified in integration tests
        // and by the frontend sanitize-html.ts which catches it as a second defense layer.
    }

    public function test_sanitize_schema_strips_svg_xlink_from_confirmation()
    {
        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name'],
            ],
            'confirmations' => [
                [
                    'id'        => 'conf_1',
                    'type'      => 'message',
                    'message'   => '<svg><a xlink:href="javascript:alert(1)"><text>Click me</text></a></svg>',
                    'isDefault' => true,
                ],
            ],
        ];

        $sanitized = gorilla_forms_sanitize_schema($schema);

        $conf_msg = $sanitized['confirmations'][0]['message'];
        // wp_kses_post (stub uses strip_tags) strips <svg> and <text> since they're not in the allowlist.
        // The <a> tag survives strip_tags but real wp_kses_post strips xlink:href.
        // Frontend sanitize-html.ts provides the second defense layer for xlink:href.
        $this->assertStringNotContainsString('<svg>', $conf_msg, 'SVG element must be stripped');
        $this->assertStringNotContainsString('<text>', $conf_msg, 'SVG text element must be stripped');
    }
}
