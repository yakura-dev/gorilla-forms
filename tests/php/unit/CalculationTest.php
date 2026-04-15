<?php
/**
 * Tests for includes/calculation.php — server-side formula engine.
 * These must match the TypeScript calculation-engine.test.ts for parity.
 */
class CalculationTest extends Plugin_Unit_TestCase
{
    // ─── BASIC ARITHMETIC ──────────────────────────────────────────

    public function test_addition()
    {
        $this->assertSame(5.0, gorilla_forms_calculate('2 + 3', []));
    }

    public function test_subtraction()
    {
        $this->assertSame(6.0, gorilla_forms_calculate('10 - 4', []));
    }

    public function test_multiplication()
    {
        $this->assertSame(21.0, gorilla_forms_calculate('3 * 7', []));
    }

    public function test_division()
    {
        $this->assertSame(5.0, gorilla_forms_calculate('15 / 3', []));
    }

    public function test_modulo()
    {
        $this->assertSame(1.0, gorilla_forms_calculate('10 % 3', []));
    }

    public function test_exponent()
    {
        $this->assertSame(8.0, gorilla_forms_calculate('2 ^ 3', []));
    }

    public function test_operator_precedence()
    {
        $this->assertSame(14.0, gorilla_forms_calculate('2 + 3 * 4', []));
    }

    public function test_parentheses()
    {
        $this->assertSame(20.0, gorilla_forms_calculate('(2 + 3) * 4', []));
    }

    public function test_unary_minus()
    {
        $this->assertSame(5.0, gorilla_forms_calculate('-5 + 10', []));
    }

    public function test_division_by_zero()
    {
        $this->assertNull(gorilla_forms_calculate('10 / 0', []));
    }

    public function test_modulo_by_zero()
    {
        $this->assertNull(gorilla_forms_calculate('10 % 0', []));
    }

    // ─── FIELD REFERENCES ──────────────────────────────────────────

    public function test_field_reference()
    {
        $this->assertSame(30.0, gorilla_forms_calculate('{qty} * {price}', ['qty' => 3, 'price' => 10]));
    }

    public function test_missing_field_returns_null()
    {
        $this->assertNull(gorilla_forms_calculate('{missing}', []));
    }

    public function test_empty_field_returns_null()
    {
        $this->assertNull(gorilla_forms_calculate('{qty}', ['qty' => '']));
    }

    public function test_null_propagation()
    {
        $this->assertNull(gorilla_forms_calculate('{a} + 5', ['a' => '']));
    }

    // ─── COMPARISONS ───────────────────────────────────────────────

    public function test_greater_than()
    {
        $this->assertEquals(1, gorilla_forms_calculate('5 > 3', []));
        $this->assertEquals(0, gorilla_forms_calculate('3 > 5', []));
    }

    public function test_less_than()
    {
        $this->assertEquals(1, gorilla_forms_calculate('3 < 5', []));
    }

    public function test_greater_equal()
    {
        $this->assertEquals(1, gorilla_forms_calculate('5 >= 5', []));
        $this->assertEquals(0, gorilla_forms_calculate('4 >= 5', []));
    }

    public function test_comparison_with_null()
    {
        // null comparison returns 0
        $result = gorilla_forms_calculate('{a} > 5', []);
        $this->assertSame(0, $result); // int 0 from the comparison branch
    }

    // ─── FUNCTIONS ─────────────────────────────────────────────────

    public function test_round()
    {
        $this->assertSame(3.14, gorilla_forms_calculate('round(3.14159, 2)', []));
        $this->assertSame(4.0, gorilla_forms_calculate('round(3.5)', []));
    }

    public function test_ceil()
    {
        $this->assertSame(4.0, gorilla_forms_calculate('ceil(3.1)', []));
    }

    public function test_floor()
    {
        $this->assertSame(3.0, gorilla_forms_calculate('floor(3.9)', []));
    }

