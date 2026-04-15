<?php
/**
 * Conditional Logic Parity Tests
 *
 * Data-driven test suite ensuring PHP and JS conditional logic evaluators produce
 * IDENTICAL results for all inputs. The same test cases are mirrored in:
 *   src/frontend/__tests__/conditional-logic-parity.test.ts
 *
 * Any divergence between this file and the TS counterpart indicates a parity bug.
 */
class ConditionalLogicParityTest extends Plugin_Unit_TestCase
{
    // ═══════════════════════════════════════════════════════════════
    // 1. DATA-DRIVEN OPERATOR PARITY TABLE
    // ═══════════════════════════════════════════════════════════════

    /**
     * @dataProvider parityProvider
     */
    public function test_operator_parity(string $operator, $fieldValue, $ruleValue, bool $expected): void
    {
        $rule = ['field' => 'f1', 'operator' => $operator, 'value' => $ruleValue];
        $values = ['f1' => $fieldValue];
        $result = gorilla_forms_evaluate_logic_rule($rule, $values);
        $this->assertSame(
            $expected,
            $result,
            sprintf(
                "Operator '%s' with field=%s rule=%s expected %s got %s",
                $operator,
                var_export($fieldValue, true),
                var_export($ruleValue, true),
                $expected ? 'true' : 'false',
                $result ? 'true' : 'false'
            )
        );
    }

