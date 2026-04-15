import { describe, it, expect } from 'vitest';
import { calculate, extractFieldRefs } from '../calculation-engine';

// ─── BASIC ARITHMETIC ───────────────────────────────────────

describe('calculate', () => {
  it('addition', () => {
    expect(calculate('2 + 3', {})).toBe(5);
  });

  it('subtraction', () => {
    expect(calculate('10 - 4', {})).toBe(6);
  });

  it('multiplication', () => {
    expect(calculate('3 * 7', {})).toBe(21);
  });

  it('division', () => {
    expect(calculate('15 / 3', {})).toBe(5);
  });

  it('modulo', () => {
    expect(calculate('10 % 3', {})).toBe(1);
  });

  it('exponent', () => {
    expect(calculate('2 ^ 3', {})).toBe(8);
  });

  it('operator precedence: * before +', () => {
    expect(calculate('2 + 3 * 4', {})).toBe(14);
  });

  it('parentheses override precedence', () => {
    expect(calculate('(2 + 3) * 4', {})).toBe(20);
  });

  it('unary minus', () => {
    expect(calculate('-5 + 10', {})).toBe(5);
  });

  it('division by zero returns null', () => {
    expect(calculate('10 / 0', {})).toBeNull();
  });

  it('modulo by zero returns null', () => {
    expect(calculate('10 % 0', {})).toBeNull();
  });

  // ─── FIELD REFERENCES ─────────────────────────────────────

  it('field reference resolves value', () => {
    expect(calculate('{qty} * {price}', { qty: 3, price: 10 })).toBe(30);
  });

  it('missing field returns null', () => {
    expect(calculate('{missing}', {})).toBeNull();
  });

  it('empty field returns null', () => {
    expect(calculate('{qty}', { qty: '' })).toBeNull();
  });

  it('non-numeric field returns null', () => {
    expect(calculate('{name}', { name: 'John' })).toBeNull();
  });

  it('null propagation: null + number = null', () => {
    expect(calculate('{a} + 5', { a: '' })).toBeNull();
  });

  // ─── COMPARISONS ──────────────────────────────────────────

  it('greater than returns 1 or 0', () => {
    expect(calculate('5 > 3', {})).toBe(1);
    expect(calculate('3 > 5', {})).toBe(0);
  });

  it('less than', () => {
    expect(calculate('3 < 5', {})).toBe(1);
  });

  it('greater than or equal', () => {
    expect(calculate('5 >= 5', {})).toBe(1);
    expect(calculate('4 >= 5', {})).toBe(0);
  });

  it('equal', () => {
    expect(calculate('5 == 5', {})).toBe(1);
    expect(calculate('5 == 6', {})).toBe(0);
  });

  it('not equal', () => {
    expect(calculate('5 != 6', {})).toBe(1);
  });

  it('comparison with null returns 0', () => {
    expect(calculate('{a} > 5', {})).toBe(0);
  });

  // ─── FUNCTIONS ────────────────────────────────────────────

  it('round()', () => {
    expect(calculate('round(3.14159, 2)', {})).toBe(3.14);
    expect(calculate('round(3.5)', {})).toBe(4);
  });

  it('ceil()', () => {
    expect(calculate('ceil(3.1)', {})).toBe(4);
  });

  it('floor()', () => {
    expect(calculate('floor(3.9)', {})).toBe(3);
  });

  it('abs()', () => {
    expect(calculate('abs(-5)', {})).toBe(5);
  });

  it('sqrt()', () => {
    expect(calculate('sqrt(16)', {})).toBe(4);
  });

  it('sqrt(-1) returns null', () => {
    expect(calculate('sqrt(-1)', {})).toBeNull();
  });

  it('min()', () => {
    expect(calculate('min(3, 1, 2)', {})).toBe(1);
  });

  it('max()', () => {
    expect(calculate('max(3, 1, 2)', {})).toBe(3);
  });

  it('sum()', () => {
    expect(calculate('sum(1, 2, 3)', {})).toBe(6);
  });

  it('avg()', () => {
    expect(calculate('avg(2, 4, 6)', {})).toBe(4);
  });

  it('count()', () => {
    expect(calculate('count(1, 2, 3)', {})).toBe(3);
  });

  it('count skips null', () => {
    expect(calculate('count({a}, {b}, {c})', { a: 1, b: '', c: 3 })).toBe(2);
  });

  it('if(condition, true, false)', () => {
    expect(calculate('if(1, 10, 20)', {})).toBe(10);
    expect(calculate('if(0, 10, 20)', {})).toBe(20);
  });

  it('if() with comparison', () => {
    expect(calculate('if({qty} > 10, {qty} * 0.9, {qty})', { qty: 20 })).toBe(18);
    expect(calculate('if({qty} > 10, {qty} * 0.9, {qty})', { qty: 5 })).toBe(5);
  });

  it('null function arg propagates', () => {
    expect(calculate('round({missing})', {})).toBeNull();
    expect(calculate('ceil({missing})', {})).toBeNull();
  });

  // ─── COMPLEX FORMULAS ─────────────────────────────────────

  it('nested functions', () => {
    expect(calculate('round(avg(1, 2, 3), 1)', {})).toBe(2);
  });

  it('real-world: order total', () => {
    const values = { price: 10, qty: 3, tax_rate: 10 };
    const result = calculate('round({price} * {qty} * (1 + {tax_rate} / 100), 2)', values);
    expect(result).toBe(33);
  });

  // ─── ERROR HANDLING ───────────────────────────────────────

  it('syntax error returns null', () => {
    expect(calculate('2 +', {})).toBeNull();
  });

  it('unknown function returns null', () => {
    expect(calculate('foobar(1)', {})).toBeNull();
  });

  it('empty formula returns null', () => {
    expect(calculate('', {})).toBeNull();
  });
});

// ─── EXTRACT FIELD REFS ─────────────────────────────────────

describe('extractFieldRefs', () => {
  it('extracts field IDs', () => {
    expect(extractFieldRefs('{a} + {b} * {c}')).toEqual(['a', 'b', 'c']);
  });

  it('returns empty for no refs', () => {
    expect(extractFieldRefs('1 + 2')).toEqual([]);
  });
});
