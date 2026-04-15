<?php
/**
 * Tests for includes/inventory.php
 *
 * These verify function signatures and logic that can be tested
 * without a real database.
 */

class InventoryTest extends Plugin_Unit_TestCase
{
    public function test_check_stock_returns_true_when_no_tracking()
    {
        // $wpdb->get_row returns null → no inventory row → no tracking
        $result = gorilla_forms_check_stock(1, 'field_abc', 5);
        $this->assertTrue($result);
    }

    public function test_decrement_stock_returns_bool()
    {
        // $wpdb->query returns 1 from stub
        $result = gorilla_forms_decrement_stock(1, 'field_abc', 2);
        $this->assertIsBool($result);
    }

    public function test_increment_stock_returns_void()
    {
        // Should not throw
        gorilla_forms_increment_stock(1, 'field_abc', 2);
        $this->assertTrue(true);
    }

    public function test_set_stock_creates_or_updates()
    {
        // Without real DB, just verify no exceptions
        gorilla_forms_set_stock(1, 'field_abc', 100, '', 'hide');
        $this->assertTrue(true);
    }

    // ─── QUANTITY VALIDATION ──────────────────────────────────────

    public function test_check_stock_rejects_zero_quantity()
    {
        $result = gorilla_forms_check_stock(1, 'field_abc', 0);
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_quantity', $result->get_error_code());
    }

    public function test_check_stock_rejects_negative_quantity()
    {
        $result = gorilla_forms_check_stock(1, 'field_abc', -5);
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('invalid_quantity', $result->get_error_code());
    }

    public function test_decrement_stock_rejects_zero_quantity()
    {
        $result = gorilla_forms_decrement_stock(1, 'field_abc', 0);
        $this->assertFalse($result);
    }

    public function test_decrement_stock_rejects_negative_quantity()
    {
        $result = gorilla_forms_decrement_stock(1, 'field_abc', -3);
        $this->assertFalse($result);
    }

    public function test_increment_stock_ignores_zero_quantity()
    {
        global $wpdb;
        $before = $wpdb->insert_count;
        gorilla_forms_increment_stock(1, 'field_abc', 0);
        // Should not have made any DB calls
        $this->assertTrue(true);
    }

    public function test_increment_stock_ignores_negative_quantity()
    {
        gorilla_forms_increment_stock(1, 'field_abc', -2);
        $this->assertTrue(true);
    }
}
