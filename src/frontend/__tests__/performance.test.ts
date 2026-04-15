import { describe, it, expect } from 'vitest';
import { parseFormula, evaluateFormula, calculate } from '../calculation-engine';
import { computeFieldVisibility, evaluateRule } from '../conditional-logic';
import type { FormField, ConditionalLogicGroup } from '../../lib/types';

describe('Calculation engine performance', () => {
  it('evaluates a formula summing 100 field refs in < 100ms', () => {
    // Build a formula: sum({f_1}, {f_2}, ..., {f_100})
    const refs = Array.from({ length: 100 }, (_, i) => `{f_${i + 1}}`);
    const formula = `sum(${refs.join(', ')})`;

    const values: Record<string, number> = {};
    let expectedSum = 0;
    for (let i = 1; i <= 100; i++) {
      values[`f_${i}`] = i;
      expectedSum += i;
    }

    const start = performance.now();
    const ast = parseFormula(formula);
    const result = evaluateFormula(ast, values);
    const elapsed = performance.now() - start;

    expect(result).toBe(expectedSum); // 5050
    expect(elapsed).toBeLessThan(100);
  });

  it('evaluates a deeply nested formula correctly', () => {
    // round(sum({a}, {b}, {c}) * (1 + {tax} / 100) - if({discount} > 0, {discount}, 0), 2)
    const formula =
      'round(sum({a}, {b}, {c}) * (1 + {tax} / 100) - if({discount} > 0, {discount}, 0), 2)';

    const values = {
      a: 100,
      b: 200,
      c: 50,
      tax: 8.5,
      discount: 25,
    };

    const result = calculate(formula, values);

    // sum(100,200,50) = 350
    // 350 * (1 + 8.5/100) = 350 * 1.085 = 379.75
    // 379.75 - 25 = 354.75
    expect(result).toBe(354.75);
  });

  it('handles 100 sequential calculate() calls with caching', () => {
    const formula = 'sum({a}, {b}) * {c}';

    const start = performance.now();
    for (let i = 0; i < 100; i++) {
      const result = calculate(formula, { a: i, b: i * 2, c: 3 });
      expect(result).toBe((i + i * 2) * 3);
    }
    const elapsed = performance.now() - start;

    // 100 evaluations with cached AST should be very fast.
    expect(elapsed).toBeLessThan(100);
  });
});

describe('Conditional logic performance', () => {
  it('evaluates visibility for 50 fields with rules in < 50ms', () => {
    const fields: FormField[] = [];
    const values: Record<string, unknown> = {};

    // Create 50 fields, each with conditional logic referencing the previous field.
    for (let i = 0; i < 50; i++) {
      values[`field_${i}`] = 'yes';

      const logic: ConditionalLogicGroup | null =
        i === 0
          ? null
          : {
              type: 'all' as const,
              rules: [
                {
                  field: `field_${i - 1}`,
                  operator: 'is',
                  value: 'yes',
                },
              ],
            };

      fields.push({
        id: `field_${i}`,
        type: 'text',
        label: `Field ${i}`,
        conditionalLogic: logic,
      });
    }

    const start = performance.now();
    const visibility = computeFieldVisibility(fields, values);
    const elapsed = performance.now() - start;

    // All fields should be visible since all values are 'yes'.
    for (let i = 0; i < 50; i++) {
      expect(visibility[`field_${i}`]).toBe(true);
    }

    expect(elapsed).toBeLessThan(50);
  });

  it('handles mixed show/hide actions correctly at scale', () => {
    const fields: FormField[] = [];
    const values: Record<string, unknown> = { trigger: 'active' };

    for (let i = 0; i < 30; i++) {
      const action = i % 2 === 0 ? 'show' : 'hide';
      fields.push({
        id: `field_${i}`,
        type: 'text',
        label: `Field ${i}`,
        conditionalLogic: {
          type: 'all',
          rules: [{ field: 'trigger', operator: 'is', value: 'active' }],
          actions: [{ type: action, target: `field_${i}` }],
        },
      });
    }

    const visibility = computeFieldVisibility(fields, values);

    for (let i = 0; i < 30; i++) {
      if (i % 2 === 0) {
        // show action, condition met => visible
        expect(visibility[`field_${i}`]).toBe(true);
      } else {
        // hide action, condition met => hidden
        expect(visibility[`field_${i}`]).toBe(false);
      }
    }
  });

  it('evaluates complex nested groups with AND/OR', () => {
    const values = { a: '10', b: '20', c: 'hello', d: '' };

    // (a > 5 AND b < 30) OR (c contains "hell" AND d is_empty)
    const logic: ConditionalLogicGroup = {
      type: 'any',
      rules: [
        {
          type: 'all',
          rules: [
            { field: 'a', operator: 'greater_than', value: '5' },
            { field: 'b', operator: 'less_than', value: '30' },
          ],
        } as ConditionalLogicGroup,
        {
          type: 'all',
          rules: [
            { field: 'c', operator: 'contains', value: 'hell' },
            { field: 'd', operator: 'is_empty', value: '' },
          ],
        } as ConditionalLogicGroup,
      ],
    };

    const fields: FormField[] = [
      { id: 'target', type: 'text', label: 'Target', conditionalLogic: logic },
    ];

    const visibility = computeFieldVisibility(fields, values);
    expect(visibility['target']).toBe(true);
  });

  it('evaluates individual rules for all operator types', () => {
    const operators = [
      { operator: 'is', field: 'hello', value: 'hello', expected: true },
      { operator: 'is_not', field: 'hello', value: 'world', expected: true },
      { operator: 'greater_than', field: '10', value: '5', expected: true },
      { operator: 'less_than', field: '3', value: '5', expected: true },
      { operator: 'contains', field: 'hello world', value: 'world', expected: true },
      { operator: 'not_contains', field: 'hello', value: 'xyz', expected: true },
      { operator: 'starts_with', field: 'hello', value: 'hel', expected: true },
      { operator: 'ends_with', field: 'hello', value: 'llo', expected: true },
      { operator: 'is_empty', field: '', value: '', expected: true },
      { operator: 'is_not_empty', field: 'x', value: '', expected: true },
    ];

    for (const { operator, field, value, expected } of operators) {
      const result = evaluateRule({ field: 'test', operator, value }, { test: field });
      expect(result).toBe(expected);
    }
  });
});

