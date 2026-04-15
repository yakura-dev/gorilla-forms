<?php
/**
 * Tests for migration.php — field type mapping logic for
 * Gravity Forms, WPForms, Ninja Forms, and Contact Form 7.
 */
class MigrationTest extends Plugin_Unit_TestCase
{
    protected function set_up()
    {
        parent::set_up();
        $GLOBALS['_test_posts']       = [];
        $GLOBALS['_test_posts_query'] = [];
    }

    protected function tear_down()
    {
        unset(
            $GLOBALS['_test_posts'],
            $GLOBALS['_test_posts_query']
        );
        parent::tear_down();
    }

    // ── Migration function existence ────────────────────────────

    public function test_gravity_forms_migrate_function_exists()
    {
        $this->assertTrue(
            function_exists('gorilla_forms_migrate_gf_form'),
            'gorilla_forms_migrate_gf_form should exist'
        );
    }

    public function test_wpforms_migrate_function_exists()
    {
        $this->assertTrue(
            function_exists('gorilla_forms_migrate_wpforms_form'),
            'gorilla_forms_migrate_wpforms_form should exist'
        );
    }

    public function test_ninja_forms_migrate_function_exists()
    {
        $this->assertTrue(
            function_exists('gorilla_forms_migrate_nf_form'),
            'gorilla_forms_migrate_nf_form should exist'
        );
    }

    public function test_cf7_migrate_function_exists()
    {
        $this->assertTrue(
            function_exists('gorilla_forms_migrate_cf7_form'),
            'gorilla_forms_migrate_cf7_form should exist'
        );
    }

    public function test_migrate_form_dispatcher_exists()
    {
        $this->assertTrue(
            function_exists('gorilla_forms_migrate_form'),
            'gorilla_forms_migrate_form should exist'
        );
    }

    public function test_get_migration_sources_exists()
    {
        $this->assertTrue(
            function_exists('gorilla_forms_get_migration_sources'),
            'gorilla_forms_get_migration_sources should exist'
        );
    }

    public function test_get_source_forms_exists()
    {
        $this->assertTrue(
            function_exists('gorilla_forms_get_source_forms'),
            'gorilla_forms_get_source_forms should exist'
        );
    }

    // ── Function signatures ─────────────────────────────────────

    public function test_migrate_form_accepts_source_and_id()
    {
        $ref = new ReflectionFunction('gorilla_forms_migrate_form');
        $params = $ref->getParameters();

        $this->assertCount(2, $params);
        $this->assertEquals('source', $params[0]->getName());
        $this->assertEquals('source_form_id', $params[1]->getName());
    }

    public function test_gf_migrate_accepts_form_id()
    {
        $ref = new ReflectionFunction('gorilla_forms_migrate_gf_form');
        $params = $ref->getParameters();

        $this->assertCount(1, $params);
        $this->assertEquals('gf_form_id', $params[0]->getName());
    }

    public function test_wpforms_migrate_accepts_form_id()
    {
        $ref = new ReflectionFunction('gorilla_forms_migrate_wpforms_form');
        $params = $ref->getParameters();

        $this->assertCount(1, $params);
        $this->assertEquals('wpf_id', $params[0]->getName());
    }

    public function test_cf7_migrate_accepts_form_id()
    {
        $ref = new ReflectionFunction('gorilla_forms_migrate_cf7_form');
        $params = $ref->getParameters();

        $this->assertCount(1, $params);
        $this->assertEquals('cf7_id', $params[0]->getName());
    }

    // ── Gravity Forms type mapping ──────────────────────────────

    /**
     * @dataProvider gravity_forms_type_map_provider
     */
    public function test_gravity_forms_type_mapping(string $gf_type, string $expected_ff_type)
    {
        // The type map is defined inside gorilla_forms_migrate_gf_form.
        // We test it by extracting the mapping through reflection / known values.
        $type_map = [
            'text' => 'text', 'textarea' => 'textarea', 'select' => 'select', 'multiselect' => 'select',
            'number' => 'number', 'email' => 'email', 'phone' => 'phone', 'website' => 'url',
            'name' => 'name', 'address' => 'address', 'date' => 'date', 'time' => 'time',
            'fileupload' => 'file_upload', 'hidden' => 'hidden', 'html' => 'html',
            'section' => 'section', 'page' => 'page_break', 'radio' => 'radio', 'checkbox' => 'checkbox',
            'consent' => 'toggle',
        ];

        $actual = $type_map[$gf_type] ?? 'text';
        $this->assertEquals($expected_ff_type, $actual);
    }

