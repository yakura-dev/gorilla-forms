<?php
/**
 * Invariant-based tests for the complete file upload flow.
 *
 * Covers: extension whitelist enforcement, file size limits, file count limits,
 * upload handling via wp_handle_upload, URL sanitization, multipart parsing,
 * validation integration, and edge cases.
 *
 * @package GorillaForms
 */

class FileUploadPipelineTest extends Plugin_Unit_TestCase
{
    // ── Setup / Teardown ────────────────────────────────────────────

    protected function set_up()
    {
        parent::set_up();
        $_SERVER = [];
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $GLOBALS['_test_remote_response'] = null;
        $GLOBALS['_test_options']['gorilla_forms_settings'] = ['spam_provider' => 'none'];

        // Define wp_handle_upload stub if not already defined.
        // Tests control its behaviour via $GLOBALS['_test_wp_handle_upload'].
        // Default: return a successful upload with a predictable URL.
        $GLOBALS['_test_wp_handle_upload'] = null;
    }

    /**
     * Stub wp_handle_upload so that gorilla_forms_handle_file_upload can
     * complete without hitting the real filesystem.  Must be defined before
     * the first call to gorilla_forms_handle_file_upload in this process.
     */
    private static bool $stub_registered = false;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // Register the stub exactly once per process.
        if (!function_exists('wp_handle_upload')) {
            /**
             * @param array $file      File array (name, tmp_name, size, error, type).
             * @param array $overrides Override array.
             * @return array{file: string, url: string, type: string}|array{error: string}
             */
            function wp_handle_upload(array $file, array $overrides = []): array
            {
                // If a test has set a custom return value, use it.
                if (isset($GLOBALS['_test_wp_handle_upload'])) {
                    if (is_callable($GLOBALS['_test_wp_handle_upload'])) {
                        return ($GLOBALS['_test_wp_handle_upload'])($file, $overrides);
                    }
                    return $GLOBALS['_test_wp_handle_upload'];
                }

                // Default: simulate a successful upload.
                $name = sanitize_file_name($file['name'] ?? 'file');
                return [
                    'file' => '/tmp/wordpress/wp-content/uploads/' . $name,
                    'url'  => 'http://localhost/wp-content/uploads/' . $name,
                    'type' => $file['type'] ?? 'application/octet-stream',
                ];
            }
        }