describe('Large schema parse', () => {
  it('parses a JSON schema with 200 fields without errors', () => {
    const fields: FormField[] = [];
    for (let i = 0; i < 200; i++) {
      fields.push({
        id: `field_${i}`,
        type: i % 5 === 0 ? 'email' : i % 3 === 0 ? 'number' : 'text',
        label: `Field ${i}`,
        required: i % 2 === 0,
        placeholder: `Enter field ${i}`,
        description: `Description for field ${i}`,
        conditionalLogic:
          i > 0
            ? {
                type: 'all' as const,
                rules: [
                  {
                    field: `field_${i - 1}`,
                    operator: 'is_not_empty',
                    value: '',
                  },
                ],
              }
            : null,
      });
    }

    const schema = {
      version: 1,
      title: 'Large Form',
      fields,
      pages: [],
      conditionalLogic: [],
      notifications: [
        {
          id: 'n1',
          name: 'Admin',
          channel: 'email',
          to: 'admin@example.com',
          subject: 'New submission',
          body: '{all_fields}',
          isActive: true,
        },
      ],
      confirmations: [
        {
          id: 'c1',
          name: 'Default',
          type: 'message' as const,
          message: 'Thank you!',
          isDefault: true,
        },
      ],
    };

    // Serialize and re-parse to simulate network round-trip.
    const start = performance.now();
    const json = JSON.stringify(schema);
    const parsed = JSON.parse(json);
    const elapsed = performance.now() - start;

    expect(parsed.fields).toHaveLength(200);
    expect(parsed.title).toBe('Large Form');
    expect(parsed.fields[0].id).toBe('field_0');
    expect(parsed.fields[199].id).toBe('field_199');
    expect(parsed.fields[199].conditionalLogic).not.toBeNull();

    // Verify conditional logic references are intact.
    expect(parsed.fields[199].conditionalLogic.rules[0].field).toBe('field_198');

    // Should complete in reasonable time (well under 1s).
    expect(elapsed).toBeLessThan(1000);
  });

  it('computes visibility for 200 fields in reasonable time', () => {
    const fields: FormField[] = [];
    const values: Record<string, unknown> = {};

    for (let i = 0; i < 200; i++) {
      values[`field_${i}`] = `value_${i}`;
      fields.push({
        id: `field_${i}`,
        type: 'text',
        label: `Field ${i}`,
        conditionalLogic:
          i > 0
            ? {
                type: 'all' as const,
                rules: [
                  {
                    field: `field_${i - 1}`,
                    operator: 'is_not_empty',
                    value: '',
                  },
                ],
              }
            : null,
      });
    }

    const start = performance.now();
    const visibility = computeFieldVisibility(fields, values);
    const elapsed = performance.now() - start;

    // All fields should be visible (all previous fields are non-empty).
    for (let i = 0; i < 200; i++) {
      expect(visibility[`field_${i}`]).toBe(true);
    }

    expect(elapsed).toBeLessThan(200);
  });
});
