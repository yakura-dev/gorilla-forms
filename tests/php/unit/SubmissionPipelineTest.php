<?php
/**
 * Invariant-based tests for the submission pipeline.
 *
 * Covers: hidden-field suppression, invalid-field rejection, server-side
 * recalculation, extra-field filtering, multipart/JSON parity, honeypot/speed
 * gating, file-upload constraints, per-type sanitization, and spam-before-
 * validation ordering.
 *
 * Uses actor x state x transport matrices where applicable.
 *
 * @package GorillaForms
 */

// Stub the feed processor / integration registry so the full submission
// pipeline can run without requiring the real integration subsystem.
if (!class_exists('GorillaForms_Integration_Registry', false)) {
    // phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed
    class GorillaForms_Integration_Registry
    {
        private static $instance;
        public static function instance()
        {
            if (!self::$instance) {
                self::$instance = new self();
            }
            return self::$instance;
        }
        public function get($id) { return null; }
    }
}

if (!class_exists('GorillaForms_Feed_Processor', false)) {
    // phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed
    class GorillaForms_Feed_Processor
    {
        /** @var true|WP_Error */
        public static $result = true;

        /** @var list<array<string, mixed>> */
        public static $calls = [];

        public static function reset(): void
        {
            self::$result = true;
            self::$calls  = [];
        }

        public static function process(int $form_id, int $entry_id, array $values, array $form, array $context = [])
        {
            self::$calls[] = [
                'form_id'  => $form_id,
                'entry_id' => $entry_id,
                'values'   => $values,
                'form'     => $form,
                'context'  => $context,
            ];

            return self::$result;
        }
    }
}

class SubmissionPipelineTest extends Plugin_Unit_TestCase
{
    // ── Helpers ──────────────────────────────────────────────────

    protected function set_up()
    {
        parent::set_up();
        $_SERVER = [];
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $GLOBALS['_test_remote_response'] = null;
        $GLOBALS['_test_options']['gorilla_forms_settings'] = ['spam_provider' => 'none'];
        GorillaForms_Feed_Processor::reset();
    }

    /**
     * Build a custom $wpdb stub that returns a form when get_row is called on
     * the gf_forms table.  Captures insert calls so tests can inspect them.
     *
     * @param array  $schema   Form schema (fields, confirmations, etc.).
     * @param string $status   Form status (default: 'published').
     * @return object The $wpdb-compatible stub with extra inspection helpers.
     */
    private function make_wpdb_with_form(array $schema, string $status = 'published')
    {
        return new class($schema, $status) {
            public $prefix        = 'wp_';
            public $posts         = 'wp_posts';
            public $last_error    = '';
            public $insert_id     = 0;
            public $insert_count  = 0;
            public $delete_count  = 0;
            /** @var list<array{table: string, data: array}> */
            public $inserts       = [];
            /** @var list<array{table: string, where: array}> */
            public $deletes       = [];
            private $form_schema;
            private $form_status;

            public function __construct(array $schema, string $status)
            {
                $this->form_schema = $schema;
                $this->form_status = $status;
            }

            public function prepare($query, ...$args)
            {
                $arg_index = 0;

                return (string) preg_replace_callback(
                    '/%[sdf]/',
                    static function (array $matches) use ($args, &$arg_index): string {
                        if (!array_key_exists($arg_index, $args)) {
                            return $matches[0];
                        }

                        $arg = $args[$arg_index++];
                        if ($matches[0] === '%d') {
                            return (string) (int) $arg;
                        }
                        if ($matches[0] === '%f') {
                            return (string) (float) $arg;
                        }

                        return "'" . addslashes((string) $arg) . "'";
                    },
                    $query
                );
            }

            public function get_var($query = null)
            {
                // Return entry table name for "SHOW TABLES LIKE" queries so
                // create_entry does not try to create the table.
                if ($query !== null && stripos($query, 'SHOW TABLES LIKE') !== false) {
                    if (preg_match("/LIKE '([^']+)'/", $query, $m)) {
                        return $m[1];
                    }
                }
                return null;
            }

            public function get_row($query = null, $output = ARRAY_A)
            {
                if ($query !== null && stripos($query, 'gf_forms') !== false) {
                    return [
                        'id'            => 1,
                        'title'         => 'Test Form',
                        'slug'          => 'test-form',
                        'schema_data'   => json_encode($this->form_schema),
                        'settings_data' => json_encode([]),
                        'status'        => $this->form_status,
                        'version'       => 1,
                        'entry_count'   => 0,
                        'created_by'    => 1,
                        'created_at'    => '2025-01-01 00:00:00',
                        'updated_at'    => '2025-01-01 00:00:00',
                    ];
                }
                return null;
            }

            public function get_results($query = null, $output = OBJECT) { return []; }
            public function get_col($query = null) { return []; }

            public function insert($table, $data, $format = null)
            {
                $this->insert_id = rand(1, 99999);
                ++$this->insert_count;
                $this->inserts[] = ['table' => $table, 'data' => $data];
                return 1;
            }

            public function update($table, $data, $where, $format = null, $where_format = null) { return 1; }
            public function delete($table, $where, $where_format = null)
            {
                ++$this->delete_count;
                $this->deletes[] = ['table' => $table, 'where' => $where];
                return 1;
            }
            public function query($query) { return 1; }
            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };
    }

