<?php
/**
 * Performance and load integration tests.
 *
 * These tests exercise large-data scenarios, deep logic trees,
 * and concurrent-style operations to verify correctness at scale.
 */
class PerformanceTest extends Plugin_Integration_TestCase {

    /**
     * Helper: create a form with the given fields.
     *
     * @param array<int, array<string, mixed>> $fields Field definitions.
     * @return int Form ID.
     */
    private function create_form_with_fields( array $fields ): int {
        $id = gorilla_forms_create_form( [
            'title'  => 'Perf Test Form',
            'status' => 'published',
            'schema' => [
                'version'          => 1,
                'title'            => 'Perf Test Form',
                'fields'           => $fields,
                'pages'            => [],
                'conditionalLogic' => [],
                'notifications'    => [],
                'confirmations'    => [],
            ],
        ] );
        $this->assertIsInt( $id );
        return $id;
    }

    // ── 1. Large entry export (streaming) ──────────────────────────

    public function test_large_entry_export_pagination() {
        $form_id = $this->create_form_with_fields( [
            [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name' ],
            [ 'id' => 'field_email', 'type' => 'email', 'label' => 'Email' ],
        ] );

        // Insert 500 entries.
        for ( $i = 1; $i <= 500; $i++ ) {
            $result = gorilla_forms_create_entry( $form_id, [
                'field_name'  => "User {$i}",
                'field_email' => "user{$i}@example.com",
            ] );
            $this->assertIsInt( $result, "Failed to insert entry {$i}" );
        }

        // Page 1 with per_page=100 — should return exactly 100 items.
        $page1 = gorilla_forms_get_entries( $form_id, [
            'per_page' => 100,
            'page'     => 1,
        ] );
        $this->assertCount( 100, $page1['items'] );
        $this->assertEquals( 500, $page1['total'] );
        $this->assertEquals( 5, $page1['total_pages'] );
        $this->assertEquals( 1, $page1['page'] );

        // Page 5 — should also return exactly 100 items.
        $page5 = gorilla_forms_get_entries( $form_id, [
            'per_page' => 100,
            'page'     => 5,
        ] );
        $this->assertCount( 100, $page5['items'] );
        $this->assertEquals( 5, $page5['page'] );

        // Verify page 5 entries are different from page 1 entries.
        $page1_ids = array_column( $page1['items'], 'id' );
        $page5_ids = array_column( $page5['items'], 'id' );
        $this->assertEmpty(
            array_intersect( $page1_ids, $page5_ids ),
            'Page 1 and page 5 should contain different entries.'
        );
    }

    // ── 2. Many-fields form ────────────────────────────────────────

    public function test_many_fields_form_stores_and_retrieves_correctly() {
        $fields = [];
        $field_values = [];

        // Use textarea type (maps to TEXT column) to avoid MySQL row-size limit.
        // varchar(255) * 100 would exceed the 65535-byte inline row limit.
        for ( $i = 1; $i <= 100; $i++ ) {
            $fid = "field_{$i}";
            $fields[] = [ 'id' => $fid, 'type' => 'textarea', 'label' => "Field {$i}" ];
            $field_values[ $fid ] = "value_{$i}";
        }

        $form_id = $this->create_form_with_fields( $fields );
        $entry_id = gorilla_forms_create_entry( $form_id, $field_values );
        $this->assertIsInt( $entry_id );

        $entry = gorilla_forms_get_entry( $form_id, $entry_id );
        $this->assertNotNull( $entry );

        // Verify every field was stored and retrieved.
        for ( $i = 1; $i <= 100; $i++ ) {
            $fid = "field_{$i}";
            $this->assertArrayHasKey( $fid, $entry['fields'], "Missing field {$fid}" );
            $this->assertEquals( "value_{$i}", $entry['fields'][ $fid ], "Wrong value for {$fid}" );
        }
    }

    // ── 3. Deep conditional logic ──────────────────────────────────

    public function test_deep_conditional_logic_evaluates_without_timeout() {
        // Build a chain: field_2 depends on field_1, field_3 on field_2, etc.
        $values = [];
        for ( $i = 1; $i <= 10; $i++ ) {
            $values[ "field_{$i}" ] = 'yes';
        }

        // Each logic group references the previous field.
        for ( $i = 2; $i <= 10; $i++ ) {
            $prev = 'field_' . ( $i - 1 );
            $logic = [
                'type'  => 'all',
                'rules' => [
                    [
                        'field'    => $prev,
                        'operator' => 'is',
                        'value'    => 'yes',
                    ],
                ],
            ];

            $result = gorilla_forms_evaluate_conditional_logic( $logic, $values );
            $this->assertTrue( $result, "Conditional logic failed at depth {$i}" );
        }

        // Also test a deeply nested group structure (groups within groups).
        $nested = [
            'type'  => 'all',
            'rules' => [
                [
                    'field'    => 'field_1',
                    'operator' => 'is',
                    'value'    => 'yes',
                ],
            ],
        ];
        for ( $i = 2; $i <= 10; $i++ ) {
            $nested = [
                'type'  => 'all',
                'rules' => [
                    $nested,
                    [
                        'field'    => "field_{$i}",
                        'operator' => 'is',
                        'value'    => 'yes',
                    ],
                ],
            ];
        }

        $result = gorilla_forms_evaluate_conditional_logic( $nested, $values );
        $this->assertTrue( $result, 'Deeply nested conditional logic should evaluate to true.' );

        // Flip one value to false — the chain should break.
        $values['field_5'] = 'no';
        $result = gorilla_forms_evaluate_conditional_logic( $nested, $values );
        $this->assertFalse( $result, 'Nested logic should fail when a middle field is "no".' );
    }

    // ── 4. Complex calculation ─────────────────────────────────────

    public function test_complex_calculation_formula() {
        // Formula: round(sum({a}, {b}, {c}) * (1 + {tax} / 100) - if({discount} > 0, {discount}, 0), 2)
        $formula = 'round(sum({a}, {b}, {c}) * (1 + {tax} / 100) - if({discount} > 0, {discount}, 0), 2)';

        $values = [
            'a'        => 100,
            'b'        => 200,
            'c'        => 50,
            'tax'      => 8.5,
            'discount' => 25,
        ];

        $result = gorilla_forms_calculate( $formula, $values );
        $this->assertNotNull( $result, 'Calculation should not return null.' );

        // Manual calculation:
        // sum(100, 200, 50) = 350
        // 350 * (1 + 8.5/100) = 350 * 1.085 = 379.75
        // 379.75 - 25 = 354.75
        // round(354.75, 2) = 354.75
        $this->assertEquals( 354.75, $result );

        // With zero discount — if branch should return 0.
        $values['discount'] = 0;
        $result = gorilla_forms_calculate( $formula, $values );
        // 350 * 1.085 - 0 = 379.75
        $this->assertEquals( 379.75, $result );

        // With negative discount — if condition is false.
        $values['discount'] = -10;
        $result = gorilla_forms_calculate( $formula, $values );
        // 350 * 1.085 - 0 = 379.75
        $this->assertEquals( 379.75, $result );
    }

    // ── 5. Concurrent coupon usage simulation ──────────────────────

    public function test_concurrent_coupon_usage_respects_max_uses() {
        $coupon_id = gorilla_forms_create_coupon( [
            'code'          => 'PERF10',
            'discount_type' => 'percentage',
            'amount'        => 10,
            'max_uses'      => 10,
        ] );
        $this->assertNotFalse( $coupon_id );

        // Use the coupon 10 times — all should succeed.
        $success_count = 0;
        for ( $i = 1; $i <= 10; $i++ ) {
            if ( gorilla_forms_use_coupon( 'PERF10' ) ) {
                $success_count++;
            }
        }
        $this->assertEquals( 10, $success_count, 'All 10 uses should succeed.' );

        // The 11th attempt should fail.
        $this->assertFalse(
            gorilla_forms_use_coupon( 'PERF10' ),
            'The 11th coupon use should fail.'
        );

        // A few more attempts should also fail.
        $this->assertFalse( gorilla_forms_use_coupon( 'PERF10' ) );
        $this->assertFalse( gorilla_forms_use_coupon( 'PERF10' ) );
    }

    // ── 6. Entry count accuracy ────────────────────────────────────

    public function test_entry_count_accuracy_after_bulk_create_and_delete() {
        $form_id = $this->create_form_with_fields( [
            [ 'id' => 'field_name', 'type' => 'text', 'label' => 'Name' ],
        ] );

        $entry_ids = [];
        for ( $i = 1; $i <= 100; $i++ ) {
            $eid = gorilla_forms_create_entry( $form_id, [
                'field_name' => "User {$i}",
            ] );
            $this->assertIsInt( $eid );
            $entry_ids[] = $eid;
        }

        // Verify entry_count is 100.
        $form = gorilla_forms_get_form( $form_id );
        $this->assertEquals( 100, $form['entry_count'] );

        // Force-delete the first 30 entries.
        for ( $i = 0; $i < 30; $i++ ) {
            $deleted = gorilla_forms_delete_entry( $form_id, $entry_ids[ $i ], true );
            $this->assertTrue( $deleted, "Failed to delete entry {$entry_ids[$i]}" );
        }

        // Verify entry_count is exactly 70.
        $form = gorilla_forms_get_form( $form_id );
        $this->assertEquals( 70, $form['entry_count'] );

        // Also verify actual database row count.
        $result = gorilla_forms_get_entries( $form_id, [
            'per_page' => 1,
            'page'     => 1,
        ] );
        $this->assertEquals( 70, $result['total'] );
    }

    // ── 7. Revision history growth ─────────────────────────────────

    public function test_revision_history_grows_correctly() {
        $form_id = gorilla_forms_create_form( [
            'title'  => 'Revision Test',
            'schema' => [
                'version'          => 1,
                'title'            => 'Revision Test',
                'fields'           => [ [ 'id' => 'field_a', 'type' => 'text', 'label' => 'A' ] ],
                'pages'            => [],
                'conditionalLogic' => [],
                'notifications'    => [],
                'confirmations'    => [],
            ],
        ] );
        $this->assertIsInt( $form_id );

        // Update the schema 20 times — each update should create a revision.
        for ( $i = 1; $i <= 20; $i++ ) {
            $result = gorilla_forms_update_form( $form_id, [
                'schema' => [
                    'version' => 1,
                    'title'   => 'Revision Test',
                    'fields'  => [
                        [ 'id' => 'field_a', 'type' => 'text', 'label' => "Version {$i}" ],
                    ],
                    'pages'            => [],
                    'conditionalLogic' => [],
                    'notifications'    => [],
                    'confirmations'    => [],
                ],
            ] );
            $this->assertTrue( $result, "Update {$i} should succeed." );
        }

        // Verify 20 revisions exist.
        $revisions = gorilla_forms_get_revisions( $form_id );
        $this->assertCount( 20, $revisions );

        // Verify form version is now 21 (1 initial + 20 updates).
        $form = gorilla_forms_get_form( $form_id );
        $this->assertEquals( 21, $form['version'] );

        // Restore the latest revision (the last schema update's prior state).
        $latest_revision = $revisions[0];
        $restore_result = gorilla_forms_restore_revision( $form_id, $latest_revision['id'] );
        $this->assertTrue( $restore_result );

        // After restore, the form should have the schema from that revision.
        $restored_form = gorilla_forms_get_form( $form_id );
        $this->assertEquals(
            $latest_revision['schema'],
            $restored_form['schema'],
            'Restored schema should match the revision.'
        );
    }
}
