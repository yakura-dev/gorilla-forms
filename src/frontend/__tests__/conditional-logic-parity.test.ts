/**
 * Conditional Logic Parity Tests
 *
 * Data-driven test suite ensuring JS and PHP conditional logic evaluators produce
 * IDENTICAL results for all inputs. The same test cases are mirrored in:
 *   tests/php/unit/ConditionalLogicParityTest.php
 *
 * Any divergence between this file and the PHP counterpart indicates a parity bug.
 */
import { describe, it, expect } from 'vitest';
import { evaluateRule, evaluateGroup, computeFieldVisibility } from '../conditional-logic';
import type { ConditionalLogicRule, ConditionalLogicGroup, FormField } from '../../lib/types';

// ─── Helper ──────────────────────────────────────────────────────────
const rule = (
  field: string,
  operator: string,
  value: unknown = '',
  valueSource?: 'static' | 'field',
): ConditionalLogicRule => ({
  field,
  operator,
  value,
  ...(valueSource ? { valueSource } : {}),
});

// ═══════════════════════════════════════════════════════════════
// 1. DATA-DRIVEN OPERATOR PARITY TABLE
// ═══════════════════════════════════════════════════════════════

describe('Conditional Logic Parity — Operator Table', () => {
  /**
   * Format: [label, operator, fieldValue, ruleValue, expectedBool]
   *
   * Expected values derived by tracing the JS evaluator:
   *   - a = Array.isArray(fv) ? fv.join(', ') : String(fv ?? '')
   *   - b = String(rv ?? '')
   *   - Then the switch/case runs on a and b.
   *
   * PARITY NOTE:
   *   - less_than / greater_than with non-numeric strings now return false
   *     on BOTH sides. PHP uses is_numeric() guard, JS uses isNaN() guard.
   *     Previously diverged: PHP cast 'abc' to 0.0, JS got NaN.
   */
  const cases: [string, string, unknown, unknown, boolean][] = [
    // ─── is (strict string equality) ─────────────────────
    ['is: exact match', 'is', 'hello', 'hello', true],
    ['is: mismatch', 'is', 'hello', 'world', false],
    ['is: empty strings', 'is', '', '', true],
    ['is: zero strings', 'is', '0', '0', true],
    ['is: zero vs empty', 'is', '0', '', false],
    ['is: case sensitive', 'is', 'Hello', 'hello', false],
    ['is: whitespace matters', 'is', ' hello', 'hello', false],
    ['is: numeric strings', 'is', '42', '42', true],
    ['is: numeric mismatch', 'is', '42', '43', false],
    ['is: leading zero', 'is', '007', '7', false],

    // ─── is_not ──────────────────────────────────────────
    ['is_not: different values', 'is_not', 'hello', 'world', true],
    ['is_not: same values', 'is_not', 'hello', 'hello', false],
    ['is_not: empty vs non-empty', 'is_not', '', 'hello', true],
    ['is_not: both empty', 'is_not', '', '', false],
    ['is_not: case sensitive diff', 'is_not', 'Hello', 'hello', true],

    // ─── contains (case insensitive) ─────────────────────
    ['contains: substring present', 'contains', 'hello world', 'world', true],
    ['contains: case insensitive', 'contains', 'hello world', 'WORLD', true],
    ['contains: not found', 'contains', 'hello', 'xyz', false],
    ['contains: both empty', 'contains', '', '', true],
    ['contains: empty needle', 'contains', 'anything', '', true],
    ['contains: empty haystack', 'contains', '', 'x', false],
    ['contains: full match', 'contains', 'hello', 'hello', true],
    ['contains: partial beginning', 'contains', 'hello world', 'hel', true],
    ['contains: partial end', 'contains', 'hello world', 'rld', true],
    ['contains: regex chars literal', 'contains', 'text (a+)+ more', '(a+)+', true],

    // ─── not_contains (case insensitive) ─────────────────
    ['not_contains: absent', 'not_contains', 'hello', 'xyz', true],
    ['not_contains: present', 'not_contains', 'hello world', 'world', false],
    ['not_contains: case insensitive', 'not_contains', 'Hello World', 'WORLD', false],
    ['not_contains: both empty', 'not_contains', '', '', false],
    ['not_contains: empty needle', 'not_contains', 'anything', '', false],

    // ─── starts_with (case insensitive) ──────────────────
    ['starts_with: match', 'starts_with', 'hello world', 'hello', true],
    ['starts_with: case insensitive', 'starts_with', 'hello world', 'HELLO', true],
    ['starts_with: no match', 'starts_with', 'hello', 'world', false],
    ['starts_with: both empty', 'starts_with', '', '', true],
    ['starts_with: empty prefix', 'starts_with', 'anything', '', true],
    ['starts_with: full string', 'starts_with', 'hello', 'hello', true],
    ['starts_with: longer prefix', 'starts_with', 'hi', 'hello', false],

    // ─── ends_with (case insensitive) ────────────────────
    ['ends_with: match', 'ends_with', 'hello world', 'world', true],
    ['ends_with: case insensitive', 'ends_with', 'hello world', 'WORLD', true],
    ['ends_with: no match', 'ends_with', 'hello', 'world', false],
    ['ends_with: empty suffix', 'ends_with', 'anything', '', true],
    ['ends_with: both empty', 'ends_with', '', '', true],
    ['ends_with: full string', 'ends_with', 'hello', 'hello', true],
    ['ends_with: longer suffix', 'ends_with', 'lo', 'hello', false],

    // ─── greater_than (numeric) ──────────────────────────
    ['greater_than: 10 > 5', 'greater_than', '10', '5', true],
    ['greater_than: 5 > 10', 'greater_than', '5', '10', false],
    ['greater_than: equal', 'greater_than', '5', '5', false],
    ['greater_than: negative', 'greater_than', '-1', '-5', true],
    ['greater_than: float values', 'greater_than', '10.5', '10.1', true],
    ['greater_than: zero', 'greater_than', '1', '0', true],
    // Number('abc') = NaN, NaN > 5 = false
    ['greater_than: non-numeric', 'greater_than', 'abc', '5', false],
    // Number('abc') = NaN, NaN > 0 = false
    ['greater_than: non-numeric zero', 'greater_than', 'abc', '0', false],

    // ─── less_than (numeric) ─────────────────────────────
    ['less_than: 5 < 10', 'less_than', '5', '10', true],
    ['less_than: 10 < 5', 'less_than', '10', '5', false],
    ['less_than: equal', 'less_than', '5', '5', false],
    ['less_than: negative', 'less_than', '-5', '-1', true],
    ['less_than: float values', 'less_than', '10.1', '10.5', true],
    ['less_than: zero comparison', 'less_than', '0', '1', true],
    // KNOWN DIVERGENCE: PHP (float)'abc'=0, 0<5=true. JS Number('abc')=NaN, NaN<5=false.
    // JS behavior: false
    ['less_than: non-numeric vs num (JS: NaN<5=false)', 'less_than', 'abc', '5', false],

    // ─── is_empty ────────────────────────────────────────
    ['is_empty: empty string', 'is_empty', '', '', true],
    ['is_empty: non-empty string', 'is_empty', 'hello', '', false],
    ['is_empty: zero string', 'is_empty', '0', '', false],
    ['is_empty: whitespace', 'is_empty', ' ', '', false],

    // ─── is_not_empty ────────────────────────────────────
    ['is_not_empty: has value', 'is_not_empty', 'hello', '', true],
    ['is_not_empty: empty string', 'is_not_empty', '', '', false],
    ['is_not_empty: zero string', 'is_not_empty', '0', '', true],
    ['is_not_empty: whitespace', 'is_not_empty', ' ', '', true],

    // ─── Array field values ──────────────────────────────
    ['is: array joined', 'is', ['a', 'b'], 'a, b', true],
    ['is: array wrong join', 'is', ['a', 'b'], 'a,b', false],
    ['is: array single element', 'is', ['a'], 'a', true],
    ['contains: array joined', 'contains', ['apple', 'banana'], 'apple', true],
    ['contains: array partial', 'contains', ['apple', 'banana'], 'apple, ban', true],
    ['is_empty: empty array', 'is_empty', [], '', true],
    ['is_not_empty: populated array', 'is_not_empty', ['a'], '', true],
    ['is_not_empty: empty array', 'is_not_empty', [], '', false],

    // ─── Unknown / missing operator ──────────────────────
    ['unknown: returns false', 'nonexistent_op', 'any', 'value', false],
    ['empty operator: returns false', '', 'any', 'value', false],
  ];

  cases.forEach(([label, operator, fieldValue, ruleValue, expected]) => {
    it(label, () => {
      const result = evaluateRule(rule('f1', operator, ruleValue), { f1: fieldValue });
      expect(result).toBe(expected);
    });
  });
});