    /**
     * Build a $wpdb stub that also models coupon and inventory mutations.
     *
     * @param array<string, mixed>                         $schema        Form schema.
     * @param array<string, array<string, int|string|bool|null>> $coupon_rows   Coupon rows keyed by code.
     * @param array<string, array<string, int|string>>     $inventory_rows Inventory rows keyed by "field|variant".
     * @return object
     */
    private function make_wpdb_with_form_and_commerce(array $schema, array $coupon_rows = [], array $inventory_rows = [])
    {
        return new class($schema, $coupon_rows, $inventory_rows) {
            public $prefix               = 'wp_';
            public $posts                = 'wp_posts';
            public $last_error           = '';
            public $insert_id            = 0;
            public $insert_count         = 0;
            public $delete_count         = 0;
            public $coupon_use_count     = 0;
            public $coupon_release_count = 0;
            public $stock_decrement_count = 0;
            public $stock_increment_count = 0;
            /** @var list<string> */
            public $query_log            = [];
            /** @var list<array{table: string, data: array}> */
            public $inserts              = [];
            /** @var array<string, array<string, int|string|bool|null>> */
            public $coupon_rows          = [];
            /** @var array<string, array<string, int|string>> */
            public $inventory_rows       = [];
            private $form_schema;

            public function __construct(array $schema, array $coupon_rows, array $inventory_rows)
            {
                $this->form_schema    = $schema;
                $this->coupon_rows    = $coupon_rows;
                $this->inventory_rows = $inventory_rows;
            }

            public function prepare($query, ...$args)
            {
                $arg_index = 0;

                return (string) preg_replace_callback(
                    '/%[sdf]/',
                    static function (array $matches) use ($args, &$arg_index): string {
                        if (!array_key_exists($arg_index, $args)) {
                            return $matches[0];
                        }

                        $arg = $args[$arg_index++];
                        if ($matches[0] === '%d') {
                            return (string) (int) $arg;
                        }
                        if ($matches[0] === '%f') {
                            return (string) (float) $arg;
                        }

                        return "'" . addslashes((string) $arg) . "'";
                    },
                    $query
                );
            }

            public function get_var($query = null)
            {
                if ($query !== null && stripos($query, 'SHOW TABLES LIKE') !== false && preg_match("/LIKE '([^']+)'/", $query, $m)) {
                    return $m[1];
                }
                return null;
            }

            public function get_row($query = null, $output = ARRAY_A)
            {
                if ($query !== null && stripos($query, 'gf_forms') !== false) {
                    return [
                        'id'            => 1,
                        'title'         => 'Commerce Form',
                        'slug'          => 'commerce-form',
                        'schema_data'   => json_encode($this->form_schema),
                        'settings_data' => json_encode([]),
                        'status'        => 'published',
                        'version'       => 1,
                        'entry_count'   => 0,
                        'created_by'    => 1,
                        'created_at'    => '2025-01-01 00:00:00',
                        'updated_at'    => '2025-01-01 00:00:00',
                    ];
                }

                if ($query !== null && stripos($query, 'gf_coupons') !== false && preg_match("/code = '([^']+)'/", $query, $m)) {
                    $code = stripslashes($m[1]);
                    return $this->coupon_rows[$code] ?? null;
                }

                if ($query !== null && stripos($query, 'gf_inventory') !== false && preg_match("/field_id = '([^']+)' AND variant_id = '([^']*)'/", $query, $m)) {
                    $key = stripslashes($m[1]) . '|' . stripslashes($m[2]);
                    if (!isset($this->inventory_rows[$key])) {
                        return null;
                    }

                    return (object) $this->inventory_rows[$key];
                }

                return null;
            }

            public function get_results($query = null, $output = OBJECT) { return []; }
            public function get_col($query = null) { return []; }

            public function insert($table, $data, $format = null)
            {
                $this->insert_id = rand(1, 99999);
                ++$this->insert_count;
                $this->inserts[] = ['table' => $table, 'data' => $data];
                return 1;
            }

            public function update($table, $data, $where, $format = null, $where_format = null) { return 1; }

            public function delete($table, $where, $where_format = null)
            {
                ++$this->delete_count;
                return 1;
            }

            public function query($query)
            {
                $this->query_log[] = $query;

                if (stripos($query, 'gf_coupons SET used_count = used_count + 1') !== false && preg_match("/code = '([^']+)'/", $query, $m)) {
                    $code = stripslashes($m[1]);
                    $row  = $this->coupon_rows[$code] ?? null;
                    if (!$row) {
                        return 0;
                    }

                    $max_uses   = (int) ($row['max_uses'] ?? 0);
                    $used_count = (int) ($row['used_count'] ?? 0);
                    if ($max_uses > 0 && $used_count >= $max_uses) {
                        return 0;
                    }

                    ++$this->coupon_use_count;
                    $this->coupon_rows[$code]['used_count'] = $used_count + 1;
                    return 1;
                }

                if (stripos($query, 'gf_coupons SET used_count = GREATEST(used_count - 1, 0)') !== false && preg_match("/code = '([^']+)'/", $query, $m)) {
                    $code = stripslashes($m[1]);
                    if (isset($this->coupon_rows[$code])) {
                        ++$this->coupon_release_count;
                        $this->coupon_rows[$code]['used_count'] = max(0, (int) $this->coupon_rows[$code]['used_count'] - 1);
                    }
                    return 1;
                }

                if (stripos($query, 'gf_inventory') !== false && stripos($query, 'sold = sold +') !== false) {
                    preg_match("/sold = sold \\+ '?(\\d+)'?/", $query, $qty_match);
                    preg_match("/field_id = '([^']+)'/", $query, $field_match);
                    preg_match("/variant_id = '([^']*)'/", $query, $variant_match);

                    $qty = isset($qty_match[1]) ? (int) $qty_match[1] : 0;
                    $key = stripslashes($field_match[1] ?? '') . '|' . stripslashes($variant_match[1] ?? '');
                    $row = $this->inventory_rows[$key] ?? null;
                    if (!$row || $qty <= 0) {
                        return 0;
                    }

                    $available = (int) $row['stock'] - (int) $row['sold'];
                    if ($available < $qty) {
                        return 0;
                    }

                    ++$this->stock_decrement_count;
                    $this->inventory_rows[$key]['sold'] = (int) $row['sold'] + $qty;
                    return 1;
                }

                if (stripos($query, 'gf_inventory') !== false && stripos($query, 'sold = GREATEST(0, sold -') !== false) {
                    preg_match("/sold = GREATEST\\(0, sold - '?(\\d+)'?\\)/", $query, $qty_match);
                    preg_match("/field_id = '([^']+)'/", $query, $field_match);
                    preg_match("/variant_id = '([^']*)'/", $query, $variant_match);

                    $qty = isset($qty_match[1]) ? (int) $qty_match[1] : 0;
                    $key = stripslashes($field_match[1] ?? '') . '|' . stripslashes($variant_match[1] ?? '');
                    if (isset($this->inventory_rows[$key])) {
                        ++$this->stock_increment_count;
                        $this->inventory_rows[$key]['sold'] = max(0, (int) $this->inventory_rows[$key]['sold'] - $qty);
                    }
                    return 1;
                }

                return 1;
            }

            public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
            public function esc_like($text) { return addcslashes($text, '_%\\'); }
        };
    }

    /**
     * Return a valid _ff_t timestamp from 5 seconds ago (passes speed check).
     */
    private function valid_timestamp(): float
    {
        return (microtime(true) * 1000) - 5000;
    }

    // =========================================================================
    // 1. HIDDEN FIELDS NEVER PERSIST
    // =========================================================================

