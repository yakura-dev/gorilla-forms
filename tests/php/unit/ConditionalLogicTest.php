<?php
/**
 * Tests for includes/conditional-logic-evaluator.php
 */
class ConditionalLogicTest extends Plugin_Unit_TestCase
{
    // ─── SINGLE RULE OPERATORS ─────────────────────────────────────

    public function test_is_operator()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'color', 'operator' => 'is', 'value' => 'red'],
            ['color' => 'red']
        ));
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'color', 'operator' => 'is', 'value' => 'red'],
            ['color' => 'blue']
        ));
    }

    public function test_is_not_operator()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'color', 'operator' => 'is_not', 'value' => 'red'],
            ['color' => 'blue']
        ));
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'color', 'operator' => 'is_not', 'value' => 'red'],
            ['color' => 'red']
        ));
    }

    public function test_greater_than_operator()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'age', 'operator' => 'greater_than', 'value' => '18'],
            ['age' => '25']
        ));
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'age', 'operator' => 'greater_than', 'value' => '18'],
            ['age' => '10']
        ));
    }

    public function test_less_than_operator()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'age', 'operator' => 'less_than', 'value' => '18'],
            ['age' => '10']
        ));
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'age', 'operator' => 'less_than', 'value' => '18'],
            ['age' => '25']
        ));
    }

    public function test_contains_operator()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'contains', 'value' => 'john'],
            ['name' => 'John Doe']
        ));
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'contains', 'value' => 'jane'],
            ['name' => 'John Doe']
        ));
    }

    public function test_not_contains_operator()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'not_contains', 'value' => 'jane'],
            ['name' => 'John Doe']
        ));
    }

    public function test_starts_with_operator()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'starts_with', 'value' => 'john'],
            ['name' => 'John Doe']
        ));
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'starts_with', 'value' => 'doe'],
            ['name' => 'John Doe']
        ));
    }

    public function test_ends_with_operator()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'ends_with', 'value' => 'doe'],
            ['name' => 'John Doe']
        ));
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'ends_with', 'value' => 'john'],
            ['name' => 'John Doe']
        ));
    }

    public function test_is_empty_operator()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'is_empty'],
            ['name' => '']
        ));
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'missing', 'operator' => 'is_empty'],
            []
        ));
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'is_empty'],
            ['name' => 'John']
        ));
    }

    public function test_is_not_empty_operator()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'is_not_empty'],
            ['name' => 'John']
        ));
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'is_not_empty'],
            ['name' => '']
        ));
    }

    public function test_unknown_operator_returns_false_for_security()
    {
        // Unknown operators must return false to prevent conditional logic bypass
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'x', 'operator' => 'unknown_op', 'value' => 'y'],
            ['x' => 'z']
        ));
    }

    // ─── FIELD-TO-FIELD COMPARISON ─────────────────────────────────

    public function test_field_to_field_comparison()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'password', 'operator' => 'is', 'value' => 'confirm', 'valueSource' => 'field'],
            ['password' => 'secret123', 'confirm' => 'secret123']
        ));
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'password', 'operator' => 'is', 'value' => 'confirm', 'valueSource' => 'field'],
            ['password' => 'secret123', 'confirm' => 'different']
        ));
    }

    // ─── NULL / MISSING FIELD HANDLING ─────────────────────────────

    public function test_null_field_value_treated_as_empty_string()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'is', 'value' => ''],
            ['name' => null]
        ));
    }

    public function test_missing_field_treated_as_empty_string()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'missing', 'operator' => 'is_empty'],
            []
        ));
    }

    // ─── GROUP LOGIC (AND / OR) ────────────────────────────────────

    public function test_all_group_requires_all_true()
    {
        $group = [
            'type' => 'all',
            'rules' => [
                ['field' => 'a', 'operator' => 'is', 'value' => '1'],
                ['field' => 'b', 'operator' => 'is', 'value' => '2'],
            ],
        ];
        $this->assertTrue(gorilla_forms_evaluate_logic_group($group, ['a' => '1', 'b' => '2']));
        $this->assertFalse(gorilla_forms_evaluate_logic_group($group, ['a' => '1', 'b' => '3']));
    }

    public function test_any_group_requires_at_least_one_true()
    {
        $group = [
            'type' => 'any',
            'rules' => [
                ['field' => 'a', 'operator' => 'is', 'value' => '1'],
                ['field' => 'b', 'operator' => 'is', 'value' => '2'],
            ],
        ];
        $this->assertTrue(gorilla_forms_evaluate_logic_group($group, ['a' => '1', 'b' => '99']));
        $this->assertFalse(gorilla_forms_evaluate_logic_group($group, ['a' => '99', 'b' => '99']));
    }

    public function test_nested_groups()
    {
        $logic = [
            'type' => 'all',
            'rules' => [
                ['field' => 'country', 'operator' => 'is', 'value' => 'US'],
                [
                    'type' => 'any',
                    'rules' => [
                        ['field' => 'state', 'operator' => 'is', 'value' => 'CA'],
                        ['field' => 'state', 'operator' => 'is', 'value' => 'NY'],
                    ],
                ],
            ],
        ];
        $this->assertTrue(gorilla_forms_evaluate_conditional_logic($logic, ['country' => 'US', 'state' => 'CA']));
        $this->assertTrue(gorilla_forms_evaluate_conditional_logic($logic, ['country' => 'US', 'state' => 'NY']));
        $this->assertFalse(gorilla_forms_evaluate_conditional_logic($logic, ['country' => 'US', 'state' => 'TX']));
        $this->assertFalse(gorilla_forms_evaluate_conditional_logic($logic, ['country' => 'UK', 'state' => 'CA']));
    }

    public function test_empty_rules_returns_true()
    {
        $this->assertTrue(gorilla_forms_evaluate_conditional_logic(['rules' => []], []));
        $this->assertTrue(gorilla_forms_evaluate_conditional_logic([], []));
    }

    // ─── CASE SENSITIVITY ──────────────────────────────────────────

    public function test_contains_is_case_insensitive()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'contains', 'value' => 'JOHN'],
            ['name' => 'john doe']
        ));
    }

    public function test_is_is_case_sensitive()
    {
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'is', 'value' => 'John'],
            ['name' => 'john']
        ));
    }

    // ─── NUMERIC COMPARISON EDGE CASES ─────────────────────────────

    public function test_greater_than_with_string_numbers()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'price', 'operator' => 'greater_than', 'value' => '9.99'],
            ['price' => '10']
        ));
    }

    public function test_less_than_with_zero()
    {
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'qty', 'operator' => 'less_than', 'value' => '0'],
            ['qty' => '0']
        ));
    }

    // ─── RECURSION DEPTH PROTECTION ───────────────────────────────

    public function test_deeply_nested_logic_does_not_crash()
    {
        // Build a 15-level deep nested logic group (exceeds 10-level limit)
        $group = ['type' => 'all', 'rules' => [['field' => 'name', 'operator' => 'is', 'value' => 'X']]];
        for ($i = 0; $i < 15; $i++) {
            $group = ['type' => 'all', 'rules' => [$group]];
        }
        // Should not crash or infinite loop — returns true at depth > 10
        $result = gorilla_forms_evaluate_logic_group($group, ['name' => 'Y']);
        $this->assertIsBool($result);
    }

    // ─── ENDS_WITH EMPTY STRING ───────────────────────────────────

    public function test_ends_with_empty_value_always_matches()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'ends_with', 'value' => ''],
            ['name' => 'anything']
        ));
    }

    public function test_ends_with_empty_field_and_empty_value()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'ends_with', 'value' => ''],
            ['name' => '']
        ));
    }

    // ─── UNKNOWN OPERATOR RETURNS FALSE ───────────────────────────

    public function test_unknown_operator_returns_false()
    {
        // Unknown operators must NOT match — prevents logic bypass
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'invalid_op', 'value' => 'test'],
            ['name' => 'test']
        ));
    }

    public function test_empty_operator_returns_false()
    {
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => '', 'value' => 'test'],
            ['name' => 'test']
        ));
    }

    public function test_missing_operator_returns_false()
    {
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'value' => 'test'],
            ['name' => 'test']
        ));
    }

    // ─── MISSING FIELD VALUE HANDLING ──────────────────────────────

    public function test_is_with_missing_field_returns_false()
    {
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'nonexistent', 'operator' => 'is', 'value' => 'test'],
            ['other' => 'test']
        ));
    }

    public function test_is_empty_with_missing_field_returns_true()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'nonexistent', 'operator' => 'is_empty', 'value' => ''],
            []
        ));
    }

    public function test_is_not_empty_with_missing_field_returns_false()
    {
        $this->assertFalse(gorilla_forms_evaluate_logic_rule(
            ['field' => 'nonexistent', 'operator' => 'is_not_empty', 'value' => ''],
            []
        ));
    }

    // ─── CONTAINS WITH STRIPOS (NO REGEX) ─────────────────────────

    public function test_contains_with_regex_chars_is_literal()
    {
        // stripos treats pattern as literal string, no ReDoS risk
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'contains', 'value' => '(a+)+'],
            ['name' => 'text (a+)+ more']
        ));
    }

    public function test_contains_empty_value_always_matches()
    {
        $this->assertTrue(gorilla_forms_evaluate_logic_rule(
            ['field' => 'name', 'operator' => 'contains', 'value' => ''],
            ['name' => 'anything']
        ));
    }
}