// ═══════════════════════════════════════════════════════════════
// 2. MISSING / NULL FIELD VALUES
// ═══════════════════════════════════════════════════════════════

describe('Conditional Logic Parity — Missing/Null Fields', () => {
  it('missing field treated as empty string', () => {
    expect(evaluateRule(rule('f1', 'is', ''), { other: 'something' })).toBe(true);
  });

  it('missing field is_empty → true', () => {
    expect(evaluateRule(rule('f1', 'is_empty', ''), {})).toBe(true);
  });

  it('missing field is_not_empty → false', () => {
    expect(evaluateRule(rule('f1', 'is_not_empty', ''), {})).toBe(false);
  });

  it('null field value treated as empty', () => {
    expect(evaluateRule(rule('f1', 'is', ''), { f1: null })).toBe(true);
  });

  it('null field is_empty → true', () => {
    expect(evaluateRule(rule('f1', 'is_empty', ''), { f1: null })).toBe(true);
  });

  it('undefined field value treated as empty', () => {
    expect(evaluateRule(rule('f1', 'is', ''), { f1: undefined })).toBe(true);
  });
});

// ═══════════════════════════════════════════════════════════════
// 3. FIELD-TO-FIELD COMPARISON (valueSource = 'field')
// ═══════════════════════════════════════════════════════════════