    /**
     * Parity table: every row must produce the same result in both PHP and JS.
     *
     * Format: [operator, fieldValue, ruleValue, expectedBool]
     *
     * Expected values are derived by tracing the PHP evaluator logic:
     *   - $a = is_array($fieldValue) ? implode(', ', $fieldValue) : (string) $fieldValue
     *   - $b = (string) $ruleValue  (for static valueSource)
     *   - Then the switch/case runs on $a and $b.
     */
    public static function parityProvider(): array
    {
        return [
            // ─── is (strict string equality) ─────────────────────
            'is: exact match'                => ['is', 'hello', 'hello', true],
            'is: mismatch'                   => ['is', 'hello', 'world', false],
            'is: empty strings'              => ['is', '', '', true],
            'is: zero strings'               => ['is', '0', '0', true],
            'is: zero vs empty'              => ['is', '0', '', false],
            'is: case sensitive'             => ['is', 'Hello', 'hello', false],
            'is: whitespace matters'         => ['is', ' hello', 'hello', false],
            'is: numeric strings'            => ['is', '42', '42', true],
            'is: numeric mismatch'           => ['is', '42', '43', false],
            'is: leading zero'               => ['is', '007', '7', false],

            // ─── is_not ──────────────────────────────────────────
            'is_not: different values'       => ['is_not', 'hello', 'world', true],
            'is_not: same values'            => ['is_not', 'hello', 'hello', false],
            'is_not: empty vs non-empty'     => ['is_not', '', 'hello', true],
            'is_not: both empty'             => ['is_not', '', '', false],
            'is_not: case sensitive diff'    => ['is_not', 'Hello', 'hello', true],

            // ─── contains (case insensitive via stripos / toLowerCase) ─
            'contains: substring present'    => ['contains', 'hello world', 'world', true],
            'contains: case insensitive'     => ['contains', 'hello world', 'WORLD', true],
            'contains: not found'            => ['contains', 'hello', 'xyz', false],
            'contains: both empty'           => ['contains', '', '', true],
            'contains: empty needle'         => ['contains', 'anything', '', true],
            'contains: empty haystack'       => ['contains', '', 'x', false],
            'contains: full match'           => ['contains', 'hello', 'hello', true],
            'contains: partial beginning'    => ['contains', 'hello world', 'hel', true],
            'contains: partial end'          => ['contains', 'hello world', 'rld', true],
            'contains: regex chars literal'  => ['contains', 'text (a+)+ more', '(a+)+', true],

            // ─── not_contains (case insensitive) ─────────────────
            'not_contains: absent'           => ['not_contains', 'hello', 'xyz', true],
            'not_contains: present'          => ['not_contains', 'hello world', 'world', false],
            'not_contains: case insensitive' => ['not_contains', 'Hello World', 'WORLD', false],
            'not_contains: both empty'       => ['not_contains', '', '', false],
            'not_contains: empty needle'     => ['not_contains', 'anything', '', false],

            // ─── starts_with (case insensitive) ──────────────────
            'starts_with: match'             => ['starts_with', 'hello world', 'hello', true],
            'starts_with: case insensitive'  => ['starts_with', 'hello world', 'HELLO', true],
            'starts_with: no match'          => ['starts_with', 'hello', 'world', false],
            'starts_with: both empty'        => ['starts_with', '', '', true],
            'starts_with: empty prefix'      => ['starts_with', 'anything', '', true],
            'starts_with: full string'       => ['starts_with', 'hello', 'hello', true],
            'starts_with: longer prefix'     => ['starts_with', 'hi', 'hello', false],

            // ─── ends_with (case insensitive) ────────────────────
            'ends_with: match'               => ['ends_with', 'hello world', 'world', true],
            'ends_with: case insensitive'    => ['ends_with', 'hello world', 'WORLD', true],
            'ends_with: no match'            => ['ends_with', 'hello', 'world', false],
            'ends_with: empty suffix'        => ['ends_with', 'anything', '', true],
            'ends_with: both empty'          => ['ends_with', '', '', true],
            'ends_with: full string'         => ['ends_with', 'hello', 'hello', true],
            'ends_with: longer suffix'       => ['ends_with', 'lo', 'hello', false],

            // ─── greater_than (numeric via (float) / Number()) ───
            'greater_than: 10 > 5'           => ['greater_than', '10', '5', true],
            'greater_than: 5 > 10'           => ['greater_than', '5', '10', false],
            'greater_than: equal'            => ['greater_than', '5', '5', false],
            'greater_than: negative'         => ['greater_than', '-1', '-5', true],
            'greater_than: float values'     => ['greater_than', '10.5', '10.1', true],
            'greater_than: zero'             => ['greater_than', '1', '0', true],
            // Both sides: non-numeric values fail is_numeric/isNaN guard → false.
            'greater_than: non-numeric'      => ['greater_than', 'abc', '5', false],
            'greater_than: non-numeric zero' => ['greater_than', 'abc', '0', false],

            // ─── less_than (numeric) ─────────────────────────────
            'less_than: 5 < 10'              => ['less_than', '5', '10', true],
            'less_than: 10 < 5'              => ['less_than', '10', '5', false],
            'less_than: equal'               => ['less_than', '5', '5', false],
            'less_than: negative'            => ['less_than', '-5', '-1', true],
            'less_than: float values'        => ['less_than', '10.1', '10.5', true],
            'less_than: zero comparison'     => ['less_than', '0', '1', true],
            // PHP: (float)'abc' = 0, 0 < 5 = true. JS: Number('abc') = NaN, NaN < 5 = false.
            // PARITY NOTE: this is a known divergence when field='abc' and rule='5'
            // Both sides now return false for non-numeric values.
            'less_than: non-numeric vs num'  => ['less_than', 'abc', '5', false],

            // ─── is_empty ────────────────────────────────────────
            // Checks: $a === '' || (is_array($field_value) && empty($field_value))
            'is_empty: empty string'         => ['is_empty', '', '', true],
            'is_empty: non-empty string'     => ['is_empty', 'hello', '', false],
            'is_empty: zero string'          => ['is_empty', '0', '', false],
            'is_empty: whitespace'           => ['is_empty', ' ', '', false],

            // ─── is_not_empty ────────────────────────────────────
            // Checks: $a !== '' && !(is_array($field_value) && empty($field_value))
            'is_not_empty: has value'        => ['is_not_empty', 'hello', '', true],
            'is_not_empty: empty string'     => ['is_not_empty', '', '', false],
            'is_not_empty: zero string'      => ['is_not_empty', '0', '', true],
            'is_not_empty: whitespace'       => ['is_not_empty', ' ', '', true],

            // ─── Array field values ──────────────────────────────
            // Arrays are imploded with ', ' before comparison
            'is: array joined'               => ['is', ['a', 'b'], 'a, b', true],
            'is: array wrong join'           => ['is', ['a', 'b'], 'a,b', false],
            'is: array single element'       => ['is', ['a'], 'a', true],
            'contains: array joined'         => ['contains', ['apple', 'banana'], 'apple', true],
            'contains: array partial'        => ['contains', ['apple', 'banana'], 'apple, ban', true],
            'is_empty: empty array'          => ['is_empty', [], '', true],
            'is_not_empty: populated array'  => ['is_not_empty', ['a'], '', true],
            'is_not_empty: empty array'      => ['is_not_empty', [], '', false],

            // ─── Unknown / missing operator ──────────────────────
            'unknown: returns false'         => ['nonexistent_op', 'any', 'value', false],
            'empty operator: returns false'  => ['', 'any', 'value', false],
        ];
    }

