<?php
/**
 * Integration tests for inventory stock management with atomic operations.
 */
class InventoryStockTest extends Plugin_Integration_TestCase {

    private int $form_id = 0;

    public function set_up(): void {
        parent::set_up();
        $this->form_id = gorilla_forms_create_form( [ 'title' => 'Inventory Test' ] );
    }

    public function test_set_and_check_stock() {
        gorilla_forms_set_stock( $this->form_id, 'field_product', 100 );
        $result = gorilla_forms_check_stock( $this->form_id, 'field_product', 50 );
        $this->assertTrue( $result );
    }

    public function test_check_stock_out_of_range() {
        gorilla_forms_set_stock( $this->form_id, 'field_product', 10 );
        $result = gorilla_forms_check_stock( $this->form_id, 'field_product', 15 );
        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertEquals( 'out_of_stock', $result->get_error_code() );
    }

    public function test_check_stock_no_tracking_returns_true() {
        // No inventory row set → no tracking → always available
        $result = gorilla_forms_check_stock( $this->form_id, 'field_untracked', 9999 );
        $this->assertTrue( $result );
    }

    public function test_decrement_stock_success() {
        gorilla_forms_set_stock( $this->form_id, 'field_product', 10 );
        $result = gorilla_forms_decrement_stock( $this->form_id, 'field_product', 3 );
        $this->assertTrue( $result );

        // Verify: should have 7 available now
        $check = gorilla_forms_check_stock( $this->form_id, 'field_product', 7 );
        $this->assertTrue( $check );
    }

    public function test_decrement_stock_atomic_protection() {
        gorilla_forms_set_stock( $this->form_id, 'field_product', 5 );

        // Decrement 3 → success
        $this->assertTrue( gorilla_forms_decrement_stock( $this->form_id, 'field_product', 3 ) );
        // Decrement 3 more → should fail (only 2 left)
        $this->assertFalse( gorilla_forms_decrement_stock( $this->form_id, 'field_product', 3 ) );
        // Decrement 2 → should succeed (exactly 2 left)
        $this->assertTrue( gorilla_forms_decrement_stock( $this->form_id, 'field_product', 2 ) );
        // Decrement 1 more → should fail (0 left)
        $this->assertFalse( gorilla_forms_decrement_stock( $this->form_id, 'field_product', 1 ) );
    }

    public function test_increment_stock_restores() {
        gorilla_forms_set_stock( $this->form_id, 'field_product', 10 );
        gorilla_forms_decrement_stock( $this->form_id, 'field_product', 5 );

        // Increment (refund) 3
        gorilla_forms_increment_stock( $this->form_id, 'field_product', 3 );

        // Should now have 8 available (10 - 5 + 3 = 8, via sold = 5 - 3 = 2)
        $check = gorilla_forms_check_stock( $this->form_id, 'field_product', 8 );
        $this->assertTrue( $check );
    }

    public function test_increment_stock_never_below_zero() {
        gorilla_forms_set_stock( $this->form_id, 'field_product', 10 );
        // Try to increment more than was sold (sold = 0)
        gorilla_forms_increment_stock( $this->form_id, 'field_product', 5 );
        // sold should be GREATEST(0, 0 - 5) = 0
        $check = gorilla_forms_check_stock( $this->form_id, 'field_product', 10 );
        $this->assertTrue( $check );
    }

    public function test_variant_stock_separate() {
        gorilla_forms_set_stock( $this->form_id, 'field_product', 10, 'red' );
        gorilla_forms_set_stock( $this->form_id, 'field_product', 5, 'blue' );

        gorilla_forms_decrement_stock( $this->form_id, 'field_product', 10, 'red' );

        // Red should be sold out
        $this->assertFalse( gorilla_forms_decrement_stock( $this->form_id, 'field_product', 1, 'red' ) );
        // Blue should still have stock
        $this->assertTrue( gorilla_forms_decrement_stock( $this->form_id, 'field_product', 3, 'blue' ) );
    }

    public function test_set_stock_updates_existing() {
        gorilla_forms_set_stock( $this->form_id, 'field_product', 10 );
        gorilla_forms_set_stock( $this->form_id, 'field_product', 20 );

        // Should now have 20 available
        $check = gorilla_forms_check_stock( $this->form_id, 'field_product', 20 );
        $this->assertTrue( $check );
    }
}