describe('Conditional Logic Parity — Field-to-Field', () => {
  it('is: match', () => {
    expect(
      evaluateRule(rule('pw', 'is', 'confirm', 'field'), { pw: 'secret', confirm: 'secret' }),
    ).toBe(true);
  });

  it('is: mismatch', () => {
    expect(
      evaluateRule(rule('pw', 'is', 'confirm', 'field'), { pw: 'secret', confirm: 'other' }),
    ).toBe(false);
  });

  it('contains', () => {
    expect(
      evaluateRule(rule('bio', 'contains', 'keyword', 'field'), {
        bio: 'my keyword here',
        keyword: 'keyword',
      }),
    ).toBe(true);
  });

  it('greater_than', () => {
    expect(
      evaluateRule(rule('score', 'greater_than', 'threshold', 'field'), {
        score: '100',
        threshold: '50',
      }),
    ).toBe(true);
    expect(
      evaluateRule(rule('score', 'greater_than', 'threshold', 'field'), {
        score: '30',
        threshold: '50',
      }),
    ).toBe(false);
  });

  it('missing reference field defaults to empty string', () => {
    // 'confirm' not in values → '' ; 'secret' !== '' → false
    expect(evaluateRule(rule('pw', 'is', 'confirm', 'field'), { pw: 'secret' })).toBe(false);
  });

  it('both missing fields are equal (both empty)', () => {
    // Both default to '' → '' === '' → true
    expect(evaluateRule(rule('a', 'is', 'b', 'field'), {})).toBe(true);
  });

  it('arrays joined for comparison', () => {
    expect(evaluateRule(rule('a', 'is', 'b', 'field'), { a: ['X', 'Y'], b: ['X', 'Y'] })).toBe(
      true,
    );
  });

  it('arrays with different order are not equal', () => {
    expect(evaluateRule(rule('a', 'is', 'b', 'field'), { a: ['X', 'Y'], b: ['Y', 'X'] })).toBe(
      false,
    );
  });
});

// ═══════════════════════════════════════════════════════════════
// 4. GROUP LOGIC (AND / OR)
// ═══════════════════════════════════════════════════════════════

describe('Conditional Logic Parity — Group Logic', () => {
  it('all: all true → true', () => {
    const group: ConditionalLogicGroup = {
      type: 'all',
      rules: [
        { field: 'a', operator: 'is', value: '1' },
        { field: 'b', operator: 'is', value: '2' },
      ],
    };
    expect(evaluateGroup(group, { a: '1', b: '2' })).toBe(true);
  });

  it('all: one false → false', () => {
    const group: ConditionalLogicGroup = {
      type: 'all',
      rules: [
        { field: 'a', operator: 'is', value: '1' },
        { field: 'b', operator: 'is', value: '2' },
      ],
    };
    expect(evaluateGroup(group, { a: '1', b: '3' })).toBe(false);
  });

  it('any: one true → true', () => {
    const group: ConditionalLogicGroup = {
      type: 'any',
      rules: [
        { field: 'a', operator: 'is', value: '1' },
        { field: 'b', operator: 'is', value: '2' },
      ],
    };
    expect(evaluateGroup(group, { a: '1', b: '99' })).toBe(true);
  });

  it('any: none true → false', () => {
    const group: ConditionalLogicGroup = {
      type: 'any',
      rules: [
        { field: 'a', operator: 'is', value: '1' },
        { field: 'b', operator: 'is', value: '2' },
      ],
    };
    expect(evaluateGroup(group, { a: '99', b: '99' })).toBe(false);
  });

  it('empty rules → true', () => {
    expect(evaluateGroup({ type: 'all', rules: [] }, {})).toBe(true);
  });
});