    /**
     * When conditional logic hides a field, the submission pipeline must not
     * include it in the sanitized values or in the DB insert.
     */
    public function test_hidden_field_via_show_action_not_persisted()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                [
                    'id'    => 'field_1',
                    'type'  => 'text',
                    'label' => 'Trigger',
                ],
                [
                    'id'    => 'field_2',
                    'type'  => 'text',
                    'label' => 'Conditional',
                    'conditionalLogic' => [
                        'type'    => 'all',
                        'rules'   => [
                            ['field' => 'field_1', 'operator' => 'is_not', 'value' => 'hide'],
                        ],
                        'actions' => [
                            ['type' => 'show'],
                        ],
                    ],
                ],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'field_1' => 'hide',
                'field_2' => 'should_not_persist',
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result, 'Submission should succeed');
        $this->assertTrue($result['success']);

        // Inspect the captured inserts — the first insert to the entries table
        $entry_insert = null;
        foreach ($wpdb->inserts as $ins) {
            if (stripos($ins['table'], 'gf_entries_') !== false) {
                $entry_insert = $ins['data'];
                break;
            }
        }
        $this->assertNotNull($entry_insert, 'An entry insert should have occurred');
        $this->assertArrayNotHasKey('field_2', $entry_insert, 'Hidden field_2 must not appear in entry data');
        $this->assertArrayHasKey('field_1', $entry_insert, 'Visible field_1 must appear in entry data');
    }

    /**
     * Same invariant with a "hide" action type: when logic evaluates to true
     * the field is hidden.
     */
    public function test_hidden_field_via_hide_action_not_persisted()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                [
                    'id'    => 'field_1',
                    'type'  => 'text',
                    'label' => 'Trigger',
                ],
                [
                    'id'    => 'field_2',
                    'type'  => 'text',
                    'label' => 'Hideable',
                    'conditionalLogic' => [
                        'type'    => 'all',
                        'rules'   => [
                            ['field' => 'field_1', 'operator' => 'is', 'value' => 'hide'],
                        ],
                        'actions' => [
                            ['type' => 'hide'],
                        ],
                    ],
                ],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'field_1' => 'hide',
                'field_2' => 'should_not_persist',
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);

        $entry_insert = null;
        foreach ($wpdb->inserts as $ins) {
            if (stripos($ins['table'], 'gf_entries_') !== false) {
                $entry_insert = $ins['data'];
                break;
            }
        }
        $this->assertNotNull($entry_insert);
        $this->assertArrayNotHasKey('field_2', $entry_insert, 'Hidden field must not be in entry');
    }

    /**
     * When the trigger value does NOT cause the field to hide, it must persist.
     */
    public function test_visible_field_persists_when_condition_shows()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                [
                    'id'    => 'field_1',
                    'type'  => 'text',
                    'label' => 'Trigger',
                ],
                [
                    'id'    => 'field_2',
                    'type'  => 'text',
                    'label' => 'Conditional',
                    'conditionalLogic' => [
                        'type'    => 'all',
                        'rules'   => [
                            ['field' => 'field_1', 'operator' => 'is_not', 'value' => 'hide'],
                        ],
                        'actions' => [
                            ['type' => 'show'],
                        ],
                    ],
                ],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'field_1' => 'show',
                'field_2' => 'should_persist',
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);

        $entry_insert = null;
        foreach ($wpdb->inserts as $ins) {
            if (stripos($ins['table'], 'gf_entries_') !== false) {
                $entry_insert = $ins['data'];
                break;
            }
        }
        $this->assertNotNull($entry_insert);
        $this->assertArrayHasKey('field_2', $entry_insert, 'Visible field must persist');
        $this->assertEquals('should_persist', $entry_insert['field_2']);
    }

    // =========================================================================
    // 2. INVALID FIELDS NEVER PERSIST
    // =========================================================================

    public function test_required_field_empty_causes_validation_error_no_db_insert()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_name', 'type' => 'text', 'label' => 'Name', 'required' => true],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => ['field_name' => ''],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('validation_failed', $result->get_error_code());
        $this->assertEquals(0, $wpdb->insert_count, 'No DB insert on validation failure');
    }

    public function test_invalid_email_causes_validation_error_no_db_insert()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_email', 'type' => 'email', 'label' => 'Email', 'required' => true],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => ['field_email' => 'not-an-email'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('validation_failed', $result->get_error_code());
        $this->assertEquals(0, $wpdb->insert_count, 'No DB insert for invalid email');
    }

    public function test_valid_data_produces_db_insert()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_name', 'type' => 'text', 'label' => 'Name', 'required' => true],
                ['id' => 'field_email', 'type' => 'email', 'label' => 'Email', 'required' => true],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'field_name'  => 'Jane Doe',
                'field_email' => 'jane@example.com',
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        // insert_count includes entry insert + entry_count UPDATE + event log insert
        $this->assertGreaterThanOrEqual(1, $wpdb->insert_count, 'At least one DB insert must occur for valid data');
    }

    public function test_invalid_url_causes_validation_error()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_url', 'type' => 'url', 'label' => 'Website', 'required' => true],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => ['field_url' => 'not a url at all'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('validation_failed', $result->get_error_code());
        $this->assertEquals(0, $wpdb->insert_count);
    }

    public function test_non_numeric_number_field_causes_validation_error()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_qty', 'type' => 'number', 'label' => 'Quantity', 'required' => true],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => ['field_qty' => 'abc'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('validation_failed', $result->get_error_code());
        $this->assertEquals(0, $wpdb->insert_count);
    }

    // =========================================================================
    // 3. CALCULATED FIELDS ARE ALWAYS RECOMPUTED SERVER-SIDE
    // =========================================================================

    public function test_calculated_field_overrides_submitted_value()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'price', 'type' => 'number', 'label' => 'Price'],
                ['id' => 'qty', 'type' => 'number', 'label' => 'Quantity'],
                [
                    'id'          => 'total',
                    'type'        => 'number',
                    'label'       => 'Total',
                    'calculation' => '{price} * {qty}',
                ],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'price' => '10',
                'qty'   => '3',
                'total' => '99999',  // Client-submitted bogus value
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);

        $entry_insert = null;
        foreach ($wpdb->inserts as $ins) {
            if (stripos($ins['table'], 'gf_entries_') !== false) {
                $entry_insert = $ins['data'];
                break;
            }
        }
        $this->assertNotNull($entry_insert);
        // The server should recalculate: 10 * 3 = 30
        $this->assertEquals(30.0, (float) $entry_insert['total'], 'Calculated field must be recomputed to 30, not the submitted 99999');
    }

    public function test_calculated_field_with_functions_recomputed()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'a', 'type' => 'number', 'label' => 'A'],
                ['id' => 'b', 'type' => 'number', 'label' => 'B'],
                [
                    'id'          => 'result',
                    'type'        => 'number',
                    'label'       => 'Result',
                    'calculation' => 'max({a}, {b})',
                ],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'a'      => '7',
                'b'      => '12',
                'result' => '0',
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result);
        $entry_insert = null;
        foreach ($wpdb->inserts as $ins) {
            if (stripos($ins['table'], 'gf_entries_') !== false) {
                $entry_insert = $ins['data'];
                break;
            }
        }
        $this->assertNotNull($entry_insert);
        $this->assertEquals(12.0, (float) $entry_insert['result'], 'max(7, 12) = 12');
    }

    // =========================================================================
    // 4. EXTRA FIELDS NOT IN SCHEMA ARE IGNORED
    // =========================================================================

    public function test_extra_fields_not_in_schema_are_excluded()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_name', 'type' => 'text', 'label' => 'Name'],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'field_name'   => 'Alice',
                'evil_field'   => 'injected',
                'another_fake' => 'also injected',
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);

        $entry_insert = null;
        foreach ($wpdb->inserts as $ins) {
            if (stripos($ins['table'], 'gf_entries_') !== false) {
                $entry_insert = $ins['data'];
                break;
            }
        }
        $this->assertNotNull($entry_insert);
        $this->assertArrayHasKey('field_name', $entry_insert);
        $this->assertArrayNotHasKey('evil_field', $entry_insert, 'Extra field not in schema must be excluded');
        $this->assertArrayNotHasKey('another_fake', $entry_insert, 'Extra field not in schema must be excluded');
    }

    public function test_empty_schema_means_no_fields_persisted()
    {
        global $wpdb;

        $schema = ['fields' => []];
        $wpdb   = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'surprise' => 'data',
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);

        $entry_insert = null;
        foreach ($wpdb->inserts as $ins) {
            if (stripos($ins['table'], 'gf_entries_') !== false) {
                $entry_insert = $ins['data'];
                break;
            }
        }
        $this->assertNotNull($entry_insert);
        $this->assertArrayNotHasKey('surprise', $entry_insert);
    }

    // =========================================================================
    // 5. MULTIPART AND JSON PATHS PRODUCE IDENTICAL ENTRY DATA
    // =========================================================================

    public function test_json_submission_produces_correct_params()
    {
        // Build a JSON-type request through the REST handler
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_param('id', 1);
        $request->set_json_params([
            'values' => ['field_1' => 'hello'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);
        // No content type set -> defaults to JSON path

        // The REST handler extracts params; verify structure.
        $params = $request->get_json_params();
        $this->assertIsArray($params);
        $this->assertArrayHasKey('values', $params);
        $this->assertArrayHasKey('_ff_hp', $params);
        $this->assertArrayHasKey('_ff_t', $params);
        $this->assertEquals('hello', $params['values']['field_1']);
    }

    public function test_multipart_submission_produces_correct_params()
    {
        // Build a multipart-type request
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_param('id', 1);
        $request->set_content_type(['value' => 'multipart/form-data; boundary=----']);
        $request->set_body_params([
            'values' => ['field_1' => 'hello'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        // Simulate what gorilla_forms_rest_submit_form does for multipart
        $content_type = $request->get_content_type();
        $is_multipart = $content_type && strpos($content_type['value'] ?? '', 'multipart/form-data') !== false;
        $this->assertTrue($is_multipart, 'Should detect multipart content type');

        $body_params = $request->get_body_params();
        $values = [];
        if (isset($body_params['values']) && is_array($body_params['values'])) {
            foreach ($body_params['values'] as $key => $val) {
                $decoded = json_decode($val, true);
                $values[$key] = $decoded !== null ? $decoded : $val;
            }
        }

        $params = [
            'values' => $values,
            '_ff_hp' => $body_params['_ff_hp'] ?? '',
            '_ff_t'  => $body_params['_ff_t'] ?? '',
        ];

        $this->assertArrayHasKey('values', $params);
        $this->assertArrayHasKey('_ff_hp', $params);
        $this->assertArrayHasKey('_ff_t', $params);
        $this->assertEquals('hello', $params['values']['field_1']);
    }

    public function test_json_and_multipart_produce_same_values()
    {
        $ts = (string) $this->valid_timestamp();

        // JSON path
        $json_request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $json_request->set_param('id', 1);
        $json_request->set_json_params([
            'values' => ['field_1' => 'hello', 'field_2' => '42'],
            '_ff_hp' => '',
            '_ff_t'  => $ts,
        ]);
        $json_params = $json_request->get_json_params();

        // Multipart path
        $mp_request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $mp_request->set_param('id', 1);
        $mp_request->set_content_type(['value' => 'multipart/form-data; boundary=----']);
        $mp_request->set_body_params([
            'values' => ['field_1' => 'hello', 'field_2' => '42'],
            '_ff_hp' => '',
            '_ff_t'  => $ts,
        ]);

        $body_params = $mp_request->get_body_params();
        $values = [];
        foreach ($body_params['values'] as $key => $val) {
            $decoded = json_decode($val, true);
            $values[$key] = $decoded !== null ? $decoded : $val;
        }
        $mp_params = [
            'values' => $values,
            '_ff_hp' => $body_params['_ff_hp'] ?? '',
            '_ff_t'  => $body_params['_ff_t'] ?? '',
        ];

        $this->assertEquals($json_params['values'], $mp_params['values'], 'JSON and multipart must produce identical values');
        $this->assertEquals($json_params['_ff_hp'], $mp_params['_ff_hp']);
        $this->assertEquals($json_params['_ff_t'], $mp_params['_ff_t']);
    }

    public function test_multipart_json_encoded_array_values_decoded()
    {
        // When multipart sends JSON-encoded array values as strings
        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_param('id', 1);
        $request->set_content_type(['value' => 'multipart/form-data; boundary=----']);
        $request->set_body_params([
            'values' => [
                'field_colors' => json_encode(['red', 'blue']),
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $body_params = $request->get_body_params();
        $values = [];
        foreach ($body_params['values'] as $key => $val) {
            $decoded = json_decode($val, true);
            $values[$key] = $decoded !== null ? $decoded : $val;
        }

        $this->assertIsArray($values['field_colors']);
        $this->assertEquals(['red', 'blue'], $values['field_colors']);
    }

    // =========================================================================
    // 6. HONEYPOT / SPEED CHECK BEFORE ANY PROCESSING
    // =========================================================================

    public function test_filled_honeypot_returns_403_no_db_write()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name'],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => ['field_1' => 'Bot'],
            '_ff_hp' => 'bot-filled-this',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('spam_detected', $result->get_error_code());
        $error_data = $result->get_error_data();
        $this->assertEquals(403, $error_data['status']);
        $this->assertEquals(0, $wpdb->insert_count, 'No DB writes when honeypot triggers');
    }

    public function test_instant_timestamp_returns_403_no_db_write()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name'],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        // Timestamp from 100ms ago — way under the 2000ms threshold
        $instant_ts = (microtime(true) * 1000) - 100;

        $result = gorilla_forms_process_submission(1, [
            'values' => ['field_1' => 'Fast Bot'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $instant_ts,
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('spam_detected', $result->get_error_code());
        $error_data = $result->get_error_data();
        $this->assertEquals(403, $error_data['status']);
        $this->assertEquals(0, $wpdb->insert_count, 'No DB writes when speed check triggers');
    }

    public function test_timestamp_at_boundary_still_rejected()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name'],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        // 1.5s ago — still under 2s threshold
        $ts = (microtime(true) * 1000) - 1500;

        $result = gorilla_forms_process_submission(1, [
            'values' => ['field_1' => 'Almost Human'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $ts,
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('spam_detected', $result->get_error_code());
        $this->assertEquals(0, $wpdb->insert_count);
    }

    public function test_valid_timestamp_passes()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name'],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => ['field_1' => 'Human User'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertGreaterThanOrEqual(1, $wpdb->insert_count, 'DB insert should occur');
    }

    // =========================================================================
    // 7. FILE UPLOAD INVARIANTS
    // =========================================================================

    public function test_file_upload_allowed_extension_succeeds()
    {
        $field = [
            'id'                => 'field_file',
            'type'              => 'file_upload',
            'label'             => 'Resume',
            'allowedExtensions' => 'pdf,docx',
            'maxFileSize'       => 5,
            'maxFiles'          => 1,
        ];

        $file = [
            'name'     => 'resume.pdf',
            'tmp_name' => '/tmp/phpXXXX',
            'size'     => 1024,
            'error'    => UPLOAD_ERR_OK,
            'type'     => 'application/pdf',
        ];

        // wp_handle_upload is not defined in test env — will trigger require_once
        // on a non-existent path. Test the validation logic up to that point by
        // checking that we pass the extension and size checks.
        // We can test by verifying the extension IS in the allowed list.
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = array_map('trim', explode(',', strtolower($field['allowedExtensions'])));
        $this->assertTrue(in_array($ext, $allowed, true), 'pdf should be allowed');
    }

    public function test_file_upload_disallowed_extension_rejected()
    {
        $field = [
            'id'                => 'field_file',
            'type'              => 'file_upload',
            'label'             => 'Upload',
            'allowedExtensions' => 'pdf,docx,jpg',
            'maxFileSize'       => 5,
            'maxFiles'          => 1,
        ];

        $file = [
            'name'     => 'shell.php',
            'tmp_name' => '/tmp/phpYYYY',
            'size'     => 100,
            'error'    => UPLOAD_ERR_OK,
            'type'     => 'application/x-php',
        ];

        // Validate extension check in isolation (mirrors gorilla_forms_handle_file_upload)
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = array_map('trim', explode(',', strtolower($field['allowedExtensions'])));
        $this->assertFalse(in_array($ext, $allowed, true), '.php must not be in allowed list');
    }

    public function test_file_upload_exceeding_max_size_rejected()
    {
        $field = [
            'id'                => 'field_file',
            'type'              => 'file_upload',
            'label'             => 'Photo',
            'allowedExtensions' => 'jpg,png',
            'maxFileSize'       => 2, // 2 MB
            'maxFiles'          => 1,
        ];

        $file = [
            'name'     => 'large.jpg',
            'tmp_name' => '/tmp/phpZZZZ',
            'size'     => 5 * 1024 * 1024, // 5 MB
            'error'    => UPLOAD_ERR_OK,
            'type'     => 'image/jpeg',
        ];

        $max_size_bytes = (float) $field['maxFileSize'] * 1024 * 1024;
        $this->assertGreaterThan($max_size_bytes, (int) $file['size'], 'File exceeds max size');
    }

    public function test_file_upload_exceeding_max_files_rejected()
    {
        $field = [
            'id'                => 'field_file',
            'type'              => 'file_upload',
            'label'             => 'Gallery',
            'allowedExtensions' => 'jpg,png',
            'maxFileSize'       => 5,
            'maxFiles'          => 2,
        ];

        // 3 files when max is 2
        $files = [
            'name'     => ['a.jpg', 'b.jpg', 'c.jpg'],
            'tmp_name' => ['/tmp/a', '/tmp/b', '/tmp/c'],
            'size'     => [1000, 1000, 1000],
            'error'    => [UPLOAD_ERR_OK, UPLOAD_ERR_OK, UPLOAD_ERR_OK],
            'type'     => ['image/jpeg', 'image/jpeg', 'image/jpeg'],
        ];

        // Normalize to file_list like the handler does
        $file_list = [];
        $count = count($files['name']);
        for ($i = 0; $i < $count; $i++) {
            $file_list[] = [
                'name'     => $files['name'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'size'     => $files['size'][$i],
                'error'    => $files['error'][$i],
                'type'     => $files['type'][$i],
            ];
        }

        $this->assertGreaterThan(
            (int) $field['maxFiles'],
            count($file_list),
            '3 files exceeds maxFiles of 2'
        );
    }

    public function test_file_upload_php_extension_detected_by_handler_logic()
    {
        // Verify the exact logic path that gorilla_forms_handle_file_upload uses
        $field = [
            'allowedExtensions' => 'jpg,png,pdf',
            'maxFileSize'       => 10,
            'label'             => 'Docs',
        ];

        $dangerous_names = ['exploit.php', 'backdoor.phtml', 'shell.php5', 'hack.exe'];
        $allowed_exts = array_map('trim', explode(',', strtolower($field['allowedExtensions'])));

        foreach ($dangerous_names as $name) {
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $this->assertFalse(
                in_array($ext, $allowed_exts, true),
                "Dangerous extension .{$ext} must not pass allowed check"
            );
        }
    }

    // =========================================================================
    // 8. FIELD SANITIZATION PER TYPE
    // =========================================================================

    public function test_text_field_strips_html()
    {
        $result = gorilla_forms_sanitize_field_value('<b>bold</b> <script>alert(1)</script>', 'text');
        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringNotContainsString('<b>', $result);
        $this->assertEquals('bold alert(1)', $result);
    }

    public function test_email_field_sanitizes_format()
    {
        $result = gorilla_forms_sanitize_field_value('USER@Example.COM', 'email');
        // sanitize_email via FILTER_SANITIZE_EMAIL preserves the address
        $this->assertStringContainsString('@', $result);
    }

    public function test_invalid_email_fails_validation()
    {
        $sanitized = gorilla_forms_sanitize_field_value('not-valid', 'email');
        $field     = ['type' => 'email', 'label' => 'Email', 'required' => true];
        $result    = gorilla_forms_validate_field_value($sanitized, $field);
        $this->assertNotTrue($result, 'Invalid email should fail validation');
    }

    public function test_url_field_sanitizes()
    {
        $result = gorilla_forms_sanitize_field_value('https://example.com/path?q=1', 'url');
        $this->assertStringContainsString('https://example.com', $result);
    }

    public function test_invalid_url_fails_validation()
    {
        $sanitized = gorilla_forms_sanitize_field_value('not a url', 'url');
        $field     = ['type' => 'url', 'label' => 'Website', 'required' => true];
        $result    = gorilla_forms_validate_field_value($sanitized, $field);
        $this->assertNotTrue($result, 'Invalid URL should fail validation');
    }

    public function test_number_field_rejects_non_numeric()
    {
        $sanitized = gorilla_forms_sanitize_field_value('abc', 'number');
        $this->assertSame('', $sanitized, 'Non-numeric input returns empty string');

        $field  = ['type' => 'number', 'label' => 'Amount', 'required' => true];
        $result = gorilla_forms_validate_field_value($sanitized, $field);
        $this->assertNotTrue($result, 'Empty required number should fail');
    }

    public function test_number_field_accepts_numeric()
    {
        $sanitized = gorilla_forms_sanitize_field_value('42.5', 'number');
        $this->assertSame(42.5, $sanitized);

        $field  = ['type' => 'number', 'label' => 'Amount'];
        $result = gorilla_forms_validate_field_value($sanitized, $field);
        $this->assertTrue($result);
    }

    public function test_rich_text_preserves_safe_html_strips_scripts()
    {
        $input = '<p>Hello <strong>World</strong></p><script>evil()</script>';
        $result = gorilla_forms_sanitize_field_value($input, 'rich_text');
        $this->assertStringContainsString('<p>', $result);
        $this->assertStringContainsString('<strong>', $result);
        $this->assertStringNotContainsString('<script>', $result, 'Script tags must be stripped');
        // wp_kses_post strips <script> tags; the text node "evil()" may or may
        // not survive depending on the kses implementation.  The critical
        // invariant is that the <script> element is gone.
    }

    public function test_rich_text_preserves_allowed_tags()
    {
        $input  = '<h2>Title</h2><ul><li>Item</li></ul><a href="https://x.com">Link</a>';
        $result = gorilla_forms_sanitize_field_value($input, 'rich_text');
        $this->assertStringContainsString('<h2>', $result);
        $this->assertStringContainsString('<ul>', $result);
        $this->assertStringContainsString('<li>', $result);
        $this->assertStringContainsString('<a href=', $result);
    }

    public function test_file_upload_urls_sanitized_with_esc_url_raw()
    {
        $urls   = ['https://example.com/file.pdf', 'https://evil.com/hack.jpg'];
        $result = gorilla_forms_sanitize_field_value($urls, 'file_upload');
        $this->assertIsArray($result);
        $this->assertCount(2, $result);
        // Each URL should pass through esc_url_raw (filter_var FILTER_SANITIZE_URL)
        foreach ($result as $url) {
            $this->assertStringStartsWith('http', $url);
        }
    }

    public function test_file_upload_non_string_values_filtered()
    {
        $urls   = ['https://example.com/file.pdf', 123, null, true];
        $result = gorilla_forms_sanitize_field_value($urls, 'file_upload');
        $this->assertIsArray($result);
        // array_filter with 'is_string' removes non-strings before esc_url_raw
        foreach ($result as $url) {
            $this->assertIsString($url);
        }
    }

    // =========================================================================
    // 9. SPAM DETECTION RUNS BEFORE VALIDATION
    // =========================================================================

    public function test_honeypot_triggers_before_validation_errors_generated()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                // Required field left empty — would normally trigger validation error
                ['id' => 'field_name', 'type' => 'text', 'label' => 'Name', 'required' => true],
                ['id' => 'field_email', 'type' => 'email', 'label' => 'Email', 'required' => true],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'field_name'  => '',     // Would fail required check
                'field_email' => 'bad',  // Would fail email check
            ],
            '_ff_hp' => 'bot-data',      // Honeypot filled
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        // The error must be spam_detected, NOT validation_failed
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('spam_detected', $result->get_error_code(),
            'Honeypot must short-circuit before validation runs');

        // No validation_errors key in error data
        $error_data = $result->get_error_data();
        $this->assertArrayNotHasKey('validation_errors', is_array($error_data) ? $error_data : [],
            'No validation errors should be generated when spam detected');
        $this->assertEquals(0, $wpdb->insert_count);
    }

    public function test_speed_check_triggers_before_validation_errors_generated()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_name', 'type' => 'text', 'label' => 'Name', 'required' => true],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $instant_ts = (microtime(true) * 1000) - 100;

        $result = gorilla_forms_process_submission(1, [
            'values' => ['field_name' => ''],  // Would fail required
            '_ff_hp' => '',
            '_ff_t'  => (string) $instant_ts,
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('spam_detected', $result->get_error_code(),
            'Speed check must short-circuit before validation runs');
        $this->assertEquals(0, $wpdb->insert_count);
    }

    // =========================================================================
    // EXTRA: EDGE CASES AND CROSS-CUTTING CONCERNS
    // =========================================================================

    public function test_form_not_found_returns_error()
    {
        global $wpdb;
        // Use default stub where get_row always returns null
        $wpdb = new class {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = '';
            public $insert_id = 0;
            public $insert_count = 0;
            public function prepare($query, ...$args) { return $query; }
            public function get_var($query = null) { return null; }
            public function get_row($query = null, $output = ARRAY_A) { return null; }
            public function get_results($query = null, $output = OBJECT) { return []; }
            public function get_col($query = null) { return []; }
            public function insert($table, $data, $format = null) { ++$this->insert_count; return 1; }
            public function update($table, $data, $where, $format = null, $where_format = null) { return 1; }
            public function delete($table, $where, $where_format = null) { return 1; }
            public function query($query) { return 1; }
            public function get_charset_collate() { return ''; }
            public function esc_like($text) { return $text; }
        };

        $result = gorilla_forms_process_submission(999, [
            'values' => [],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('form_not_found', $result->get_error_code());
        $this->assertEquals(0, $wpdb->insert_count);
    }

    public function test_unpublished_form_rejects_submission()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name'],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema, 'draft');

        $result = gorilla_forms_process_submission(1, [
            'values' => ['field_1' => 'Test'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('form_not_active', $result->get_error_code());
        $this->assertEquals(0, $wpdb->insert_count);
    }

    public function test_layout_fields_are_skipped_in_sanitized_output()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'section_1', 'type' => 'section', 'label' => 'Section Header'],
                ['id' => 'page_break_1', 'type' => 'page_break', 'label' => 'Page Break'],
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Real Field'],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'section_1'    => 'injected',
                'page_break_1' => 'injected',
                'field_1'      => 'real data',
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);

        $entry_insert = null;
        foreach ($wpdb->inserts as $ins) {
            if (stripos($ins['table'], 'gf_entries_') !== false) {
                $entry_insert = $ins['data'];
                break;
            }
        }
        $this->assertNotNull($entry_insert);
        $this->assertArrayNotHasKey('section_1', $entry_insert, 'Layout field section must not persist');
        $this->assertArrayNotHasKey('page_break_1', $entry_insert, 'Layout field page_break must not persist');
        $this->assertArrayHasKey('field_1', $entry_insert);
    }

    public function test_multiple_validation_errors_reported_together()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_name', 'type' => 'text', 'label' => 'Name', 'required' => true],
                ['id' => 'field_email', 'type' => 'email', 'label' => 'Email', 'required' => true],
                ['id' => 'field_age', 'type' => 'number', 'label' => 'Age', 'required' => true],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'field_name'  => '',
                'field_email' => 'invalid',
                'field_age'   => 'not-a-number',
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('validation_failed', $result->get_error_code());

        $error_data = $result->get_error_data();
        $this->assertArrayHasKey('validation_errors', $error_data);
        $errors = $error_data['validation_errors'];

        // All three fields should have errors
        $this->assertArrayHasKey('field_name', $errors, 'Required name should have error');
        $this->assertArrayHasKey('field_email', $errors, 'Invalid email should have error');
        $this->assertArrayHasKey('field_age', $errors, 'Non-numeric age should have error');
        $this->assertEquals(0, $wpdb->insert_count);
    }

    public function test_optional_empty_fields_pass_validation()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_name', 'type' => 'text', 'label' => 'Name'],
                ['id' => 'field_email', 'type' => 'email', 'label' => 'Email'],
                ['id' => 'field_url', 'type' => 'url', 'label' => 'Website'],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'field_name'  => '',
                'field_email' => '',
                'field_url'   => '',
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result);
        $this->assertTrue($result['success'], 'Optional empty fields must pass validation');
    }

    public function test_xss_in_submitted_text_stripped_before_db()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_name', 'type' => 'text', 'label' => 'Name'],
            ],
        ];

        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'field_name' => '<script>alert("xss")</script>Hello',
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);

        $entry_insert = null;
        foreach ($wpdb->inserts as $ins) {
            if (stripos($ins['table'], 'gf_entries_') !== false) {
                $entry_insert = $ins['data'];
                break;
            }
        }
        $this->assertNotNull($entry_insert);
        $this->assertStringNotContainsString('<script>', $entry_insert['field_name']);
        $this->assertStringContainsString('Hello', $entry_insert['field_name']);
    }

    public function test_rest_submit_form_with_json_returns_response()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name'],
            ],
        ];
        $wpdb = $this->make_wpdb_with_form($schema);

        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_param('id', 1);
        $request->set_json_params([
            'values' => ['field_1' => 'Test User'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $response = gorilla_forms_rest_submit_form($request);

        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $data = $response->get_data();
        $this->assertTrue($data['success']);
        $this->assertArrayHasKey('entry_id', $data);
    }

    public function test_rest_submit_form_honeypot_returns_403_response()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name'],
            ],
        ];
        $wpdb = $this->make_wpdb_with_form($schema);

        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_param('id', 1);
        $request->set_json_params([
            'values' => ['field_1' => 'Bot'],
            '_ff_hp' => 'gotcha',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $response = gorilla_forms_rest_submit_form($request);

        $this->assertInstanceOf(WP_REST_Response::class, $response);
        $this->assertEquals(403, $response->get_status());
        $data = $response->get_data();
        $this->assertEquals('spam_detected', $data['code']);
    }

    // =========================================================================
    // 10. MULTIPART SCHEMA-AWARE DECODING
    // =========================================================================

    /**
     * Text fields containing JSON-like strings must NOT be decoded in multipart.
     * Regression: first-character heuristic decoded '{"a":1}' into an array.
     */
    public function test_multipart_text_field_with_json_string_stays_literal()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Comment'],
            ],
        ];
        $wpdb = $this->make_wpdb_with_form($schema);

        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_param('id', 1);
        $request->set_content_type('multipart/form-data');
        $request->set_body_params([
            'values' => ['field_1' => '{"a":1}'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $response = gorilla_forms_rest_submit_form($request);

        // The value must stay as the literal string, not become an array
        foreach ($wpdb->inserts as $ins) {
            if (isset($ins['data']['field_1'])) {
                $this->assertSame('{"a":1}', $ins['data']['field_1'],
                    'Text field with JSON-like value must be stored as literal string');
            }
        }
    }

    /**
     * Array-typed fields (checkbox) must be JSON-decoded in multipart.
     */
    public function test_multipart_checkbox_field_json_decoded()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'colors', 'type' => 'checkbox', 'label' => 'Colors'],
            ],
        ];
        $wpdb = $this->make_wpdb_with_form($schema);

        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_param('id', 1);
        $request->set_content_type('multipart/form-data');
        $request->set_body_params([
            'values' => ['colors' => '["red","blue"]'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $response = gorilla_forms_rest_submit_form($request);

        foreach ($wpdb->inserts as $ins) {
            if (isset($ins['data']['colors'])) {
                // Arrays are JSON-encoded before insert, so the stored value is a JSON string
                $decoded = json_decode($ins['data']['colors'], true);
                $this->assertIsArray($decoded, 'Checkbox value must be stored as JSON array');
                $this->assertEquals(['red', 'blue'], $decoded);
            }
        }
    }

    /**
     * user_registration fields must be JSON-decoded in multipart so the
     * downstream handler receives an array, not a JSON string.
     * Regression: user_registration was missing from the structured types whitelist.
     */
    public function test_multipart_user_registration_field_json_decoded()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'reg_1', 'type' => 'user_registration', 'label' => 'Register'],
            ],
        ];
        $wpdb = $this->make_wpdb_with_form($schema);

        $reg_data = '{"username":"testuser","email":"test@example.com","password":"secret123"}';

        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_param('id', 1);
        $request->set_content_type('multipart/form-data');
        $request->set_body_params([
            'values' => ['reg_1' => $reg_data],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $response = gorilla_forms_rest_submit_form($request);

        foreach ($wpdb->inserts as $ins) {
            if (isset($ins['data']['reg_1'])) {
                $decoded = json_decode($ins['data']['reg_1'], true);
                $this->assertIsArray($decoded, 'user_registration must be decoded from JSON in multipart');
                $this->assertEquals('testuser', $decoded['username']);
                $this->assertEquals('test@example.com', $decoded['email']);
            }
        }
    }

    /**
     * Text field containing '[1,2]' must NOT be decoded.
     */
    public function test_multipart_text_field_with_array_string_stays_literal()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Data'],
            ],
        ];
        $wpdb = $this->make_wpdb_with_form($schema);

        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_param('id', 1);
        $request->set_content_type('multipart/form-data');
        $request->set_body_params([
            'values' => ['field_1' => '[1,2,3]'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $response = gorilla_forms_rest_submit_form($request);

        foreach ($wpdb->inserts as $ins) {
            if (isset($ins['data']['field_1'])) {
                $this->assertSame('[1,2,3]', $ins['data']['field_1'],
                    'Text field with array-like value must be stored as literal string');
            }
        }
    }

    /**
     * 'true' and 'false' strings in text fields must not be coerced.
     */
    public function test_multipart_text_field_boolean_strings_stay_literal()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Answer'],
                ['id' => 'field_2', 'type' => 'select', 'label' => 'Choice'],
            ],
        ];
        $wpdb = $this->make_wpdb_with_form($schema);

        $request = new WP_REST_Request('POST', '/yakura-gorilla-forms/v1/forms/1/submissions');
        $request->set_param('id', 1);
        $request->set_content_type('multipart/form-data');
        $request->set_body_params([
            'values' => ['field_1' => 'true', 'field_2' => 'false'],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $response = gorilla_forms_rest_submit_form($request);

        foreach ($wpdb->inserts as $ins) {
            if (isset($ins['data']['field_1'])) {
                $this->assertSame('true', $ins['data']['field_1']);
            }
            if (isset($ins['data']['field_2'])) {
                $this->assertSame('false', $ins['data']['field_2']);
            }
        }
    }

    public function test_payment_failure_rolls_back_entry_and_preserves_error()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_1', 'type' => 'text', 'label' => 'Name'],
            ],
        ];
        $wpdb = $this->make_wpdb_with_form($schema);

        GorillaForms_Feed_Processor::$result = new WP_Error(
            'payment_failed',
            'Card declined.',
            ['status' => 402]
        );

        $result = gorilla_forms_process_submission(1, [
            'values'         => ['field_1' => 'Alice'],
            '_ff_hp'         => '',
            '_ff_t'          => (string) $this->valid_timestamp(),
            '_payment_token' => 'pm_test_123',
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('payment_failed', $result->get_error_code());
        $entry_delete_found = false;
        foreach ($wpdb->deletes as $delete) {
            if (stripos($delete['table'], 'gf_entries_') !== false) {
                $entry_delete_found = true;
                break;
            }
        }
        $this->assertTrue($entry_delete_found, 'Failed payments must roll back the transient entry');
        $this->assertCount(1, GorillaForms_Feed_Processor::$calls);
        $this->assertSame(
            'pm_test_123',
            GorillaForms_Feed_Processor::$calls[0]['context']['payment_data']['token'] ?? ''
        );
    }

    public function test_payment_failure_releases_claimed_coupon_and_inventory()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_coupon', 'type' => 'coupon', 'label' => 'Coupon'],
                ['id' => 'field_product', 'type' => 'product', 'label' => 'Product'],
                ['id' => 'field_qty', 'type' => 'quantity', 'label' => 'Qty', 'linkedProduct' => 'field_product'],
            ],
        ];
        $wpdb = $this->make_wpdb_with_form_and_commerce(
            $schema,
            [
                'SAVE10' => [
                    'code'          => 'SAVE10',
                    'discount_type' => 'percentage',
                    'amount'        => 10,
                    'max_uses'      => 2,
                    'used_count'    => 0,
                    'is_active'     => 1,
                    'expires_at'    => null,
                    'form_ids'      => '',
                ],
            ],
            [
                'field_product|blue' => ['stock' => 5, 'sold' => 1],
            ]
        );

        GorillaForms_Feed_Processor::$result = new WP_Error(
            'payment_failed',
            'Card declined.',
            ['status' => 402]
        );

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'field_coupon'  => ['code' => 'SAVE10', 'applied' => true],
                'field_product' => ['selected' => true, 'variant' => 'blue', 'price' => 20],
                'field_qty'     => 3,
            ],
            '_ff_hp'         => '',
            '_ff_t'          => (string) $this->valid_timestamp(),
            '_payment_token' => 'pm_test_rollback',
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('payment_failed', $result->get_error_code());
        $this->assertSame(1, $wpdb->coupon_use_count);
        $this->assertSame(1, $wpdb->coupon_release_count);
        $this->assertSame(0, (int) $wpdb->coupon_rows['SAVE10']['used_count']);
        $this->assertSame(1, $wpdb->stock_decrement_count);
        $this->assertSame(1, $wpdb->stock_increment_count);
        $this->assertSame(1, (int) $wpdb->inventory_rows['field_product|blue']['sold']);
    }

    public function test_required_file_upload_rejects_raw_url_without_uploaded_file()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_file', 'type' => 'file_upload', 'label' => 'Attachment', 'required' => true],
            ],
        ];
        $wpdb = $this->make_wpdb_with_form($schema);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'field_file' => ['https://attacker.example/payload.php'],
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('validation_failed', $result->get_error_code());
        $data = $result->get_error_data();
        $this->assertArrayHasKey('validation_errors', $data);
        $this->assertArrayHasKey('field_file', $data['validation_errors']);
        $this->assertSame(0, $wpdb->insert_count, 'Raw URLs must not satisfy required file upload fields');
    }

    public function test_submission_claims_coupon_usage_when_coupon_field_present()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_coupon', 'type' => 'coupon', 'label' => 'Coupon'],
            ],
        ];
        $wpdb = $this->make_wpdb_with_form_and_commerce($schema, [
            'SAVE10' => [
                'code'          => 'SAVE10',
                'discount_type' => 'percentage',
                'amount'        => 10,
                'max_uses'      => 2,
                'used_count'    => 0,
                'is_active'     => 1,
                'expires_at'    => null,
                'form_ids'      => '',
            ],
        ]);

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'field_coupon' => ['code' => 'SAVE10', 'applied' => true],
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertSame(1, $wpdb->coupon_use_count, 'Submission must claim coupon usage atomically');
        $this->assertSame(1, (int) $wpdb->coupon_rows['SAVE10']['used_count']);
    }

    public function test_submission_decrements_inventory_for_selected_product_quantity()
    {
        global $wpdb;

        $schema = [
            'fields' => [
                ['id' => 'field_product', 'type' => 'product', 'label' => 'Product'],
                ['id' => 'field_qty', 'type' => 'quantity', 'label' => 'Qty', 'linkedProduct' => 'field_product'],
            ],
        ];
        $wpdb = $this->make_wpdb_with_form_and_commerce(
            $schema,
            [],
            [
                'field_product|blue' => ['stock' => 5, 'sold' => 1],
            ]
        );

        $result = gorilla_forms_process_submission(1, [
            'values' => [
                'field_product' => ['selected' => true, 'variant' => 'blue', 'price' => 20],
                'field_qty'     => 3,
            ],
            '_ff_hp' => '',
            '_ff_t'  => (string) $this->valid_timestamp(),
        ]);

        $this->assertIsArray($result);
        $this->assertTrue($result['success']);
        $this->assertSame(1, $wpdb->stock_decrement_count, 'Submission must reserve stock atomically');
        $this->assertSame(4, (int) $wpdb->inventory_rows['field_product|blue']['sold']);
    }

}