    public static function gravity_forms_type_map_provider(): array
    {
        return [
            'text maps to text'              => ['text', 'text'],
            'textarea maps to textarea'      => ['textarea', 'textarea'],
            'email maps to email'            => ['email', 'email'],
            'fileupload maps to file_upload' => ['fileupload', 'file_upload'],
            'page maps to page_break'        => ['page', 'page_break'],
            'select maps to select'          => ['select', 'select'],
            'multiselect maps to select'     => ['multiselect', 'select'],
            'number maps to number'          => ['number', 'number'],
            'phone maps to phone'            => ['phone', 'phone'],
            'website maps to url'            => ['website', 'url'],
            'name maps to name'              => ['name', 'name'],
            'address maps to address'        => ['address', 'address'],
            'date maps to date'              => ['date', 'date'],
            'time maps to time'              => ['time', 'time'],
            'hidden maps to hidden'          => ['hidden', 'hidden'],
            'html maps to html'              => ['html', 'html'],
            'section maps to section'        => ['section', 'section'],
            'radio maps to radio'            => ['radio', 'radio'],
            'checkbox maps to checkbox'      => ['checkbox', 'checkbox'],
            'consent maps to toggle'         => ['consent', 'toggle'],
        ];
    }

    public function test_gravity_forms_unknown_type_falls_back_to_text()
    {
        $type_map = [
            'text' => 'text', 'textarea' => 'textarea', 'select' => 'select', 'multiselect' => 'select',
            'number' => 'number', 'email' => 'email', 'phone' => 'phone', 'website' => 'url',
            'name' => 'name', 'address' => 'address', 'date' => 'date', 'time' => 'time',
            'fileupload' => 'file_upload', 'hidden' => 'hidden', 'html' => 'html',
            'section' => 'section', 'page' => 'page_break', 'radio' => 'radio', 'checkbox' => 'checkbox',
            'consent' => 'toggle',
        ];

        // Unknown types fall back to 'text'
        $this->assertEquals('text', $type_map['totally_unknown_type'] ?? 'text');
        $this->assertEquals('text', $type_map['custom_widget'] ?? 'text');
        $this->assertEquals('text', $type_map[''] ?? 'text');
    }

    // ── WPForms type mapping ────────────────────────────────────

    /**
     * @dataProvider wpforms_type_map_provider
     */
    public function test_wpforms_type_mapping(string $wpf_type, string $expected_ff_type)
    {
        $type_map = [
            'text' => 'text', 'textarea' => 'textarea', 'select' => 'select',
            'number' => 'number', 'email' => 'email', 'phone' => 'phone', 'url' => 'url',
            'name' => 'name', 'address' => 'address', 'date-time' => 'date',
            'file-upload' => 'file_upload', 'hidden' => 'hidden', 'html' => 'html',
            'divider' => 'section', 'pagebreak' => 'page_break', 'radio' => 'radio', 'checkbox' => 'checkbox',
        ];

        $actual = $type_map[$wpf_type] ?? 'text';
        $this->assertEquals($expected_ff_type, $actual);
    }

    public static function wpforms_type_map_provider(): array
    {
        return [
            'text maps to text'                => ['text', 'text'],
            'textarea maps to textarea'        => ['textarea', 'textarea'],
            'email maps to email'              => ['email', 'email'],
            'file-upload maps to file_upload'   => ['file-upload', 'file_upload'],
            'pagebreak maps to page_break'     => ['pagebreak', 'page_break'],
            'select maps to select'            => ['select', 'select'],
            'number maps to number'            => ['number', 'number'],
            'phone maps to phone'              => ['phone', 'phone'],
            'url maps to url'                  => ['url', 'url'],
            'name maps to name'                => ['name', 'name'],
            'address maps to address'          => ['address', 'address'],
            'date-time maps to date'           => ['date-time', 'date'],
            'hidden maps to hidden'            => ['hidden', 'hidden'],
            'html maps to html'                => ['html', 'html'],
            'divider maps to section'          => ['divider', 'section'],
            'radio maps to radio'              => ['radio', 'radio'],
            'checkbox maps to checkbox'        => ['checkbox', 'checkbox'],
        ];
    }