// ═══════════════════════════════════════════════════════════════
// 5. NESTED GROUPS (AND within OR, OR within AND)
// ═══════════════════════════════════════════════════════════════

describe('Conditional Logic Parity — Nested Groups', () => {
  it('AND within OR: first inner group matches', () => {
    const group: ConditionalLogicGroup = {
      type: 'any',
      rules: [
        {
          type: 'all',
          rules: [
            { field: 'a', operator: 'is', value: '1' },
            { field: 'b', operator: 'is', value: '2' },
          ],
        },
        {
          type: 'all',
          rules: [
            { field: 'c', operator: 'is', value: '3' },
            { field: 'd', operator: 'is', value: '4' },
          ],
        },
      ],
    };
    expect(evaluateGroup(group, { a: '1', b: '2', c: '0', d: '0' })).toBe(true);
  });

  it('AND within OR: second inner group matches', () => {
    const group: ConditionalLogicGroup = {
      type: 'any',
      rules: [
        {
          type: 'all',
          rules: [
            { field: 'a', operator: 'is', value: '1' },
            { field: 'b', operator: 'is', value: '2' },
          ],
        },
        {
          type: 'all',
          rules: [
            { field: 'c', operator: 'is', value: '3' },
            { field: 'd', operator: 'is', value: '4' },
          ],
        },
      ],
    };
    expect(evaluateGroup(group, { a: '0', b: '0', c: '3', d: '4' })).toBe(true);
  });

  it('AND within OR: neither matches', () => {
    const group: ConditionalLogicGroup = {
      type: 'any',
      rules: [
        {
          type: 'all',
          rules: [
            { field: 'a', operator: 'is', value: '1' },
            { field: 'b', operator: 'is', value: '2' },
          ],
        },
        {
          type: 'all',
          rules: [
            { field: 'c', operator: 'is', value: '3' },
            { field: 'd', operator: 'is', value: '4' },
          ],
        },
      ],
    };
    expect(evaluateGroup(group, { a: '1', b: '0', c: '3', d: '0' })).toBe(false);
  });

  it('OR within AND: country=US AND (state=CA OR state=NY)', () => {
    const group: ConditionalLogicGroup = {
      type: 'all',
      rules: [
        { field: 'country', operator: 'is', value: 'US' },
        {
          type: 'any',
          rules: [
            { field: 'state', operator: 'is', value: 'CA' },
            { field: 'state', operator: 'is', value: 'NY' },
          ],
        },
      ],
    };
    expect(evaluateGroup(group, { country: 'US', state: 'CA' })).toBe(true);
    expect(evaluateGroup(group, { country: 'US', state: 'NY' })).toBe(true);
    expect(evaluateGroup(group, { country: 'US', state: 'TX' })).toBe(false);
    expect(evaluateGroup(group, { country: 'UK', state: 'CA' })).toBe(false);
  });

  it('triple nesting: AND( OR( AND(a=1,b=2), c=3 ), d=4 )', () => {
    const group: ConditionalLogicGroup = {
      type: 'all',
      rules: [
        {
          type: 'any',
          rules: [
            {
              type: 'all',
              rules: [
                { field: 'a', operator: 'is', value: '1' },
                { field: 'b', operator: 'is', value: '2' },
              ],
            },
            { field: 'c', operator: 'is', value: '3' },
          ],
        },
        { field: 'd', operator: 'is', value: '4' },
      ],
    };
    // Inner AND matches + d matches
    expect(evaluateGroup(group, { a: '1', b: '2', c: '0', d: '4' })).toBe(true);
    // c matches (OR) + d matches
    expect(evaluateGroup(group, { a: '0', b: '0', c: '3', d: '4' })).toBe(true);
    // OR matches but d fails
    expect(evaluateGroup(group, { a: '1', b: '2', c: '0', d: '0' })).toBe(false);
  });
});

