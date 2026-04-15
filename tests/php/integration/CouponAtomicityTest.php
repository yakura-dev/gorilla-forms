<?php
/**
 * Integration tests for coupon validation and atomic usage.
 */
class CouponAtomicityTest extends Plugin_Integration_TestCase {

    private int $form_id = 0;

    public function set_up(): void {
        parent::set_up();
        $this->form_id = gorilla_forms_create_form( [ 'title' => 'Coupon Test' ] );
    }

    private function create_coupon( array $overrides = [] ): int {
        $data = array_merge( [
            'code'          => 'TEST' . wp_rand( 1000, 9999 ),
            'discount_type' => 'percentage',
            'amount'        => 10,
            'max_uses'      => 0,
            'form_ids'      => [],
        ], $overrides );

        $id = gorilla_forms_create_coupon( $data );
        $this->assertNotFalse( $id );
        return (int) $id;
    }

    public function test_validate_valid_coupon() {
        $this->create_coupon( [ 'code' => 'VALID10' ] );
        $result = gorilla_forms_validate_coupon( 'VALID10', $this->form_id );

        $this->assertIsArray( $result );
        $this->assertTrue( $result['valid'] );
        $this->assertEquals( 'percentage', $result['discount_type'] );
        $this->assertEquals( 10.0, $result['amount'] );
    }

    public function test_validate_invalid_code() {
        $result = gorilla_forms_validate_coupon( 'DOESNOTEXIST', $this->form_id );
        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertEquals( 'invalid_coupon', $result->get_error_code() );
    }

    public function test_validate_expired_coupon() {
        $this->create_coupon( [
            'code'       => 'EXPIRED',
            'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 86400 ),
        ] );

        $result = gorilla_forms_validate_coupon( 'EXPIRED', $this->form_id );
        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertEquals( 'expired_coupon', $result->get_error_code() );
    }

    public function test_validate_depleted_coupon() {
        $this->create_coupon( [ 'code' => 'LIMITED', 'max_uses' => 1 ] );

        // Use it once
        $used = gorilla_forms_use_coupon( 'LIMITED' );
        $this->assertTrue( $used );

        // Now validate — should be depleted
        $result = gorilla_forms_validate_coupon( 'LIMITED', $this->form_id );
        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertEquals( 'depleted_coupon', $result->get_error_code() );
    }

    public function test_use_coupon_atomic_increment() {
        $this->create_coupon( [ 'code' => 'ATOMIC', 'max_uses' => 2 ] );

        $this->assertTrue( gorilla_forms_use_coupon( 'ATOMIC' ) );
        $this->assertTrue( gorilla_forms_use_coupon( 'ATOMIC' ) );
        // Third use should fail — at limit
        $this->assertFalse( gorilla_forms_use_coupon( 'ATOMIC' ) );
    }

    public function test_use_coupon_unlimited() {
        $this->create_coupon( [ 'code' => 'UNLIMITED', 'max_uses' => 0 ] );

        for ( $i = 0; $i < 10; $i++ ) {
            $this->assertTrue( gorilla_forms_use_coupon( 'UNLIMITED' ) );
        }
    }

    public function test_validate_coupon_form_restriction() {
        $other_form_id = gorilla_forms_create_form( [ 'title' => 'Other Form' ] );
        $this->create_coupon( [
            'code'     => 'FORMONLY',
            'form_ids' => [ $other_form_id ],
        ] );

        // Should fail for our test form
        $result = gorilla_forms_validate_coupon( 'FORMONLY', $this->form_id );
        $this->assertInstanceOf( WP_Error::class, $result );

        // Should succeed for the allowed form
        $result = gorilla_forms_validate_coupon( 'FORMONLY', $other_form_id );
        $this->assertIsArray( $result );
        $this->assertTrue( $result['valid'] );
    }
}
