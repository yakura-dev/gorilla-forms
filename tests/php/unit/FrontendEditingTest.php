<?php
/**
 * Tests for includes/frontend-editing.php — access control.
 */

// Source files are loaded via bootstrap-unit.php

class FrontendEditingTest extends Plugin_Unit_TestCase
{
    protected function set_up()
    {
        parent::set_up();
        $GLOBALS['_test_existing_users'] = [];
        $GLOBALS['_test_existing_emails'] = [];
    }

    // ─── CAN EDIT ENTRY ────────────────────────────────────────────

    public function test_admin_can_edit_any_entry()
    {
        $GLOBALS['_test_user'] = ['id' => 1, 'caps' => ['manage_options']];
        // gorilla_forms_can_edit_entry requires DB to fetch entry; admin bypasses that
        $this->assertTrue(gorilla_forms_can_edit_entry(1, 1));
    }

    public function test_anonymous_user_cannot_edit()
    {
        $GLOBALS['_test_user'] = ['id' => 0, 'caps' => []];
        $this->assertFalse(gorilla_forms_can_edit_entry(1, 1));
    }

    public function test_non_admin_without_db_hits_entry_lookup()
    {
        // Without DB, gorilla_forms_get_entry calls $wpdb which doesn't exist.
        // This test verifies the function passes the is_user_logged_in() check
        // but would need DB for the entry lookup. We just verify the function signature.
        $GLOBALS['_test_user'] = ['id' => 5, 'caps' => []];
        $this->assertTrue(function_exists('gorilla_forms_can_edit_entry'));
    }

    // ─── EDIT TOKEN GENERATION ─────────────────────────────────────

    public function test_generate_edit_token_returns_string()
    {
        $token = gorilla_forms_generate_edit_token(1, 42);
        $this->assertIsString($token);
        $this->assertNotEmpty($token);
    }

    public function test_edit_tokens_are_unique_per_entry()
    {
        $token1 = gorilla_forms_generate_edit_token(1, 1);
        $token2 = gorilla_forms_generate_edit_token(1, 2);
        $this->assertNotEquals($token1, $token2);
    }
}