// ═══════════════════════════════════════════════════════════════
// 6. COMPUTE FIELD VISIBILITY
// ═══════════════════════════════════════════════════════════════

describe('Conditional Logic Parity — computeFieldVisibility', () => {
  it('field without conditionalLogic is visible', () => {
    const fields = [{ id: 'f1', type: 'text', label: 'F1' }] as FormField[];
    const vis = computeFieldVisibility(fields, {});
    expect(vis['f1']).toBe(true);
  });

  it('show action: visible when conditions met', () => {
    const fields = [
      {
        id: 'f1',
        type: 'text',
        label: 'F1',
        conditionalLogic: {
          type: 'all' as const,
          rules: [{ field: 'trigger', operator: 'is', value: 'yes' }],
          actions: [{ type: 'show' as const, target: 'f1' }],
        },
      },
    ] as FormField[];
    expect(computeFieldVisibility(fields, { trigger: 'yes' })['f1']).toBe(true);
    expect(computeFieldVisibility(fields, { trigger: 'no' })['f1']).toBe(false);
  });

  it('hide action: hidden when conditions met', () => {
    const fields = [
      {
        id: 'f1',
        type: 'text',
        label: 'F1',
        conditionalLogic: {
          type: 'all' as const,
          rules: [{ field: 'trigger', operator: 'is', value: 'yes' }],
          actions: [{ type: 'hide' as const, target: 'f1' }],
        },
      },
    ] as FormField[];
    expect(computeFieldVisibility(fields, { trigger: 'yes' })['f1']).toBe(false);
    expect(computeFieldVisibility(fields, { trigger: 'no' })['f1']).toBe(true);
  });

  it('no actions: default to show when conditions met', () => {
    const fields = [
      {
        id: 'f1',
        type: 'text',
        label: 'F1',
        conditionalLogic: {
          type: 'all' as const,
          rules: [{ field: 'trigger', operator: 'is', value: 'yes' }],
        },
      },
    ] as FormField[];
    expect(computeFieldVisibility(fields, { trigger: 'yes' })['f1']).toBe(true);
    expect(computeFieldVisibility(fields, { trigger: 'no' })['f1']).toBe(false);
  });

  it('multiple fields with different logic', () => {
    const fields = [
      {
        id: 'f1',
        type: 'text',
        label: 'F1',
        conditionalLogic: {
          type: 'all' as const,
          rules: [{ field: 'mode', operator: 'is', value: 'advanced' }],
          actions: [{ type: 'show' as const, target: 'f1' }],
        },
      },
      {
        id: 'f2',
        type: 'text',
        label: 'F2',
        conditionalLogic: {
          type: 'all' as const,
          rules: [{ field: 'mode', operator: 'is', value: 'simple' }],
          actions: [{ type: 'show' as const, target: 'f2' }],
        },
      },
      { id: 'f3', type: 'text', label: 'F3' },
    ] as FormField[];

    const vis = computeFieldVisibility(fields, { mode: 'advanced' });
    expect(vis['f1']).toBe(true);
    expect(vis['f2']).toBe(false);
    expect(vis['f3']).toBe(true);
  });

  it('show action with nested group logic', () => {
    const fields = [
      {
        id: 'f1',
        type: 'text',
        label: 'F1',
        conditionalLogic: {
          type: 'all' as const,
          rules: [
            { field: 'country', operator: 'is', value: 'US' },
            {
              type: 'any' as const,
              rules: [
                { field: 'state', operator: 'is', value: 'CA' },
                { field: 'state', operator: 'is', value: 'NY' },
              ],
            },
          ],
          actions: [{ type: 'show' as const, target: 'f1' }],
        },
      },
    ] as FormField[];
    expect(computeFieldVisibility(fields, { country: 'US', state: 'CA' })['f1']).toBe(true);
    expect(computeFieldVisibility(fields, { country: 'US', state: 'TX' })['f1']).toBe(false);
    expect(computeFieldVisibility(fields, { country: 'UK', state: 'CA' })['f1']).toBe(false);
  });

  it('hide action with is_not_empty condition', () => {
    const fields = [
      {
        id: 'f1',
        type: 'text',
        label: 'F1',
        conditionalLogic: {
          type: 'all' as const,
          rules: [{ field: 'other', operator: 'is_not_empty', value: '' }],
          actions: [{ type: 'hide' as const, target: 'f1' }],
        },
      },
    ] as FormField[];
    // When 'other' has a value, condition is met → hide → not visible
    expect(computeFieldVisibility(fields, { other: 'something' })['f1']).toBe(false);
    // When 'other' is empty, condition not met → don't hide → visible
    expect(computeFieldVisibility(fields, { other: '' })['f1']).toBe(true);
  });
});