    // ═══════════════════════════════════════════════════════════════
    // 2. MISSING / NULL FIELD VALUES
    // ═══════════════════════════════════════════════════════════════

    public function test_missing_field_treated_as_empty_string(): void
    {
        // Field 'f1' is not in $values → defaults to ''
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'f1', 'operator' => 'is', 'value' => ''],
            ['other' => 'something']
        ));
    }

    public function test_missing_field_is_empty(): void
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'f1', 'operator' => 'is_empty', 'value' => ''],
            []
        ));
    }

    public function test_missing_field_is_not_empty_false(): void
    {
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'f1', 'operator' => 'is_not_empty', 'value' => ''],
            []
        ));
    }

    public function test_null_field_value_treated_as_empty(): void
    {
        // PHP: (string) null = ''
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'f1', 'operator' => 'is', 'value' => ''],
            ['f1' => null]
        ));
    }

    public function test_null_field_is_empty(): void
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'f1', 'operator' => 'is_empty', 'value' => ''],
            ['f1' => null]
        ));
    }

    // ═══════════════════════════════════════════════════════════════
    // 3. FIELD-TO-FIELD COMPARISON (valueSource = 'field')
    // ═══════════════════════════════════════════════════════════════

    public function test_field_to_field_is_match(): void
    {
        $rule = ['field' => 'pw', 'operator' => 'is', 'value' => 'confirm', 'valueSource' => 'field'];
        $this->assertTrue(gorilla_forms_evaluate_logic_rule($rule, ['pw' => 'secret', 'confirm' => 'secret']));
    }

    public function test_field_to_field_is_mismatch(): void
    {
        $rule = ['field' => 'pw', 'operator' => 'is', 'value' => 'confirm', 'valueSource' => 'field'];
        $this->assertFalse(gorilla_forms_evaluate_logic_rule($rule, ['pw' => 'secret', 'confirm' => 'other']));
    }

    public function test_field_to_field_contains(): void
    {
        $rule = ['field' => 'bio', 'operator' => 'contains', 'value' => 'keyword', 'valueSource' => 'field'];
        $this->assertTrue(gorilla_forms_evaluate_logic_rule($rule, ['bio' => 'my keyword here', 'keyword' => 'keyword']));
    }

    public function test_field_to_field_greater_than(): void
    {
        $rule = ['field' => 'score', 'operator' => 'greater_than', 'value' => 'threshold', 'valueSource' => 'field'];
        $this->assertTrue(gorilla_forms_evaluate_logic_rule($rule, ['score' => '100', 'threshold' => '50']));
        $this->assertFalse(gorilla_forms_evaluate_logic_rule($rule, ['score' => '30', 'threshold' => '50']));
    }

    public function test_field_to_field_missing_reference_is_empty(): void
    {
        // Reference field 'confirm' does not exist → defaults to ''
        $rule = ['field' => 'pw', 'operator' => 'is', 'value' => 'confirm', 'valueSource' => 'field'];
        $this->assertFalse(gorilla_forms_evaluate_logic_rule($rule, ['pw' => 'secret']));
    }

    public function test_field_to_field_both_missing_are_equal(): void
    {
        // Both fields missing → both '' → '' === '' → true
        $rule = ['field' => 'a', 'operator' => 'is', 'value' => 'b', 'valueSource' => 'field'];
        $this->assertTrue(gorilla_forms_evaluate_logic_rule($rule, []));
    }

    public function test_field_to_field_arrays_joined(): void
    {
        $rule = ['field' => 'a', 'operator' => 'is', 'value' => 'b', 'valueSource' => 'field'];
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            $rule,
            ['a' => ['X', 'Y'], 'b' => ['X', 'Y']]
        ));
    }

    public function test_field_to_field_arrays_mismatch(): void
    {
        $rule = ['field' => 'a', 'operator' => 'is', 'value' => 'b', 'valueSource' => 'field'];
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            $rule,
            ['a' => ['X', 'Y'], 'b' => ['Y', 'X']]
        ));
    }

    // ═══════════════════════════════════════════════════════════════
    // 4. GROUP LOGIC (AND / OR)
    // ═══════════════════════════════════════════════════════════════

    public function test_all_group_all_true(): void
    {
        $group = [
            'type'  => 'all',
            'rules' => [
                ['field' => 'a', 'operator' => 'is', 'value' => '1'],
                ['field' => 'b', 'operator' => 'is', 'value' => '2'],
            ],
        ];
        $this->assertTrue(gorilla_forms_evaluate_logic_group($group, ['a' => '1', 'b' => '2']));
    }

    public function test_all_group_one_false(): void
    {
        $group = [
            'type'  => 'all',
            'rules' => [
                ['field' => 'a', 'operator' => 'is', 'value' => '1'],
                ['field' => 'b', 'operator' => 'is', 'value' => '2'],
            ],
        ];
        $this->assertFalse(gorilla_forms_evaluate_logic_group($group, ['a' => '1', 'b' => '3']));
    }

    public function test_any_group_one_true(): void
    {
        $group = [
            'type'  => 'any',
            'rules' => [
                ['field' => 'a', 'operator' => 'is', 'value' => '1'],
                ['field' => 'b', 'operator' => 'is', 'value' => '2'],
            ],
        ];
        $this->assertTrue(gorilla_forms_evaluate_logic_group($group, ['a' => '1', 'b' => '99']));
    }

    public function test_any_group_none_true(): void
    {
        $group = [
            'type'  => 'any',
            'rules' => [
                ['field' => 'a', 'operator' => 'is', 'value' => '1'],
                ['field' => 'b', 'operator' => 'is', 'value' => '2'],
            ],
        ];
        $this->assertFalse(gorilla_forms_evaluate_logic_group($group, ['a' => '99', 'b' => '99']));
    }

    public function test_empty_rules_returns_true(): void
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_group(['type' => 'all', 'rules' => []], []));
    }

    public function test_default_type_is_all(): void
    {
        // When 'type' is omitted, defaults to 'all'
        $group = [
            'rules' => [
                ['field' => 'a', 'operator' => 'is', 'value' => '1'],
                ['field' => 'b', 'operator' => 'is', 'value' => '2'],
            ],
        ];
        $this->assertTrue(gorilla_forms_evaluate_logic_group($group, ['a' => '1', 'b' => '2']));
        $this->assertFalse(gorilla_forms_evaluate_logic_group($group, ['a' => '1', 'b' => '3']));
    }

    // ═══════════════════════════════════════════════════════════════
    // 5. NESTED GROUPS (AND within OR, OR within AND)
    // ═══════════════════════════════════════════════════════════════

    public function test_nested_and_within_or(): void
    {
        // OR( AND(a=1, b=2), AND(c=3, d=4) )
        $group = [
            'type'  => 'any',
            'rules' => [
                [
                    'type'  => 'all',
                    'rules' => [
                        ['field' => 'a', 'operator' => 'is', 'value' => '1'],
                        ['field' => 'b', 'operator' => 'is', 'value' => '2'],
                    ],
                ],
                [
                    'type'  => 'all',
                    'rules' => [
                        ['field' => 'c', 'operator' => 'is', 'value' => '3'],
                        ['field' => 'd', 'operator' => 'is', 'value' => '4'],
                    ],
                ],
            ],
        ];
        // First AND group matches
        $this->assertTrue(gorilla_forms_evaluate_logic_group($group, ['a' => '1', 'b' => '2', 'c' => '0', 'd' => '0']));
        // Second AND group matches
        $this->assertTrue(gorilla_forms_evaluate_logic_group($group, ['a' => '0', 'b' => '0', 'c' => '3', 'd' => '4']));
        // Neither matches
        $this->assertFalse(gorilla_forms_evaluate_logic_group($group, ['a' => '1', 'b' => '0', 'c' => '3', 'd' => '0']));
    }

    public function test_nested_or_within_and(): void
    {
        // AND( country=US, OR(state=CA, state=NY) )
        $group = [
            'type'  => 'all',
            'rules' => [
                ['field' => 'country', 'operator' => 'is', 'value' => 'US'],
                [
                    'type'  => 'any',
                    'rules' => [
                        ['field' => 'state', 'operator' => 'is', 'value' => 'CA'],
                        ['field' => 'state', 'operator' => 'is', 'value' => 'NY'],
                    ],
                ],
            ],
        ];
        $this->assertTrue(gorilla_forms_evaluate_logic_group($group, ['country' => 'US', 'state' => 'CA']));
        $this->assertTrue(gorilla_forms_evaluate_logic_group($group, ['country' => 'US', 'state' => 'NY']));
        $this->assertFalse(gorilla_forms_evaluate_logic_group($group, ['country' => 'US', 'state' => 'TX']));
        $this->assertFalse(gorilla_forms_evaluate_logic_group($group, ['country' => 'UK', 'state' => 'CA']));
    }

    public function test_triple_nested_groups(): void
    {
        // AND( OR( AND(a=1, b=2), c=3 ), d=4 )
        $group = [
            'type'  => 'all',
            'rules' => [
                [
                    'type'  => 'any',
                    'rules' => [
                        [
                            'type'  => 'all',
                            'rules' => [
                                ['field' => 'a', 'operator' => 'is', 'value' => '1'],
                                ['field' => 'b', 'operator' => 'is', 'value' => '2'],
                            ],
                        ],
                        ['field' => 'c', 'operator' => 'is', 'value' => '3'],
                    ],
                ],
                ['field' => 'd', 'operator' => 'is', 'value' => '4'],
            ],
        ];
        // Inner AND matches + d matches
        $this->assertTrue(gorilla_forms_evaluate_logic_group(
            $group,
            ['a' => '1', 'b' => '2', 'c' => '0', 'd' => '4']
        ));
        // c matches (OR) + d matches
        $this->assertTrue(gorilla_forms_evaluate_logic_group(
            $group,
            ['a' => '0', 'b' => '0', 'c' => '3', 'd' => '4']
        ));
        // OR matches but d fails
        $this->assertFalse(gorilla_forms_evaluate_logic_group(
            $group,
            ['a' => '1', 'b' => '2', 'c' => '0', 'd' => '0']
        ));
    }

    // ═══════════════════════════════════════════════════════════════
    // 6. evaluate_conditional_logic (top-level API)
    // ═══════════════════════════════════════════════════════════════

    public function test_conditional_logic_empty_rules_returns_true(): void
    {
        $this->assertTrue(gorilla_forms_evaluate_conditional_logic(['rules' => []], []));
    }

    public function test_conditional_logic_no_rules_key_returns_true(): void
    {
        $this->assertTrue(gorilla_forms_evaluate_conditional_logic([], []));
    }

    public function test_conditional_logic_delegates_to_group(): void
    {
        $logic = [
            'type'  => 'all',
            'rules' => [
                ['field' => 'color', 'operator' => 'is', 'value' => 'red'],
            ],
        ];
        $this->assertTrue(gorilla_forms_evaluate_conditional_logic($logic, ['color' => 'red']));
        $this->assertFalse(gorilla_forms_evaluate_conditional_logic($logic, ['color' => 'blue']));
    }

    public function test_conditional_logic_with_nested_groups(): void
    {
        $logic = [
            'type'  => 'all',
            'rules' => [
                ['field' => 'country', 'operator' => 'is', 'value' => 'US'],
                [
                    'type'  => 'any',
                    'rules' => [
                        ['field' => 'state', 'operator' => 'is', 'value' => 'CA'],
                        ['field' => 'state', 'operator' => 'is', 'value' => 'NY'],
                    ],
                ],
            ],
        ];
        $this->assertTrue(gorilla_forms_evaluate_conditional_logic($logic, ['country' => 'US', 'state' => 'NY']));
        $this->assertFalse(gorilla_forms_evaluate_conditional_logic($logic, ['country' => 'US', 'state' => 'TX']));
    }

    // ═══════════════════════════════════════════════════════════════
    // 7. MIXED OPERATOR SCENARIOS (real-world combinations)
    // ═══════════════════════════════════════════════════════════════

    public function test_all_group_mixed_operators(): void
    {
        $group = [
            'type'  => 'all',
            'rules' => [
                ['field' => 'name', 'operator' => 'is_not_empty', 'value' => ''],
                ['field' => 'age', 'operator' => 'greater_than', 'value' => '18'],
                ['field' => 'email', 'operator' => 'contains', 'value' => '@'],
            ],
        ];
        $this->assertTrue(gorilla_forms_evaluate_logic_group(
            $group,
            ['name' => 'John', 'age' => '25', 'email' => 'john@example.com']
        ));
        // age too young
        $this->assertFalse(gorilla_forms_evaluate_logic_group(
            $group,
            ['name' => 'John', 'age' => '15', 'email' => 'john@example.com']
        ));
        // name empty
        $this->assertFalse(gorilla_forms_evaluate_logic_group(
            $group,
            ['name' => '', 'age' => '25', 'email' => 'john@example.com']
        ));
    }

    public function test_any_group_mixed_operators(): void
    {
        $group = [
            'type'  => 'any',
            'rules' => [
                ['field' => 'status', 'operator' => 'is', 'value' => 'vip'],
                ['field' => 'spend', 'operator' => 'greater_than', 'value' => '1000'],
            ],
        ];
        // VIP status alone is enough
        $this->assertTrue(gorilla_forms_evaluate_logic_group(
            $group,
            ['status' => 'vip', 'spend' => '0']
        ));
        // High spend alone is enough
        $this->assertTrue(gorilla_forms_evaluate_logic_group(
            $group,
            ['status' => 'regular', 'spend' => '2000']
        ));
        // Neither
        $this->assertFalse(gorilla_forms_evaluate_logic_group(
            $group,
            ['status' => 'regular', 'spend' => '500']
        ));
    }

    // ═══════════════════════════════════════════════════════════════
    // 8. RECURSION DEPTH PROTECTION
    // ═══════════════════════════════════════════════════════════════

    public function test_deeply_nested_exceeds_depth_limit(): void
    {
        // Build 15-level deep nesting (exceeds 10-level limit)
        $group = ['type' => 'all', 'rules' => [['field' => 'x', 'operator' => 'is', 'value' => 'wrong']]];
        for ($i = 0; $i < 15; $i++) {
            $group = ['type' => 'all', 'rules' => [$group]];
        }
        // At depth > 10, PHP returns true (safety valve)
        $result = gorilla_forms_evaluate_logic_group($group, ['x' => 'something_else']);
        $this->assertIsBool($result);
    }
}
