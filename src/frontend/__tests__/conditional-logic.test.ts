import { describe, it, expect } from 'vitest';
import { evaluateRule, evaluateGroup, computeFieldVisibility } from '../conditional-logic';
import type { ConditionalLogicRule, ConditionalLogicGroup, FormField } from '../../lib/types';

// ─── SINGLE RULE OPERATORS ──────────────────────────────────

describe('evaluateRule', () => {
  const rule = (
    field: string,
    operator: string,
    value: unknown = '',
    valueSource?: string,
  ): ConditionalLogicRule => ({
    field,
    operator,
    value,
    ...(valueSource ? { valueSource: valueSource as 'static' | 'field' } : {}),
  });

  it('is: exact match', () => {
    expect(evaluateRule(rule('color', 'is', 'red'), { color: 'red' })).toBe(true);
    expect(evaluateRule(rule('color', 'is', 'red'), { color: 'blue' })).toBe(false);
  });

  it('is: case sensitive', () => {
    expect(evaluateRule(rule('name', 'is', 'John'), { name: 'john' })).toBe(false);
  });

  it('is_not', () => {
    expect(evaluateRule(rule('color', 'is_not', 'red'), { color: 'blue' })).toBe(true);
    expect(evaluateRule(rule('color', 'is_not', 'red'), { color: 'red' })).toBe(false);
  });

  it('greater_than: numeric comparison', () => {
    expect(evaluateRule(rule('age', 'greater_than', '18'), { age: '25' })).toBe(true);
    expect(evaluateRule(rule('age', 'greater_than', '18'), { age: '10' })).toBe(false);
    expect(evaluateRule(rule('age', 'greater_than', '18'), { age: '18' })).toBe(false);
  });

  it('less_than: numeric comparison', () => {
    expect(evaluateRule(rule('age', 'less_than', '18'), { age: '10' })).toBe(true);
    expect(evaluateRule(rule('age', 'less_than', '18'), { age: '25' })).toBe(false);
  });

  it('contains: case insensitive', () => {
    expect(evaluateRule(rule('name', 'contains', 'JOHN'), { name: 'john doe' })).toBe(true);
    expect(evaluateRule(rule('name', 'contains', 'jane'), { name: 'john doe' })).toBe(false);
  });

  it('not_contains', () => {
    expect(evaluateRule(rule('name', 'not_contains', 'jane'), { name: 'john doe' })).toBe(true);
    expect(evaluateRule(rule('name', 'not_contains', 'john'), { name: 'john doe' })).toBe(false);
  });

  it('starts_with: case insensitive', () => {
    expect(evaluateRule(rule('name', 'starts_with', 'JOHN'), { name: 'john doe' })).toBe(true);
    expect(evaluateRule(rule('name', 'starts_with', 'doe'), { name: 'john doe' })).toBe(false);
  });

  it('ends_with: case insensitive', () => {
    expect(evaluateRule(rule('name', 'ends_with', 'DOE'), { name: 'john doe' })).toBe(true);
    expect(evaluateRule(rule('name', 'ends_with', 'john'), { name: 'john doe' })).toBe(false);
  });

  it('is_empty: string and array', () => {
    expect(evaluateRule(rule('x', 'is_empty'), { x: '' })).toBe(true);
    expect(evaluateRule(rule('x', 'is_empty'), { x: [] })).toBe(true);
    expect(evaluateRule(rule('x', 'is_empty'), {})).toBe(true);
    expect(evaluateRule(rule('x', 'is_empty'), { x: 'hello' })).toBe(false);
  });

  it('is_not_empty', () => {
    expect(evaluateRule(rule('x', 'is_not_empty'), { x: 'hello' })).toBe(true);
    expect(evaluateRule(rule('x', 'is_not_empty'), { x: '' })).toBe(false);
    expect(evaluateRule(rule('x', 'is_not_empty'), { x: [] })).toBe(false);
  });

  it('field-to-field comparison', () => {
    expect(evaluateRule(rule('pw', 'is', 'confirm', 'field'), { pw: 'abc', confirm: 'abc' })).toBe(
      true,
    );
    expect(evaluateRule(rule('pw', 'is', 'confirm', 'field'), { pw: 'abc', confirm: 'xyz' })).toBe(
      false,
    );
  });

  it('null/undefined treated as empty string', () => {
    expect(evaluateRule(rule('x', 'is', ''), { x: null })).toBe(true);
    expect(evaluateRule(rule('x', 'is', ''), { x: undefined })).toBe(true);
    expect(evaluateRule(rule('x', 'is_empty'), { x: null })).toBe(true);
  });

  it('unknown operator returns false', () => {
    expect(evaluateRule(rule('x', 'magic_op', 'y'), { x: 'z' })).toBe(false);
  });
});

// ─── GROUP LOGIC ────────────────────────────────────────────

describe('evaluateGroup', () => {
  it('all: requires every rule to match', () => {
    const group: ConditionalLogicGroup = {
      type: 'all',
      rules: [
        { field: 'a', operator: 'is', value: '1' },
        { field: 'b', operator: 'is', value: '2' },
      ],
    };
    expect(evaluateGroup(group, { a: '1', b: '2' })).toBe(true);
    expect(evaluateGroup(group, { a: '1', b: '3' })).toBe(false);
  });

  it('any: requires at least one match', () => {
    const group: ConditionalLogicGroup = {
      type: 'any',
      rules: [
        { field: 'a', operator: 'is', value: '1' },
        { field: 'b', operator: 'is', value: '2' },
      ],
    };
    expect(evaluateGroup(group, { a: '1', b: '99' })).toBe(true);
    expect(evaluateGroup(group, { a: '99', b: '99' })).toBe(false);
  });

  it('nested groups', () => {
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
    expect(evaluateGroup(group, { country: 'US', state: 'TX' })).toBe(false);
    expect(evaluateGroup(group, { country: 'UK', state: 'CA' })).toBe(false);
  });

  it('empty rules returns true', () => {
    expect(evaluateGroup({ type: 'all', rules: [] }, {})).toBe(true);
  });
});

// ─── COMPUTE FIELD VISIBILITY ───────────────────────────────

describe('computeFieldVisibility', () => {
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
});