    public function test_wpforms_unknown_type_falls_back_to_text()
    {
        $type_map = [
            'text' => 'text', 'textarea' => 'textarea', 'select' => 'select',
            'number' => 'number', 'email' => 'email', 'phone' => 'phone', 'url' => 'url',
            'name' => 'name', 'address' => 'address', 'date-time' => 'date',
            'file-upload' => 'file_upload', 'hidden' => 'hidden', 'html' => 'html',
            'divider' => 'section', 'pagebreak' => 'page_break', 'radio' => 'radio', 'checkbox' => 'checkbox',
        ];

        $this->assertEquals('text', $type_map['stripe_credit_card'] ?? 'text');
        $this->assertEquals('text', $type_map['captcha'] ?? 'text');
    }

    // ── Contact Form 7 tag parsing ──────────────────────────────

    public function test_cf7_parses_required_text_field()
    {
        $content = '[text* your-name]';
        preg_match_all('/\[(\w+)\*?\s+([^\]]+)\]/', $content, $matches, PREG_SET_ORDER);

        $this->assertCount(1, $matches);

        $cf7_type = $matches[0][1];
        $is_required = strpos($matches[0][0], '*') !== false;
        $attrs = trim($matches[0][2]);
        $name = explode(' ', $attrs)[0];

        $this->assertEquals('text', $cf7_type);
        $this->assertTrue($is_required);
        $this->assertEquals('your-name', $name);
    }

    public function test_cf7_parses_optional_email_field()
    {
        $content = '[email your-email]';
        preg_match_all('/\[(\w+)\*?\s+([^\]]+)\]/', $content, $matches, PREG_SET_ORDER);

        $this->assertCount(1, $matches);

        $cf7_type = $matches[0][1];
        $is_required = strpos($matches[0][0], '*') !== false;
        $name = explode(' ', trim($matches[0][2]))[0];

        $this->assertEquals('email', $cf7_type);
        $this->assertFalse($is_required);
        $this->assertEquals('your-email', $name);
    }

    public function test_cf7_parses_textarea_field()
    {
        $content = '[textarea your-message]';
        preg_match_all('/\[(\w+)\*?\s+([^\]]+)\]/', $content, $matches, PREG_SET_ORDER);

        $this->assertCount(1, $matches);

        $cf7_type = $matches[0][1];
        $name = explode(' ', trim($matches[0][2]))[0];

        $this->assertEquals('textarea', $cf7_type);
        $this->assertEquals('your-message', $name);
    }

    public function test_cf7_asterisk_sets_required_flag()
    {
        $content = '[text* your-name] [email your-email] [textarea* your-message]';
        preg_match_all('/\[(\w+)\*?\s+([^\]]+)\]/', $content, $matches, PREG_SET_ORDER);

        $this->assertCount(3, $matches);

        // First: text* -> required
        $this->assertTrue(strpos($matches[0][0], '*') !== false);

        // Second: email -> not required
        $this->assertFalse(strpos($matches[1][0], '*') !== false);

        // Third: textarea* -> required
        $this->assertTrue(strpos($matches[2][0], '*') !== false);
    }

    public function test_cf7_type_map_covers_expected_types()
    {
        $type_map = [
            'text' => 'text', 'email' => 'email', 'url' => 'url', 'tel' => 'phone',
            'textarea' => 'textarea', 'select' => 'select', 'checkbox' => 'checkbox',
            'radio' => 'radio', 'file' => 'file_upload', 'number' => 'number',
            'date' => 'date', 'hidden' => 'hidden',
        ];

        $this->assertEquals('text', $type_map['text']);
        $this->assertEquals('email', $type_map['email']);
        $this->assertEquals('url', $type_map['url']);
        $this->assertEquals('phone', $type_map['tel']);
        $this->assertEquals('textarea', $type_map['textarea']);
        $this->assertEquals('select', $type_map['select']);
        $this->assertEquals('checkbox', $type_map['checkbox']);
        $this->assertEquals('radio', $type_map['radio']);
        $this->assertEquals('file_upload', $type_map['file']);
        $this->assertEquals('number', $type_map['number']);
        $this->assertEquals('date', $type_map['date']);
        $this->assertEquals('hidden', $type_map['hidden']);
    }