// ═══════════════════════════════════════════════════════════════
// 7. MIXED OPERATOR SCENARIOS (real-world combinations)
// ═══════════════════════════════════════════════════════════════

describe('Conditional Logic Parity — Mixed Operators', () => {
  it('all group with mixed operators: all pass', () => {
    const group: ConditionalLogicGroup = {
      type: 'all',
      rules: [
        { field: 'name', operator: 'is_not_empty', value: '' },
        { field: 'age', operator: 'greater_than', value: '18' },
        { field: 'email', operator: 'contains', value: '@' },
      ],
    };
    expect(
      evaluateGroup(group, {
        name: 'John',
        age: '25',
        email: 'john@example.com',
      }),
    ).toBe(true);
  });

  it('all group with mixed operators: age too young', () => {
    const group: ConditionalLogicGroup = {
      type: 'all',
      rules: [
        { field: 'name', operator: 'is_not_empty', value: '' },
        { field: 'age', operator: 'greater_than', value: '18' },
        { field: 'email', operator: 'contains', value: '@' },
      ],
    };
    expect(
      evaluateGroup(group, {
        name: 'John',
        age: '15',
        email: 'john@example.com',
      }),
    ).toBe(false);
  });

  it('all group with mixed operators: name empty', () => {
    const group: ConditionalLogicGroup = {
      type: 'all',
      rules: [
        { field: 'name', operator: 'is_not_empty', value: '' },
        { field: 'age', operator: 'greater_than', value: '18' },
        { field: 'email', operator: 'contains', value: '@' },
      ],
    };
    expect(
      evaluateGroup(group, {
        name: '',
        age: '25',
        email: 'john@example.com',
      }),
    ).toBe(false);
  });

  it('any group: VIP status alone suffices', () => {
    const group: ConditionalLogicGroup = {
      type: 'any',
      rules: [
        { field: 'status', operator: 'is', value: 'vip' },
        { field: 'spend', operator: 'greater_than', value: '1000' },
      ],
    };
    expect(evaluateGroup(group, { status: 'vip', spend: '0' })).toBe(true);
  });

  it('any group: high spend alone suffices', () => {
    const group: ConditionalLogicGroup = {
      type: 'any',
      rules: [
        { field: 'status', operator: 'is', value: 'vip' },
        { field: 'spend', operator: 'greater_than', value: '1000' },
      ],
    };
    expect(evaluateGroup(group, { status: 'regular', spend: '2000' })).toBe(true);
  });

  it('any group: neither condition met', () => {
    const group: ConditionalLogicGroup = {
      type: 'any',
      rules: [
        { field: 'status', operator: 'is', value: 'vip' },
        { field: 'spend', operator: 'greater_than', value: '1000' },
      ],
    };
    expect(evaluateGroup(group, { status: 'regular', spend: '500' })).toBe(false);
  });
});

// ═══════════════════════════════════════════════════════════════
// 8. NON-NUMERIC GUARD (previously diverged, now consistent)
// ═══════════════════════════════════════════════════════════════

describe('Conditional Logic — non-numeric guard (both sides return false)', () => {
  it('less_than with non-numeric field: returns false', () => {
    // Both PHP (is_numeric guard) and JS (isNaN guard) now return false
    expect(evaluateRule(rule('f1', 'less_than', '5'), { f1: 'abc' })).toBe(false);
  });

  it('greater_than with both non-numeric: returns false', () => {
    expect(evaluateRule(rule('f1', 'greater_than', 'xyz'), { f1: 'abc' })).toBe(false);
  });

  it('less_than with both non-numeric: returns false', () => {
    expect(evaluateRule(rule('f1', 'less_than', 'xyz'), { f1: 'abc' })).toBe(false);
  });

  it('greater_than with empty strings: returns false', () => {
    expect(evaluateRule(rule('f1', 'greater_than', ''), { f1: '' })).toBe(false);
  });

  it('less_than with empty field: returns false', () => {
    expect(evaluateRule(rule('f1', 'less_than', '5'), { f1: '' })).toBe(false);
  });
});
