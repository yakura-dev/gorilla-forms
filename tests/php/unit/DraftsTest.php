<?php
/**
 * Tests for includes/drafts.php
 */
class DraftsTest extends Plugin_Unit_TestCase
{
    // ─── SAVE DRAFT ────────────────────────────────────────────────

    public function test_save_draft_returns_token_and_url()
    {
        $result = gorilla_forms_save_draft(1, [
            'values'       => ['field_1' => 'hello'],
            'current_page' => 1,
            'email'        => 'user@test.com',
        ]);
        $this->assertIsArray($result);
        $this->assertArrayHasKey('token', $result);
        $this->assertArrayHasKey('resume_url', $result);
        $this->assertNotEmpty($result['token']);
    }

    public function test_save_draft_generates_unique_tokens()
    {
        $r1 = gorilla_forms_save_draft(1, ['values' => []]);
        $r2 = gorilla_forms_save_draft(1, ['values' => []]);
        $this->assertNotEquals($r1['token'], $r2['token']);
    }

    public function test_save_draft_returns_error_when_insert_fails()
    {
        global $wpdb;

        $original = $GLOBALS['_original_wpdb'];
        $wpdb     = new class($original) {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = 'insert failed';
            public $insert_id = 0;
            private $original;

            public function __construct($original)
            {
                $this->original = $original;
            }

            public function prepare($query, ...$args)
            {
                return $this->original->prepare($query, ...$args);
            }

            public function get_row($query = null, $output = OBJECT)
            {
                return null;
            }

            public function insert($table, $data, $format = null)
            {
                return false;
            }
        };
        $GLOBALS['wpdb'] = $wpdb;

        $result = gorilla_forms_save_draft(1, ['values' => ['field_1' => 'hello']]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('db_insert_failed', $result->get_error_code());
    }

    public function test_save_draft_returns_error_when_update_fails()
    {
        global $wpdb;

        $original = $GLOBALS['_original_wpdb'];
        $wpdb     = new class($original) {
            public $prefix = 'wp_';
            public $posts = 'wp_posts';
            public $last_error = 'update failed';
            public $insert_id = 0;
            private $original;

            public function __construct($original)
            {
                $this->original = $original;
            }

            public function prepare($query, ...$args)
            {
                return $this->original->prepare($query, ...$args);
            }

            public function get_row($query = null, $output = OBJECT)
            {
                return (object) ['id' => 123];
            }

            public function update($table, $data, $where, $format = null, $where_format = null)
            {
                return false;
            }
        };
        $GLOBALS['wpdb'] = $wpdb;

        $result = gorilla_forms_save_draft(1, [
            'token'  => 'existing-token',
            'values' => ['field_1' => 'hello'],
        ]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('db_update_failed', $result->get_error_code());
    }

    // ─── GET DRAFT ─────────────────────────────────────────────────

    public function test_get_draft_returns_null_for_missing()
    {
        // $wpdb->get_row returns null
        $result = gorilla_forms_get_draft(1, 'nonexistent_token');
        $this->assertNull($result);
    }

    // ─── DELETE DRAFT ──────────────────────────────────────────────

    public function test_delete_draft_returns_bool()
    {
        // $wpdb->delete returns 1 from stub
        $result = gorilla_forms_delete_draft(1, 'some_token');
        $this->assertIsBool($result);
    }

    // ─── RESUME URL ────────────────────────────────────────────────

    public function test_draft_resume_url_contains_token()
    {
        $url = gorilla_forms_draft_resume_url(1, 'abc123');
        $this->assertStringContainsString('ff_draft', $url);
        $this->assertStringContainsString('abc123', $url);
    }

    // ─── CLEANUP ───────────────────────────────────────────────────

    public function test_cleanup_expired_drafts_runs_without_error()
    {
        gorilla_forms_cleanup_expired_drafts();
        $this->assertTrue(true); // No exception = pass
    }
}