        self::$stub_registered = true;
    }

    // ── Helpers ─────────────────────────────────────────────────────

    /**
     * Build a minimal file_upload field definition.
     */
    private function make_field(array $overrides = []): array
    {
        return array_merge([
            'id'                => 'field_file',
            'type'              => 'file_upload',
            'label'             => 'Upload',
            'allowedExtensions' => 'jpg,png,pdf',
            'maxFileSize'       => 10,
            'maxFiles'          => 3,
        ], $overrides);
    }

    /**
     * Build a single-file array compatible with $_FILES structure.
     */
    private function make_single_file(array $overrides = []): array
    {
        return array_merge([
            'name'     => 'photo.jpg',
            'tmp_name' => '/tmp/phpABCDEF',
            'size'     => 50000,
            'error'    => UPLOAD_ERR_OK,
            'type'     => 'image/jpeg',
        ], $overrides);
    }

    /**
     * Build a multi-file array (PHP's $_FILES pivot format).
     */
    private function make_multi_files(array $files): array
    {
        $result = ['name' => [], 'tmp_name' => [], 'size' => [], 'error' => [], 'type' => []];
        foreach ($files as $f) {
            $f = array_merge($this->make_single_file(), $f);
            $result['name'][]     = $f['name'];
            $result['tmp_name'][] = $f['tmp_name'];
            $result['size'][]     = $f['size'];
            $result['error'][]    = $f['error'];
            $result['type'][]     = $f['type'];
        }
        return $result;
    }

    // =========================================================================
    // 1. EXTENSION WHITELIST INVARIANTS
    // =========================================================================

    public function test_allowed_extension_jpg_passes()
    {
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'photo.jpg']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
        $this->assertStringContainsString('photo.jpg', $result[0]);
    }

    public function test_allowed_extension_png_passes()
    {
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'image.png', 'type' => 'image/png']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
    }

    public function test_allowed_extension_pdf_passes()
    {
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'doc.pdf', 'type' => 'application/pdf']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
    }

    public function test_disallowed_extension_php_rejected()
    {
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'shell.php', 'type' => 'application/x-php']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_file_type', $result->get_error_code());
    }

    public function test_disallowed_extension_phtml_rejected()
    {
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'backdoor.phtml']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_file_type', $result->get_error_code());
    }

    public function test_disallowed_extension_php5_rejected()
    {
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'exploit.php5']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_file_type', $result->get_error_code());
    }

    public function test_disallowed_extension_exe_rejected()
    {
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'virus.exe']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_file_type', $result->get_error_code());
    }

    public function test_disallowed_extension_sh_rejected()
    {
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'script.sh']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_file_type', $result->get_error_code());
    }

    public function test_disallowed_extension_bat_rejected()
    {
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'run.bat']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_file_type', $result->get_error_code());
    }

    public function test_disallowed_extension_cmd_rejected()
    {
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'run.cmd']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_file_type', $result->get_error_code());
    }

    public function test_case_insensitive_extension_check_uppercase_php()
    {
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'shell.PHP']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_file_type', $result->get_error_code());
    }

    public function test_case_insensitive_extension_check_uppercase_exe()
    {
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'virus.Exe']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_file_type', $result->get_error_code());
    }

    public function test_double_extension_attack_checks_last_extension()
    {
        // file.php.jpg => pathinfo EXTENSION is "jpg" (the last one).
        // With an allowedExtensions of 'jpg,png,pdf', this passes the extension
        // check.  This is the expected behaviour — the handler checks the last
        // extension, and WordPress MIME-type verification (outside our scope)
        // provides a second layer of defence.
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'file.php.jpg']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        // Last extension is 'jpg' which IS allowed — passes extension check.
        $this->assertIsArray($result);
    }

    public function test_empty_extension_rejected_when_whitelist_set()
    {
        $field = $this->make_field(['allowedExtensions' => 'jpg,png,pdf']);
        $file  = $this->make_single_file(['name' => 'noextension']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        // pathinfo('noextension', PATHINFO_EXTENSION) => '' which is not in the list.
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_file_type', $result->get_error_code());
    }

    public function test_tar_gz_checks_last_extension_only()
    {
        // file.tar.gz => last extension is "gz"
        $field = $this->make_field(['allowedExtensions' => 'gz,zip,tar']);
        $file  = $this->make_single_file(['name' => 'archive.tar.gz']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        // 'gz' is in the allowed list — should pass.
        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
    }

    // =========================================================================
    // 2. FILE SIZE INVARIANTS
    // =========================================================================

    public function test_file_under_max_size_passes()
    {
        $field = $this->make_field(['maxFileSize' => 5]); // 5 MB
        $file  = $this->make_single_file(['size' => 1 * 1024 * 1024]); // 1 MB

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
    }

    public function test_file_at_exactly_max_size_passes()
    {
        $field = $this->make_field(['maxFileSize' => 5]); // 5 MB
        // Exactly 5 MB = 5 * 1024 * 1024 = 5242880 bytes
        $file  = $this->make_single_file(['size' => 5 * 1024 * 1024]);

        $result = gorilla_forms_handle_file_upload($file, $field);

        // The check is (int) $file['size'] > $max_size_bytes, so exactly equal passes.
        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
    }

    public function test_file_over_max_size_rejected()
    {
        $field = $this->make_field(['maxFileSize' => 2]); // 2 MB
        $file  = $this->make_single_file(['size' => 3 * 1024 * 1024]); // 3 MB

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('file_too_large', $result->get_error_code());
    }

    public function test_max_file_size_is_in_megabytes_not_bytes()
    {
        // maxFileSize=1 means 1 MB = 1048576 bytes.
        // A file of 500000 bytes (< 1 MB) should pass.
        $field = $this->make_field(['maxFileSize' => 1]);
        $file  = $this->make_single_file(['size' => 500000]);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertIsArray($result);

        // A file of 2000000 bytes (> 1 MB) should fail.
        $file_large = $this->make_single_file(['size' => 2000000]);
        $result2    = gorilla_forms_handle_file_upload($file_large, $field);

        $this->assertInstanceOf(WP_Error::class, $result2);
        $this->assertSame('file_too_large', $result2->get_error_code());
    }

    public function test_zero_size_file_with_no_tmp_name_skipped()
    {
        // A file with empty tmp_name and UPLOAD_ERR_NO_FILE is skipped.
        $field = $this->make_field();
        $file  = $this->make_single_file([
            'name'     => '',
            'tmp_name' => '',
            'size'     => 0,
            'error'    => UPLOAD_ERR_NO_FILE,
        ]);

        $result = gorilla_forms_handle_file_upload($file, $field);

        // Empty files are skipped, returning an empty URL array.
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    // =========================================================================
    // 3. FILE COUNT INVARIANTS
    // =========================================================================

    public function test_files_under_max_files_pass()
    {
        $field = $this->make_field(['maxFiles' => 3]);
        $files = $this->make_multi_files([
            ['name' => 'a.jpg'],
            ['name' => 'b.jpg'],
        ]);

        $result = gorilla_forms_handle_file_upload($files, $field);

        $this->assertIsArray($result);
        $this->assertCount(2, $result);
    }

    public function test_files_at_exactly_max_files_pass()
    {
        $field = $this->make_field(['maxFiles' => 2]);
        $files = $this->make_multi_files([
            ['name' => 'a.jpg'],
            ['name' => 'b.png'],
        ]);

        $result = gorilla_forms_handle_file_upload($files, $field);

        // The handler itself does NOT enforce maxFiles — that is the validation
        // layer's job.  The handler processes all files and returns URLs.
        $this->assertIsArray($result);
        $this->assertCount(2, $result);
    }

    public function test_files_over_max_files_caught_by_validation()
    {
        // The handler returns all URLs; the validation layer rejects excess.
        $field = $this->make_field(['maxFiles' => 2]);
        $urls  = [
            'http://localhost/wp-content/uploads/a.jpg',
            'http://localhost/wp-content/uploads/b.jpg',
            'http://localhost/wp-content/uploads/c.jpg',
        ];

        $validation = gorilla_forms_validate_field_value($urls, $field);

        $this->assertNotTrue($validation, 'Exceeding maxFiles must fail validation');
        $this->assertStringContainsString('2', $validation);
    }

    public function test_max_files_1_with_multiple_files_rejected_by_validation()
    {
        $field = $this->make_field(['maxFiles' => 1]);
        $urls  = [
            'http://localhost/wp-content/uploads/a.jpg',
            'http://localhost/wp-content/uploads/b.jpg',
        ];

        $validation = gorilla_forms_validate_field_value($urls, $field);

        $this->assertNotTrue($validation, 'maxFiles=1 with 2 files must fail');
    }

    public function test_max_files_default_is_1()
    {
        // When maxFiles is not set, default is 1 per validation.php line 175.
        $field = [
            'id'    => 'field_file',
            'type'  => 'file_upload',
            'label' => 'Upload',
        ];
        $urls = [
            'http://localhost/wp-content/uploads/a.jpg',
            'http://localhost/wp-content/uploads/b.jpg',
        ];

        $validation = gorilla_forms_validate_field_value($urls, $field);

        $this->assertNotTrue($validation, 'Default maxFiles=1 should reject 2 files');
    }

    // =========================================================================
    // 4. UPLOAD HANDLING INVARIANTS
    // =========================================================================

    public function test_valid_upload_returns_url_array()
    {
        $GLOBALS['_test_wp_handle_upload'] = function ($file, $overrides) {
            return [
                'file' => '/tmp/uploads/photo.jpg',
                'url'  => 'http://localhost/wp-content/uploads/photo.jpg',
                'type' => 'image/jpeg',
            ];
        };

        $field = $this->make_field();
        $file  = $this->make_single_file();

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertIsArray($result);
        $this->assertCount(1, $result);
        $this->assertSame('http://localhost/wp-content/uploads/photo.jpg', $result[0]);
    }

    public function test_upload_error_missing_tmp_name_returns_empty()
    {
        $field = $this->make_field();
        $file  = $this->make_single_file([
            'tmp_name' => '',
            'error'    => UPLOAD_ERR_NO_FILE,
        ]);

        $result = gorilla_forms_handle_file_upload($file, $field);

        // Files with empty tmp_name and UPLOAD_ERR_NO_FILE are skipped.
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function test_upload_error_code_returns_wp_error()
    {
        $field = $this->make_field();
        $file  = $this->make_single_file([
            'error' => UPLOAD_ERR_INI_SIZE, // 1
        ]);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('upload_error', $result->get_error_code());
    }

    public function test_wp_handle_upload_failure_propagated_as_wp_error()
    {
        $GLOBALS['_test_wp_handle_upload'] = [
            'error' => 'The uploaded file could not be moved.',
        ];

        $field = $this->make_field();
        $file  = $this->make_single_file();

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('upload_failed', $result->get_error_code());
        $this->assertStringContainsString('could not be moved', $result->get_error_message());
    }

    public function test_multiple_files_each_get_individual_urls()
    {
        $call_count = 0;
        $GLOBALS['_test_wp_handle_upload'] = function ($file) use (&$call_count) {
            $call_count++;
            $name = sanitize_file_name($file['name']);
            return [
                'file' => '/tmp/uploads/' . $name,
                'url'  => 'http://localhost/wp-content/uploads/' . $name,
                'type' => $file['type'],
            ];
        };

        $field = $this->make_field(['maxFiles' => 3]);
        $files = $this->make_multi_files([
            ['name' => 'a.jpg', 'type' => 'image/jpeg'],
            ['name' => 'b.png', 'type' => 'image/png'],
            ['name' => 'c.pdf', 'type' => 'application/pdf'],
        ]);

        $result = gorilla_forms_handle_file_upload($files, $field);

        $this->assertIsArray($result);
        $this->assertCount(3, $result);
        $this->assertSame(3, $call_count, 'wp_handle_upload called once per file');
        $this->assertStringContainsString('a.jpg', $result[0]);
        $this->assertStringContainsString('b.png', $result[1]);
        $this->assertStringContainsString('c.pdf', $result[2]);
    }

    public function test_result_is_always_array_of_url_strings()
    {
        $GLOBALS['_test_wp_handle_upload'] = function ($file) {
            return [
                'file' => '/tmp/uploads/test.jpg',
                'url'  => 'http://localhost/wp-content/uploads/test.jpg',
                'type' => 'image/jpeg',
            ];
        };

        $field = $this->make_field();
        $file  = $this->make_single_file();

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertIsArray($result);
        foreach ($result as $url) {
            $this->assertIsString($url);
            $this->assertStringStartsWith('http', $url);
        }
    }

    // =========================================================================
    // 5. URL SANITIZATION
    // =========================================================================

    public function test_uploaded_file_urls_sanitized_with_esc_url_raw()
    {
        $GLOBALS['_test_wp_handle_upload'] = function ($file) {
            return [
                'file' => '/tmp/uploads/test.jpg',
                'url'  => 'http://localhost/wp-content/uploads/test file.jpg',
                'type' => 'image/jpeg',
            ];
        };

        $field = $this->make_field();
        $file  = $this->make_single_file();

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertIsArray($result);
        // esc_url_raw (our stub = FILTER_SANITIZE_URL) should process the URL.
        $this->assertSame(
            filter_var('http://localhost/wp-content/uploads/test file.jpg', FILTER_SANITIZE_URL),
            $result[0]
        );
    }

    public function test_malicious_url_in_upload_result_sanitized()
    {
        $GLOBALS['_test_wp_handle_upload'] = function ($file) {
            return [
                'file' => '/tmp/uploads/test.jpg',
                'url'  => 'javascript:alert(1)',
                'type' => 'image/jpeg',
            ];
        };

        $field = $this->make_field();
        $file  = $this->make_single_file();

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertIsArray($result);
        // esc_url_raw via FILTER_SANITIZE_URL passes through strings, but the
        // sanitize_field_value layer provides additional filtering.
        // At the handler level, esc_url_raw is applied.
        $sanitized = esc_url_raw('javascript:alert(1)');
        $this->assertSame($sanitized, $result[0]);
    }

    public function test_urls_stored_as_json_encoded_array_via_sanitize()
    {
        $urls = ['http://localhost/wp-content/uploads/a.jpg', 'http://localhost/wp-content/uploads/b.png'];

        $sanitized = gorilla_forms_sanitize_field_value($urls, 'file_upload');

        $this->assertIsArray($sanitized);
        // The value is stored as an array — JSON encoding happens at the DB layer.
        $json = wp_json_encode($sanitized);
        $this->assertIsString($json);
        $decoded = json_decode($json, true);
        $this->assertSame($sanitized, $decoded);
    }

    // =========================================================================
    // 6. MULTIPART PARSING INVARIANTS
    // =========================================================================

    public function test_multipart_content_type_detected()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_content_type(['value' => 'multipart/form-data; boundary=----WebKit']);

        $content_type = $request->get_content_type();
        $is_multipart = $content_type && strpos($content_type['value'] ?? '', 'multipart/form-data') !== false;

        $this->assertTrue($is_multipart, 'multipart/form-data content type must be detected');
    }

    public function test_single_file_in_file_params_parsed()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_content_type(['value' => 'multipart/form-data; boundary=----']);
        $request->set_file_params([
            'files' => [
                'field_file' => [
                    'name'     => 'photo.jpg',
                    'tmp_name' => '/tmp/phpXX',
                    'size'     => 10000,
                    'error'    => UPLOAD_ERR_OK,
                    'type'     => 'image/jpeg',
                ],
            ],
        ]);

        $file_params = $request->get_file_params();

        $this->assertArrayHasKey('files', $file_params);
        $this->assertArrayHasKey('field_file', $file_params['files']);
        $this->assertSame('photo.jpg', $file_params['files']['field_file']['name']);
    }

    public function test_multiple_files_in_file_params_parsed()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_content_type(['value' => 'multipart/form-data; boundary=----']);
        $request->set_file_params([
            'files' => [
                'field_gallery' => [
                    'name'     => ['a.jpg', 'b.png'],
                    'tmp_name' => ['/tmp/a', '/tmp/b'],
                    'size'     => [1000, 2000],
                    'error'    => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
                    'type'     => ['image/jpeg', 'image/png'],
                ],
            ],
        ]);

        $file_params = $request->get_file_params();

        $this->assertIsArray($file_params['files']['field_gallery']['name']);
        $this->assertCount(2, $file_params['files']['field_gallery']['name']);
    }

    public function test_non_file_values_parsed_from_body_params()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_content_type(['value' => 'multipart/form-data; boundary=----']);
        $request->set_body_params([
            'values' => ['field_name' => 'John', 'field_email' => 'john@example.com'],
            '_ff_hp' => '',
            '_ff_t'  => '1234567890',
        ]);

        $body_params = $request->get_body_params();

        // Replicate the parsing logic from gorilla_forms_rest_submit_form.
        $values = [];
        if (isset($body_params['values']) && is_array($body_params['values'])) {
            foreach ($body_params['values'] as $key => $val) {
                $decoded      = json_decode($val, true);
                $values[$key] = $decoded !== null ? $decoded : $val;
            }
        }

        $this->assertSame('John', $values['field_name']);
        $this->assertSame('john@example.com', $values['field_email']);
    }

    public function test_json_encoded_values_in_multipart_decoded()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_content_type(['value' => 'multipart/form-data; boundary=----']);
        $request->set_body_params([
            'values' => [
                'field_colors' => json_encode(['red', 'green', 'blue']),
            ],
            '_ff_hp' => '',
            '_ff_t'  => '1234567890',
        ]);

        $body_params = $request->get_body_params();
        $values = [];
        foreach ($body_params['values'] as $key => $val) {
            $decoded      = json_decode($val, true);
            $values[$key] = $decoded !== null ? $decoded : $val;
        }

        $this->assertIsArray($values['field_colors']);
        $this->assertSame(['red', 'green', 'blue'], $values['field_colors']);
    }

    public function test_mixed_file_and_non_file_submission()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_content_type(['value' => 'multipart/form-data; boundary=----']);
        $request->set_body_params([
            'values' => ['field_name' => 'Jane'],
            '_ff_hp' => '',
            '_ff_t'  => '1234567890',
        ]);
        $request->set_file_params([
            'files' => [
                'field_file' => [
                    'name'     => 'resume.pdf',
                    'tmp_name' => '/tmp/phpZZ',
                    'size'     => 5000,
                    'error'    => UPLOAD_ERR_OK,
                    'type'     => 'application/pdf',
                ],
            ],
        ]);

        $body_params = $request->get_body_params();
        $file_params = $request->get_file_params();

        $this->assertSame('Jane', $body_params['values']['field_name']);
        $this->assertSame('resume.pdf', $file_params['files']['field_file']['name']);
    }

    // =========================================================================
    // 7. VALIDATION INTEGRATION
    // =========================================================================

    public function test_validate_file_upload_checks_url_format()
    {
        $field = $this->make_field();
        $urls  = ['http://localhost/wp-content/uploads/photo.jpg'];

        $result = gorilla_forms_validate_field_value($urls, $field);

        $this->assertTrue($result, 'Valid URL array should pass validation');
    }

    public function test_validate_file_upload_rejects_invalid_url()
    {
        $field = $this->make_field();
        $urls  = ['not-a-url'];

        $result = gorilla_forms_validate_field_value($urls, $field);

        $this->assertNotTrue($result, 'Invalid URL should fail validation');
        $this->assertStringContainsString('Invalid file upload', $result);
    }

    public function test_validate_file_upload_checks_max_files_count()
    {
        $field = $this->make_field(['maxFiles' => 1]);
        $urls  = [
            'http://localhost/wp-content/uploads/a.jpg',
            'http://localhost/wp-content/uploads/b.jpg',
        ];

        $result = gorilla_forms_validate_field_value($urls, $field);

        $this->assertNotTrue($result);
        $this->assertStringContainsString('1', $result);
    }

    public function test_sanitize_file_upload_returns_url_array()
    {
        $urls   = ['http://localhost/wp-content/uploads/a.jpg', 'http://localhost/wp-content/uploads/b.png'];
        $result = gorilla_forms_sanitize_field_value($urls, 'file_upload');

        $this->assertIsArray($result);
        $this->assertCount(2, $result);
        foreach ($result as $url) {
            $this->assertIsString($url);
        }
    }

    public function test_sanitize_empty_file_upload_returns_empty_array()
    {
        $result = gorilla_forms_sanitize_field_value([], 'file_upload');

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function test_sanitize_legacy_single_string_url()
    {
        $result = gorilla_forms_sanitize_field_value(
            'http://localhost/wp-content/uploads/legacy.pdf',
            'file_upload'
        );

        // Legacy single-string URL should be returned as a sanitized string.
        $this->assertIsString($result);
        $this->assertStringContainsString('legacy.pdf', $result);
    }

    // =========================================================================
    // 8. EDGE CASES
    // =========================================================================

    public function test_no_files_in_request_file_field_gets_empty_array()
    {
        // When file_params is empty, the submission pipeline skips file handling.
        // The field value comes from $values which defaults to '' for missing keys.
        $field = $this->make_field();

        // Simulate no file provided — empty string sanitized as file_upload.
        $result = gorilla_forms_sanitize_field_value('', 'file_upload');

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function test_multipart_without_files_falls_through()
    {
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_content_type(['value' => 'multipart/form-data; boundary=----']);
        $request->set_body_params([
            'values' => ['field_text' => 'hello'],
            '_ff_hp' => '',
            '_ff_t'  => '1234567890',
        ]);
        $request->set_file_params([]);

        $content_type = $request->get_content_type();
        $is_multipart = $content_type && strpos($content_type['value'] ?? '', 'multipart/form-data') !== false;

        $this->assertTrue($is_multipart, 'Still detected as multipart');

        $file_params = $request->get_file_params();
        $this->assertEmpty($file_params, 'No files in request');

        // Body params are still parsed normally.
        $body_params = $request->get_body_params();
        $this->assertSame('hello', $body_params['values']['field_text']);
    }

    public function test_null_files_array_handled_safely()
    {
        // If file_params has an empty 'files' key, no crash should occur.
        $field = $this->make_field();

        // Calling the handler with an empty multi-file structure.
        $files = [
            'name'     => [],
            'tmp_name' => [],
            'size'     => [],
            'error'    => [],
            'type'     => [],
        ];

        $result = gorilla_forms_handle_file_upload($files, $field);

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function test_file_with_no_name()
    {
        $field = $this->make_field(['allowedExtensions' => '']);
        $file  = $this->make_single_file(['name' => '']);

        // Empty name => pathinfo gives '' extension.
        // With no allowedExtensions constraint, it passes extension check.
        // But we skip it since tmp_name is non-empty and error is OK.
        $result = gorilla_forms_handle_file_upload($file, $field);

        // Should proceed to wp_handle_upload (no extension check when whitelist empty).
        $this->assertIsArray($result);
    }

    public function test_file_with_very_long_name()
    {
        $long_name = str_repeat('a', 250) . '.jpg';
        $field = $this->make_field();
        $file  = $this->make_single_file(['name' => $long_name]);

        $result = gorilla_forms_handle_file_upload($file, $field);

        // The handler does not enforce name length — passes to wp_handle_upload.
        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
    }

    public function test_no_allowed_extensions_accepts_any_file()
    {
        // When allowedExtensions is empty string, the check is skipped.
        $field = $this->make_field(['allowedExtensions' => '']);
        $file  = $this->make_single_file(['name' => 'anything.xyz']);

        $result = gorilla_forms_handle_file_upload($file, $field);

        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
    }

    public function test_sanitize_file_upload_filters_non_string_values()
    {
        $urls   = ['http://localhost/wp-content/uploads/a.jpg', 123, null, true, 'http://localhost/wp-content/uploads/b.png'];
        $result = gorilla_forms_sanitize_field_value($urls, 'file_upload');

        $this->assertIsArray($result);
        foreach ($result as $url) {
            $this->assertIsString($url);
        }
    }

    // =========================================================================
    // REGRESSION: maxFiles enforcement in upload handler
    // =========================================================================

    public function test_handle_file_upload_enforces_max_files()
    {
        $field = $this->make_field(['maxFiles' => 2]);
        $files = $this->make_multi_files([
            ['name' => 'a.jpg'],
            ['name' => 'b.jpg'],
            ['name' => 'c.jpg'],
        ]);

        $result = gorilla_forms_handle_file_upload($files, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('too_many_files', $result->get_error_code());
    }

    public function test_handle_file_upload_allows_within_max_files()
    {
        $field = $this->make_field(['maxFiles' => 2]);
        $files = $this->make_multi_files([
            ['name' => 'a.jpg'],
            ['name' => 'b.jpg'],
        ]);

        $result = gorilla_forms_handle_file_upload($files, $field);

        $this->assertIsArray($result);
        $this->assertCount(2, $result);
    }

    public function test_handle_file_upload_default_max_files_is_1()
    {
        // When maxFiles is not set, default is 1 — uploading 2 files should fail.
        $field = $this->make_field();
        unset($field['maxFiles']);

        $files = $this->make_multi_files([
            ['name' => 'a.jpg'],
            ['name' => 'b.jpg'],
        ]);

        $result = gorilla_forms_handle_file_upload($files, $field);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('too_many_files', $result->get_error_code());
    }
}