    public function test_abs()
    {
        $this->assertSame(5.0, gorilla_forms_calculate('abs(-5)', []));
    }

    public function test_sqrt()
    {
        $this->assertSame(4.0, gorilla_forms_calculate('sqrt(16)', []));
    }

    public function test_sqrt_negative()
    {
        $this->assertNull(gorilla_forms_calculate('sqrt(-1)', []));
    }

    public function test_min()
    {
        $this->assertSame(1.0, gorilla_forms_calculate('min(3, 1, 2)', []));
    }

    public function test_max()
    {
        $this->assertSame(3.0, gorilla_forms_calculate('max(3, 1, 2)', []));
    }

    public function test_sum()
    {
        $this->assertSame(6.0, gorilla_forms_calculate('sum(1, 2, 3)', []));
    }

    public function test_avg()
    {
        $this->assertSame(4.0, gorilla_forms_calculate('avg(2, 4, 6)', []));
    }

    public function test_count()
    {
        $this->assertSame(3, gorilla_forms_calculate('count(1, 2, 3)', []));
    }

    public function test_count_skips_null()
    {
        $this->assertSame(2, gorilla_forms_calculate('count({a}, {b}, {c})', ['a' => 1, 'b' => '', 'c' => 3]));
    }

    public function test_if_true()
    {
        $this->assertSame(10.0, gorilla_forms_calculate('if(1, 10, 20)', []));
    }

    public function test_if_false()
    {
        $this->assertSame(20.0, gorilla_forms_calculate('if(0, 10, 20)', []));
    }

    public function test_if_with_comparison()
    {
        $this->assertSame(18.0, gorilla_forms_calculate('if({qty} > 10, {qty} * 0.9, {qty})', ['qty' => 20]));
        $this->assertSame(5.0, gorilla_forms_calculate('if({qty} > 10, {qty} * 0.9, {qty})', ['qty' => 5]));
    }

    public function test_null_function_arg()
    {
        $this->assertNull(gorilla_forms_calculate('round({missing})', []));
    }

    // ─── NESTED AND COMPLEX ────────────────────────────────────────

    public function test_nested_functions()
    {
        $this->assertSame(2.0, gorilla_forms_calculate('round(avg(1, 2, 3), 1)', []));
    }

    // ─── ERROR HANDLING ────────────────────────────────────────────

    public function test_syntax_error_returns_null()
    {
        $this->assertNull(gorilla_forms_calculate('2 +', []));
    }

    public function test_unknown_function_returns_null()
    {
        $this->assertNull(gorilla_forms_calculate('foobar(1)', []));
    }

    public function test_empty_formula_returns_null()
    {
        $this->assertNull(gorilla_forms_calculate('', []));
    }

    // ─── EXTRACT FIELD REFS ────────────────────────────────────────

    public function test_extract_refs()
    {
        $refs = gorilla_forms_calc_extract_refs('{a} + {b} * {c}');
        $this->assertEquals(['a', 'b', 'c'], $refs);
    }

    public function test_extract_refs_no_fields()
    {
        $this->assertEquals([], gorilla_forms_calc_extract_refs('1 + 2'));
    }

    // ─── EXPONENT OVERFLOW PROTECTION ─────────────────────────────

    public function test_exponent_overflow_returns_null()
    {
        // 999^999 would produce INF — must return null
        $this->assertNull(gorilla_forms_calculate('999 ^ 999', []));
    }

    public function test_exponent_exceeding_limit_returns_null()
    {
        // Exponent > 100 should be rejected
        $this->assertNull(gorilla_forms_calculate('2 ^ 101', []));
    }

    public function test_exponent_within_limit_works()
    {
        $result = gorilla_forms_calculate('2 ^ 10', []);
        $this->assertSame(1024.0, $result);
    }

    public function test_negative_exponent_within_limit()
    {
        $result = gorilla_forms_calculate('2 ^ -3', []);
        $this->assertSame(0.125, $result);
    }
}