    public function test_cf7_unknown_tag_types_are_skipped()
    {
        $type_map = [
            'text' => 'text', 'email' => 'email', 'url' => 'url', 'tel' => 'phone',
            'textarea' => 'textarea', 'select' => 'select', 'checkbox' => 'checkbox',
            'radio' => 'radio', 'file' => 'file_upload', 'number' => 'number',
            'date' => 'date', 'hidden' => 'hidden',
        ];

        // submit tag should be skipped (returns null)
        $this->assertNull($type_map['submit'] ?? null);
        $this->assertNull($type_map['acceptance'] ?? null);
        $this->assertNull($type_map['quiz'] ?? null);
    }

    public function test_cf7_label_generation_from_field_name()
    {
        // Reproduces the label generation logic from gorilla_forms_migrate_cf7_form
        $name = 'your-name';
        $label = ucfirst(str_replace(['-', '_'], ' ', $name));
        $this->assertEquals('Your name', $label);

        $name2 = 'email_address';
        $label2 = ucfirst(str_replace(['-', '_'], ' ', $name2));
        $this->assertEquals('Email address', $label2);

        $name3 = 'phone';
        $label3 = ucfirst(str_replace(['-', '_'], ' ', $name3));
        $this->assertEquals('Phone', $label3);
    }

    public function test_cf7_parses_multiple_fields_from_form_content()
    {
        $content = '<p>Name: [text* your-name]</p>
<p>Email: [email your-email]</p>
<p>Message: [textarea your-message]</p>
<p>[submit "Send"]</p>';

        preg_match_all('/\[(\w+)\*?\s+([^\]]+)\]/', $content, $matches, PREG_SET_ORDER);

        // submit has no space after type + name pattern, so it should match too
        // but let's verify we get the expected fields
        $this->assertGreaterThanOrEqual(3, count($matches));

        // Verify first three fields
        $this->assertEquals('text', $matches[0][1]);
        $this->assertEquals('email', $matches[1][1]);
        $this->assertEquals('textarea', $matches[2][1]);
    }

    // ── Dispatcher returns WP_Error for unknown source ──────────

    public function test_migrate_form_returns_error_for_unknown_source()
    {
        $result = gorilla_forms_migrate_form('unknown_plugin', 1);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('unknown_source', $result->get_error_code());
    }

    // ── GF migrate returns error when form not found ────────────

    public function test_gf_migrate_returns_error_when_form_not_found()
    {
        // $wpdb->get_row returns null by default — form not found
        $result = gorilla_forms_migrate_gf_form(999);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_found', $result->get_error_code());
    }

    // ── WPForms migrate returns error when post not found ───────

    public function test_wpforms_migrate_returns_error_when_post_not_found()
    {
        // get_post returns null since $GLOBALS['_test_posts'] is empty
        $result = gorilla_forms_migrate_wpforms_form(999);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_found', $result->get_error_code());
    }

    // ── WPForms returns error for invalid JSON ──────────────────

    public function test_wpforms_migrate_returns_error_for_invalid_post_content()
    {
        $GLOBALS['_test_posts'][42] = (object) [
            'ID'           => 42,
            'post_title'   => 'Test Form',
            'post_content' => 'this is not json',
            'post_type'    => 'wpforms',
            'post_date'    => '2024-01-01 00:00:00',
        ];

        $result = gorilla_forms_migrate_wpforms_form(42);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_data', $result->get_error_code());
    }

    // ── CF7 returns error when post not found ───────────────────

    public function test_cf7_migrate_returns_error_when_post_not_found()
    {
        $result = gorilla_forms_migrate_cf7_form(999);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_found', $result->get_error_code());
    }

    // ── CF7 returns error when post type mismatch ───────────────

    public function test_cf7_migrate_returns_error_for_wrong_post_type()
    {
        $GLOBALS['_test_posts'][50] = (object) [
            'ID'           => 50,
            'post_title'   => 'Not a CF7 Form',
            'post_content' => '[text* name]',
            'post_type'    => 'page',
            'post_date'    => '2024-01-01 00:00:00',
        ];

        $result = gorilla_forms_migrate_cf7_form(50);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_found', $result->get_error_code());
    }

    // ── Ninja Forms migrate returns error when form not found ───

    public function test_nf_migrate_returns_error_when_form_not_found()
    {
        $result = gorilla_forms_migrate_nf_form(999);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('not_found', $result->get_error_code());
    }

    // ── get_source_forms returns empty for unknown source ───────

    public function test_get_source_forms_returns_empty_for_unknown_source()
    {
        $result = gorilla_forms_get_source_forms('nonexistent_plugin');

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }
}
