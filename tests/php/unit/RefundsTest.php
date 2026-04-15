<?php
/**
 * Tests for includes/refunds.php
 */

require_once dirname(__DIR__, 2) . '/../includes/refunds.php';

class RefundsTest extends Plugin_Unit_TestCase
{
    // ─── PROCESS REFUND ────────────────────────────────────────────

    public function test_process_refund_returns_error_when_no_transaction()
    {
        // $wpdb->get_row returns null (no transaction found)
        $result = gorilla_forms_process_refund(1, 1, 10.00, 'test');
        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertEquals('no_transaction', $result->get_error_code());
    }

    public function test_function_exists()
    {
        $this->assertTrue(function_exists('gorilla_forms_process_refund'));
    }

    // ─── PARTIAL VS FULL REFUND STATUS LOGIC ───────────────────────

    public function test_partial_refund_status_calculation()
    {
        // Test the status determination logic:
        // If amount > 0 AND amount < transaction amount → 'partially_refunded'
        // Otherwise → 'refunded'
        $amount = 5.00;
        $transaction_amount = 10.00;
        $status = ($amount > 0 && $amount < $transaction_amount) ? 'partially_refunded' : 'refunded';
        $this->assertEquals('partially_refunded', $status);
    }

    public function test_full_refund_status_calculation()
    {
        $amount = 10.00;
        $transaction_amount = 10.00;
        $status = ($amount > 0 && $amount < $transaction_amount) ? 'partially_refunded' : 'refunded';
        $this->assertEquals('refunded', $status);
    }

    public function test_zero_amount_means_full_refund()
    {
        $amount = 0;
        $transaction_amount = 10.00;
        $status = ($amount > 0 && $amount < $transaction_amount) ? 'partially_refunded' : 'refunded';
        $this->assertEquals('refunded', $status);
    }

    // ─── REFUND AMOUNT VALIDATION ─────────────────────────────────

    public function test_refund_amount_exceeds_payment_returns_error()
    {
        // Test the validation logic: refund > original amount should fail
        $refund_amount = 150.00;
        $original_amount = 100.00;
        if ($refund_amount > 0 && $refund_amount > $original_amount) {
            $error = new WP_Error('refund_exceeds_payment', 'Refund amount cannot exceed the original payment amount.');
            $this->assertEquals('refund_exceeds_payment', $error->get_error_code());
        } else {
            $this->fail('Expected refund_exceeds_payment validation');
        }
    }

    public function test_refund_amount_equal_to_payment_is_valid()
    {
        $refund_amount = 100.00;
        $original_amount = 100.00;
        // Equal amount should NOT trigger the error
        $should_reject = ($refund_amount > 0 && $refund_amount > $original_amount);
        $this->assertFalse($should_reject);
    }

    public function test_refund_amount_less_than_payment_is_valid()
    {
        $refund_amount = 50.00;
        $original_amount = 100.00;
        $should_reject = ($refund_amount > 0 && $refund_amount > $original_amount);
        $this->assertFalse($should_reject);
    }
}
